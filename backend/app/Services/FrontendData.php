<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentLog;
use App\Models\Attempt;
use App\Models\GenerationRun;
use App\Models\LlmCall;
use App\Models\Group;
use App\Models\Material;
use App\Models\ProctorEvent;
use App\Models\Question;
use App\Models\Review;
use App\Models\TeacherInvite;
use App\Models\Test;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\UsdRate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Собирает данные для страниц в той же форме, что была в mock-data.js (window.MOCK),
 * чтобы скрипты экранов работали без переделки. Попадает в шаблон как window.APP_DATA.
 */
class FrontendData
{
    public function __construct(private AnalyticsService $analytics)
    {
    }

    /**
     * Данные преподавателя для страницы. $only — какие части нужны (materials, agents, questions, groups,
     * participants, tests, reviews); null — все. Раньше каждая страница получала весь банк и все проверки.
     */
    public function teacher(?array $only = null): array
    {
        $course = CurrentUser::course();
        $want = fn (string $part) => $only === null || in_array($part, $only, true);
        $data = $this->base() + [
            'teacher' => $this->user(CurrentUser::teacher()),
            // Преподавателей несколько — на страницах появляется фильтр «Мои / Все»
            'teacherCount' => User::where('role', User::ROLE_TEACHER)->count(),
        ];

        if ($want('materials')) {
            $data['materials'] = Material::where('course_id', $course->id)->with('author:id,name')->withCount('questions')->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn ($m) => $this->material($m))->all();
        }
        if ($want('agents')) {
            $data['agents'] = Agent::orderBy('id')->whereIn('code', ['analyst', 'writer', 'critic', 'grader'])->get()
                ->map(fn ($a) => ['id' => $a->code, 'name' => $a->name, 'role' => $a->role, 'state' => $a->state, 'summary' => $a->summary])->all();
        }
        if ($want('questions')) {
            $data['questions'] = Question::where('course_id', $course->id)->with('author:id,name')->orderBy('code')->get()->map(fn ($q) => $this->question($q))->all();
        }
        if ($want('groups')) {
            $data['groups'] = Group::where('course_id', $course->id)->withCount('students')->orderBy('name')->get()
                ->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'students' => $g->students_count])->all();
        }
        if ($want('participants')) {
            // Тест без группы открыт всем студентам курса — тогда участвуют все
            // Тест «для всех» открыт всем студентам курса — тогда участвуют все
            $live = Test::where('course_id', $course->id)->whereIn('status', ['running', 'training']);
            $data['participants'] = (clone $live)->where('audience', 'all')->exists()
                ? User::where('role', 'student')->count()
                : User::where('role', 'student')->whereIn('group_id',
                    DB::table('group_test')->whereIn('test_id', (clone $live)->select('id'))->select('group_id'))->count();
        }
        if ($want('tests')) {
            $data['tests'] = $this->testsForList(Test::where('course_id', $course->id)->orderBy('id'))->map(fn ($t) => $this->test($t))->all();
        }
        if ($want('reviews')) {
            // Очередь проверки: ответы этого курса, которые ждут подтверждения, с апелляцией
            // или подтверждены за последний месяц (для контекста), — а не все проверки за всё время
            $reviews = Review::with(['student', 'question', 'answer.attempt.test.author:id,name'])
                ->whereHas('question', fn ($q) => $q->where('course_id', $course->id))
                ->where(fn ($q) => $q->where('status', 'pending')->orWhereNotNull('appealed_at')->orWhere('confirmed_at', '>=', now()->subDays(30)))
                ->orderBy('id')->get();
            $reviewQuestions = $reviews->pluck('question')->unique('id');
            $data['reviews'] = $reviews->map(fn ($r) => $this->review($r))->all();
            $data['criteria'] = $reviewQuestions->mapWithKeys(fn ($q) => [$q->code => $q->criteria ?? []])->all();
            $data['questionTexts'] = $reviewQuestions->mapWithKeys(fn ($q) => [$q->code => ['text' => $q->text, 'context' => $q->context, 'reference' => $q->reference]])->all();
        }

        return $data;
    }

    public function analytics(?Test $test = null): array
    {
        $test ??= Test::where('status', 'running')->first() ?? Test::first();

        return ['analytics' => $test ? $this->analytics->forTest($test) : null];
    }

    /** Стартовая страница «Аналитики»: курс целиком — темы, группы, трудные вопросы и тесты рядом. */
    public function analyticsTests(): array
    {
        return ['overview' => $this->analytics->forCourse(CurrentUser::course()->id)];
    }

    public function pipeline(?GenerationRun $run): array
    {
        return ['run' => $run ? $this->run($run) : null];
    }

    /** Данные студента: без верных ответов и эталонов. */
    public function student(): array
    {
        $student = CurrentUser::student();
        // Тесты своей группы и открытые всем по ссылке; черновики студент не видит
        $tests = $this->testsForList(Test::where('course_id', CurrentUser::course()->id)->visibleTo($student)->orderBy('id'));

        $done = Attempt::with('test')->where('user_id', $student->id)->where('status', '!=', 'in_progress')
            ->orderByDesc('submitted_at')->get()
            ->map(fn (Attempt $a) => [
                'attemptId' => $a->id,
                'title' => $a->test->title,
                'meta' => ($a->test->status === 'training' ? 'Тренировка · ' : 'Сдан ').$a->submitted_at?->translatedFormat('j F'),
                'status' => $a->test->status === 'training' ? ['Без оценки', 'gray'] : ($a->status === 'confirmed' ? ['Итог подтверждён', 'green'] : ['Предварительно', 'amber']),
                'score' => $a->test->status === 'training' ? $this->num($a->score).'/'.$this->num($a->max_score) : $a->percent.'%',
                // Для сводки на странице «Результаты»: тренировки в средний процент не идут
                'percent' => (int) $a->percent,
                'graded' => $a->test->status !== 'training',
            ])->all();

        // Свои попытки по всем тестам — одним запросом
        $mineByTest = Attempt::where('user_id', $student->id)->whereIn('test_id', $tests->pluck('id'))
            ->orderByDesc('id')->get(['id', 'test_id', 'status', 'percent'])->groupBy('test_id');

        return $this->base() + [
            'student' => $this->user($student),
            'tests' => $tests->map(function (Test $t) use ($mineByTest) {
                // Кто из преподавателей автор — студенту знать не нужно
                $row = array_diff_key($this->test($t), ['author' => 1, 'mine' => 1]);
                $mine = $mineByTest->get($t->id) ?? collect();
                $my = $mine->first();
                $used = $mine->where('status', '!=', 'in_progress')->count();
                $row['my'] = $my ? ['status' => $my->status, 'percent' => $my->percent, 'attemptId' => $my->id,
                    'used' => $used, 'left' => max(0, (int) $t->attempts_allowed - $used)] : null;

                return $row;
            })->all(),
            'studentDone' => $done,
        ];
    }

    /** Вопросы попытки для экрана прохождения теста (без ключей). */
    public function attempt(Test $test, ?Attempt $attempt, ?\Illuminate\Support\Collection $questions = null): array
    {
        $answers = $attempt ? $attempt->answers()->with('question')->get()->mapWithKeys(fn ($a) => [$a->question->code => $a->value])->all() : [];
        $minutes = (int) ($attempt?->adaptive_rules['minutes'] ?? $test->minutes);
        $deadline = $attempt?->adaptive_level ? $test->personalDeadline($attempt->user) : $test->deadline_at;

        return ['attempt' => [
            'testId' => $test->code,
            'title' => $test->title,
            'attemptId' => $attempt?->id,
            'minutes' => $minutes,
            'level' => $attempt?->adaptive_level,
            'shuffle' => $test->setting('shuffle', true),
            // Жёсткий прокторинг: сколько уходов со страницы уже записано в этой попытке
            'proctoring' => $attempt !== null && $test->isProctored(),
            'proctorCount' => $attempt !== null && $test->isProctored() ? $attempt->proctorEvents()->count() : 0,
            'startedAt' => $attempt?->started_at?->getTimestampMs() ?? now()->getTimestampMs(),
            // Конец попытки по часам сервера: время на попытку или срок сдачи теста, что раньше
            'endsAt' => $attempt?->endsAt()?->getTimestampMs(),
            // Время закрытия приёма по часам сервера: часовой пояс устройства студента может отличаться
            'deadlineTime' => $deadline?->format('H:i'),
            'cutByDeadline' => $attempt !== null && $minutes > 0
                && (bool) $deadline?->lt($attempt->started_at->copy()->addMinutes($minutes)),
            'serverNow' => now()->getTimestampMs(),
            'answers' => (object) $answers,
            'flags' => (object) array_fill_keys($attempt?->flags ?? [], true),
            'current' => $attempt?->current_index ?? 0,
            'questions' => ($questions ?? $attempt?->questionList() ?? $test->questions)->map(fn ($q) => $this->studentQuestion($q))->values()->all(),
        ]];
    }

    /** Результат сданной попытки: здесь уже можно показать ключи и эталоны. */
    public function result(Attempt $attempt, bool $forTeacher = false): array
    {
        $attempt->load(['test.questions', 'answers.question', 'answers.review']);
        // Разбор с ответами — только когда пересдавать уже нельзя, иначе он подсказывает ответы для следующей попытки.
        // Преподаватель видит разбор и ключи всегда. Режим «answers» — свои ответы и баллы без правильных ответов.
        $mode = $forTeacher ? 'full' : $attempt->test->reviewMode();
        $reviewAllowed = $mode !== 'none';
        $showReview = $forTeacher || ($reviewAllowed && $attempt->test->reviewOpenFor($attempt->user));
        // Вопрос из банка может стоять и в другом, ещё идущем тесте — его ключ остаётся скрытым
        $secret = $showReview && ! $forTeacher ? Test::secretQuestionIdsFor($attempt->user, $attempt->test) : [];
        $keyFor = fn (Question $q) => $showReview && $mode === 'full' && ! in_array($q->id, $secret, true);
        $answers = $attempt->answers->keyBy(fn ($a) => $a->question->code);

        $results = [];
        $values = [];
        foreach ($attempt->questionList() as $q) {
            $a = $answers->get($q->code);
            $values[$q->code] = $a?->value;
            $results[$q->code] = [
                'score' => $this->num($a?->score ?? 0),
                'max' => $q->points,
                'final' => (bool) ($a?->is_final ?? true),
                // Пояснения к SQL сравнивают с эталоном («5 строк вместо 7») — это подсказка, пока разбор закрыт
                'criteria' => $q->type === 'open' || $keyFor($q) ? ($a?->criteria ?? []) : [],
                'answerId' => $a?->id,
                'canAppeal' => ! $forTeacher && $q->type === 'open' && $a?->review !== null,
                'appeal' => $a?->review?->appeal,
            ];
        }

        return [
            'attempt' => [
                'testId' => $attempt->test->code,
                'questions' => $attempt->questionList()
                    ->map(fn ($q) => $this->studentQuestion($q, $keyFor($q)) + ['keyHidden' => $showReview && ! $keyFor($q)
                        ? ($mode === 'answers' ? 'never' : 'later') : false])
                    ->values()->all(),
            ],
            'result' => [
                'attemptId' => $attempt->id,
                'testTitle' => $attempt->test->title,
                'minutes' => $attempt->minutesSpent(),
                'percent' => (int) $attempt->percent,
                'score' => $this->num($attempt->score),
                'max' => $this->num($attempt->max_score),
                'answers' => (object) $values,
                'results' => (object) $results,
                'showReview' => $showReview,
                'reviewMode' => $mode,
                'status' => $attempt->status,
                'points' => $attempt->test->points($attempt->exactPercent()),
                'weight' => $attempt->test->weight(),
                'reviewNote' => $reviewAllowed && ! $showReview
                    ? ($mode === 'answers' ? 'Разбор ваших ответов откроется' : 'Разбор с правильными ответами откроется').', когда закончатся попытки или тест закроется.'
                    : null,
                // Журнал прокторинга — только преподавателю
                'proctor' => $forTeacher ? $this->proctor($attempt) : null,
            ],
        ];
    }

    /** Уходы со страницы теста во время попытки; null — прокторинг в тесте не включён и уходов нет. */
    private function proctor(Attempt $attempt): ?array
    {
        $events = $attempt->proctorEvents()->get();
        if ($events->isEmpty() && ! $attempt->test->setting('proctoring')) {
            return null;
        }
        $away = $events->sum(fn (ProctorEvent $e) => $e->seconds() ?? 0);

        return [
            'count' => $events->count(),
            'seconds' => $away,
            'events' => $events->map(fn (ProctorEvent $e) => [
                'kind' => $e->kind,
                'label' => ProctorEvent::LABELS[$e->kind] ?? $e->kind,
                'at' => $e->left_at->format('H:i:s'),
                'minute' => $attempt->started_at ? max(0, (int) floor($attempt->started_at->diffInSeconds($e->left_at) / 60)) : null,
                'seconds' => $e->seconds(),
            ])->all(),
        ];
    }

    /** Админ-панель: ссылки-приглашения, преподаватели с их материалами и тестами, сводка. */
    public function admin(): array
    {
        $invites = TeacherInvite::with('teachers:id,name,teacher_invite_id')->latest('id')->get();
        $teachers = User::where('role', User::ROLE_TEACHER)->with('teacherInvite:id,note')->orderBy('name')->get();
        $count = fn (string $model) => $model::whereNotNull('user_id')->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $this->adminCounts = ['materials' => $count(Material::class), 'questions' => $count(Question::class), 'tests' => $count(Test::class)];

        return [
            'admin' => $this->user(CurrentUser::user()),
            'invites' => $invites->map(fn ($i) => $this->invite($i))->all(),
            'teachers' => $teachers->map(fn ($u) => $this->adminTeacher($u))->all(),
            'stats' => [
                'teachers' => $teachers->count(),
                'students' => User::where('role', User::ROLE_STUDENT)->count(),
                'groups' => Group::count(),
                'tests' => Test::where('status', '!=', 'draft')->count(),
            ],
            'llm' => $this->llmUsage(),
        ];
    }

    /** Расход на нейросеть: обращения, токены и стоимость по агентам — всего и за 30 дней, в рублях по курсу ЦБ. */
    private function llmUsage(): array
    {
        $rate = UsdRate::get();
        $rows = LlmCall::selectRaw('agent, count(*) as n, sum(tokens_in + tokens_out) as t, sum(cost_usd) as usd, '
            .'sum(case when created_at >= ? then cost_usd else 0 end) as usd30', [now()->subDays(30)])
            ->groupBy('agent')->get();
        $rub = fn ($usd) => round((float) $usd * $rate['rate'], 2);

        return [
            'rate' => $rate,
            'calls' => (int) $rows->sum('n'),
            'tokens' => (int) $rows->sum('t'),
            'rub' => $rub($rows->sum('usd')),
            'rub30' => $rub($rows->sum('usd30')),
            'agents' => $rows->sortByDesc('usd')->map(fn ($r) => [
                'agent' => Str::ucfirst(AgentLog::LABELS[$r->agent] ?? $r->agent),
                'calls' => (int) $r->n,
                'tokens' => (int) $r->t,
                'rub' => $rub($r->usd),
            ])->values()->all(),
        ];
    }

    /** @var array<string, \Illuminate\Support\Collection> */
    private array $adminCounts = [];

    public function invite(TeacherInvite $i): array
    {
        return [
            'id' => $i->id,
            'note' => $i->note,
            'url' => $i->url(),
            'uses' => $i->uses,
            'max' => $i->max_uses,
            'status' => $i->status(),
            'expires' => $i->expires_at?->format('d.m.Y'),
            'created' => $i->created_at?->format('d.m.Y'),
            'createdTs' => $i->created_at?->getTimestamp(),
            'teachers' => $i->teachers->pluck('name')->all(),
        ];
    }

    public function adminTeacher(User $u): array
    {
        $n = fn (string $k) => (int) (($this->adminCounts[$k] ?? null)?->get($u->id) ?? match ($k) {
            'materials' => Material::where('user_id', $u->id)->count(),
            'questions' => Question::where('user_id', $u->id)->count(),
            default => Test::where('user_id', $u->id)->count(),
        });

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'since' => $u->created_at?->format('d.m.Y'),
            // По какой ссылке пришёл; null — заведён из консоли
            'invite' => $u->teacher_invite_id ? ($u->teacherInvite?->note ?: 'по ссылке') : null,
            'materials' => $n('materials'),
            'questions' => $n('questions'),
            'tests' => $n('tests'),
            'disabled' => $u->disabled_at !== null,
        ];
    }

    // ---------------------------------------------------------------- формы данных

    private function base(): array
    {
        $course = CurrentUser::course();

        return [
            'course' => ['id' => $course->id, 'title' => $course->title, 'semester' => $course->semester],
            'types' => Question::TYPES,
            'difficulties' => Question::DIFFICULTIES,
            'topics' => $course->topics ?? [],
        ];
    }

    private function user(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'firstName' => $u->full_name, 'initials' => $u->initials, 'group' => $u->group?->name, 'avatar' => $u->avatarUrl()];
    }

    public function material(Material $m): array
    {
        return [
            'id' => $m->id,
            'title' => $m->title,
            'kind' => $m->kind,
            'meta' => $m->meta ?? '',
            'date' => $this->date($m->created_at),
            'createdTs' => $m->created_at?->getTimestamp(),
            'status' => $m->status,
            'hasText' => $m->has_text,
            'size' => $this->fileSize($m->size_bytes),
            'sizeBytes' => $m->size_bytes,
            // Исходный файл или страница-источник: открывается из карточки материала
            'fileUrl' => $m->file_path || $m->url ? route('teacher.material.file', $m) : null,
            'isLink' => (bool) $m->url,
            'questionCount' => $m->questions_count ?? $m->questions()->count(),
        ] + $this->authorship($m);
    }

    /** Кто создал запись и своя ли она текущему преподавателю (для фильтра «Мои / Все» и права удалять). */
    private function authorship(\Illuminate\Database\Eloquent\Model $m): array
    {
        $me = auth()->id();

        return ['author' => $m->user_id ? $m->author?->name : null, 'mine' => $m->user_id === null || $m->user_id === $me];
    }

    public function question(Question $q): array
    {
        return $this->authorship($q) + [
            'id' => $q->code,
            'type' => $q->type,
            'difficulty' => $q->difficulty,
            'topic' => $q->topic,
            'materialId' => $q->material_id,
            'source' => $q->source,
            'points' => $q->points,
            'status' => $q->status,
            'flag' => $q->flag_text ? ['text' => $q->flag_text, 'level' => $q->flag_level] : null,
            'text' => $q->text,
            'context' => $q->context,
            'options' => $q->options,
            'explanation' => $q->explanation,
            'reference' => $q->reference,
            'criteria' => $q->criteria,
            'sqlSchema' => $q->sql_schema,
            'tags' => $q->tags,
            'critic' => $q->critic,
            'fixApplied' => $q->fix_applied,
            'quote' => $q->quote,
            'history' => $q->history,
        ];
    }

    private function studentQuestion(Question $q, bool $withKey = false): array
    {
        $row = [
            'id' => $q->code,
            'type' => $q->type,
            'points' => $q->points,
            'topic' => $q->topic,
            'text' => $q->text,
            'context' => $q->context,
            'ref' => $q->source,
        ];
        if ($q->type === 'match') {
            $parts = $q->matchParts();
            $row['terms'] = $parts['terms'];
            $row['definitions'] = $parts['definitions'];
        } elseif ($q->options) {
            $row['options'] = array_map(fn ($o) => $o['text'], $q->options);
        }
        if ($q->type === 'sql') {
            $row['schema'] = $q->sql_schema ?: app(SqlSandbox::class)->schema();
            $row['placeholder'] = 'SELECT ...';
        }
        if ($q->type === 'open') {
            $row['criteria'] = $q->criteria ?? [];
        }
        if ($withKey) {
            $row['correct'] = $q->type === 'match' ? $q->matchParts()['key'] : $q->correctIndexes();
            $row['explanation'] = $q->explanation;
            $row['reference'] = $q->reference;
        }

        return $row;
    }

    /** @var array<int, array{best: \Illuminate\Support\Collection, students: int}> */
    private array $testStats = [];

    /**
     * Тесты для списков (страница «Тесты», «Мои тесты» студента): вопросы, открытые вопросы, группы,
     * лучшие попытки и число участников — несколькими запросами на весь список, а не по 5 на тест.
     */
    private function testsForList(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Support\Collection
    {
        $tests = $query->with(['groups', 'author:id,name'])->withCount(['questions', 'questions as open_count' => fn ($q) => $q->where('type', 'open')])
            ->withExists('attempts as started')->get();
        if ($tests->isEmpty()) {
            return $tests;
        }
        $best = Attempt::whereIn('test_id', $tests->pluck('id'))->where('status', '!=', 'in_progress')
            ->selectRaw('test_id, user_id, max(case when adaptive_level is null then percent else adaptive_score end) as best')
            ->groupBy('test_id', 'user_id')->get()->groupBy('test_id');
        $perGroup = User::where('role', User::ROLE_STUDENT)->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');
        $all = (int) $perGroup->sum();
        foreach ($tests as $t) {
            $this->testStats[$t->id] = [
                'best' => ($best->get($t->id) ?? collect())->pluck('best'),
                'students' => $t->forAll() ? $all : (int) $t->groups->sum(fn ($g) => $perGroup->get($g->id, 0)),
            ];
        }

        return $tests;
    }

    public function test(Test $t): array
    {
        $pool = $t->questions_count ?? $t->questions()->count();
        // У индивидуального теста к нему прикреплён пул, а студенту достаётся вариант по матрице
        $count = $t->isAdaptive() ? $t->adaptiveCount() : ($t->isIndividual() ? min($pool, max(1, $t->variantSize())) : $pool);
        // Список тестов считается пачкой (testStats); одиночный тест — своими запросами
        $stats = $this->testStats[$t->id] ?? null;
        // По студенту — лучшая попытка: пересдачи не считаются новыми студентами и не тянут средний вниз
        $best = $stats['best'] ?? $t->attempts()->where('status', '!=', 'in_progress')
            ->selectRaw('user_id, max(case when adaptive_level is null then percent else adaptive_score end) as best')->groupBy('user_id')->pluck('best');
        $submitted = $best->count();
        $students = $stats['students'] ?? $t->participants()->count();
        $avg = $best->avg();
        $openCount = $t->open_count ?? $t->questions()->where('type', 'open')->count();

        $statusLabel = match ($t->status) {
            'running' => 'Идёт'.($t->deadline_at ? ' · до '.$t->deadline_at->translatedFormat('j M') : ''),
            'training' => 'Тренировка',
            'closed' => 'Приём закрыт',
            default => 'Черновик',
        };

        $deadline = match (true) {
            $t->status === 'running' && $t->opens_at !== null && $t->opens_at->isFuture() => 'Откроется '.$t->opens_at->translatedFormat('j F в H:i'),
            $t->status === 'running' && $t->deadline_at !== null && $t->deadline_at->isPast() => 'Срок сдачи прошёл',
            // Время срока важно в последний день: тест может закрыться раньше, чем кончится время попытки
            $t->status === 'running' && $t->deadline_at?->isToday() => 'Сегодня до '.$t->deadline_at->format('H:i'),
            $t->status === 'running' && $t->deadline_at !== null => 'До '.$t->deadline_at->translatedFormat('j F в H:i').' · осталось '.$this->daysLeft($t->deadline_at),
            $t->status === 'draft' && $t->opens_at !== null => 'Откроется '.$t->opens_at->translatedFormat('j F'),
            $t->status === 'draft' => 'Ещё не опубликован',
            default => '',
        };

        return [
            'id' => $t->code,
            'title' => $t->title,
            'count' => $count,
            'status' => $t->status,
            'statusLabel' => $statusLabel,
            'passed' => $t->status === 'draft' ? '—' : ($t->status === 'training' ? (string) $submitted : $submitted.' / '.max($students, $submitted)),
            'avg' => $avg !== null && $t->status !== 'draft' ? round($avg).'%' : '—',
            // Сырые значения для сортировки в таблицах (подписи выше — для показа)
            'avgPercent' => $avg !== null && $t->status !== 'draft' ? (int) round($avg) : null,
            'students' => $students,
            'deadlineTs' => $t->deadline_at?->getTimestamp(),
            // Для поля datetime-local: время в поясе сервера, чтобы правка срока не сдвигалась из-за пояса браузера
            'deadlineLocal' => $t->deadline_at?->format('Y-m-d\TH:i'),
            // Время срока по часам сервера — для подписей, где нет даты
            'deadlineTime' => $t->deadline_at?->format('H:i'),
            'createdTs' => $t->created_at?->getTimestamp(),
            'deadline' => $deadline,
            'minutes' => $t->minutes,
            'attempts' => $t->attempts_allowed,
            'open' => $openCount,
            'graded' => $t->graded,
            'weight' => $t->weight(),
            'individual' => $t->isIndividual(),
            'proctoring' => $t->isProctored(),
            'pool' => $pool,
            'isOpen' => $t->isOpenNow(),
            'mode' => $t->mode,
            'group' => $t->groupLabel(),
            'groups' => $t->forAll() ? [] : $t->groups->pluck('id')->all(),
            'submitted' => $submitted,
            // Тест уже начинали: состав и порядок вопросов заморожены, иначе пересчитываются сданные результаты
            'started' => (bool) ($t->started ?? $t->attempts()->exists()),
            'settings' => [
                'shuffle' => $t->setting('shuffle', true),
                'showReview' => $t->reviewMode() !== 'none',
                'review' => $t->reviewMode(),
                'opensLocal' => $t->opens_at?->format('Y-m-d\TH:i'),
                'autoGrade' => $t->setting('auto_grade'),
            ],
            'about' => $t->about,
        ] + $this->authorship($t);
    }

    public function review(Review $r): array
    {
        return [
            'id' => $r->id,
            'student' => $r->student->name,
            'questionId' => $r->question->code,
            // Из какого теста ответ — для фильтра очереди и ссылок «проверить ответы теста/попытки»
            'test' => $r->answer?->attempt?->test?->code,
            'testTitle' => $r->answer?->attempt?->test?->title,
            // Ответ на свой тест — для фильтра «Мои / Все» в очереди проверки
            'mine' => ($r->answer?->attempt?->test?->user_id ?? auth()->id()) === auth()->id(),
            'author' => $r->answer?->attempt?->test?->author?->name,
            'attemptId' => $r->answer?->attempt_id,
            'confidence' => $r->confidence,
            'minutes' => $r->minutes,
            'status' => $r->status,
            'answer' => $r->answer_html,
            'agent' => $r->agent_scores,
            'scores' => $r->scores,
            'comment' => $r->comment,
            'appeal' => $r->appeal,
            'final' => $r->final_score,
        ];
    }

    public function run(GenerationRun $run): array
    {
        $fresh = $run->questions()->with('author:id,name')->latest('id')->take(6)->get()->reverse()->values();

        return [
            'id' => $run->id,
            'status' => $run->status,
            'total' => $run->total,
            'written' => $run->written,
            'checked' => $run->checked,
            'rejected' => $run->rejected,
            'disputed' => $run->disputed,
            'catalog' => $run->catalog_progress,
            'states' => $run->agent_states ?? (object) [],
            'error' => $run->error,
            'log' => $run->logs()->orderBy('id')->get()->map(fn (AgentLog $l) => $l->toLogEntry())->all(),
            'fresh' => $fresh->map(fn ($q) => $this->question($q))->all(),
        ];
    }

    /** Экран «Группы»: группы курса со ссылками-приглашениями и студентами, плюс студенты без группы. */
    public function groupsPage(): array
    {
        $course = CurrentUser::course();
        $groups = Group::where('course_id', $course->id)->withCount('tests')->with(['students' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')->get();
        $loose = User::where('role', User::ROLE_STUDENT)->whereNull('group_id')->orderBy('name')->get();

        return [
            'groups' => $groups->map(fn ($g) => $this->group($g))->all(),
            'ungrouped' => $loose->map(fn ($u) => $this->groupStudent($u))->all(),
        ];
    }

    public function group(Group $g): array
    {
        return [
            'id' => $g->id,
            'name' => $g->name,
            'code' => $g->invite_code,
            'url' => $g->inviteUrl(),
            'open' => $g->invite_open,
            'tests' => $g->tests_count ?? $g->tests()->count(),
            'students' => ($g->relationLoaded('students') ? $g->students : $g->students()->orderBy('name')->get())
                ->map(fn ($u) => $this->groupStudent($u))->values()->all(),
        ];
    }

    private function groupStudent(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'since' => $this->date($u->created_at),
            'initials' => $u->initials, 'avatar' => $u->avatarUrl()];
    }

    /** Размер файла по-человечески: 340 КБ, 2,4 МБ (маленький файл — не «0,0 МБ»). */
    private function fileSize(?int $bytes): ?string
    {
        return match (true) {
            ! $bytes => null,
            $bytes < 1024 => $bytes.' Б',
            $bytes < 1048576 => max(1, (int) round($bytes / 1024)).' КБ',
            default => str_replace('.', ',', number_format($bytes / 1048576, 1)).' МБ',
        };
    }

    private function date(?Carbon $d): string
    {
        if (! $d) {
            return '';
        }

        return $d->isToday() ? 'сегодня' : ($d->isYesterday() ? 'вчера' : $d->translatedFormat('j F'));
    }

    private function daysLeft(Carbon $deadline): string
    {
        $n = max(0, (int) ceil(now()->diffInHours($deadline, false) / 24));

        return $n.' '.$this->plural($n, 'день', 'дня', 'дней');
    }

    private function plural(int $n, string $one, string $few, string $many): string
    {
        $m10 = $n % 10;
        $m100 = $n % 100;
        if ($m10 === 1 && $m100 !== 11) {
            return $one;
        }
        if ($m10 >= 2 && $m10 <= 4 && ($m100 < 10 || $m100 >= 20)) {
            return $few;
        }

        return $many;
    }

    private function num(float|int|null $v): float|int
    {
        $v = (float) $v;

        return floor($v) == $v ? (int) $v : round($v, 1);
    }
}
