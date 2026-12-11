<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\GenerationRun;
use App\Models\Group;
use App\Models\Question;
use App\Models\Review;
use App\Models\Test;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Данные для экранов нового интерфейса (2.0): уходят в шаблон как window.APP_DATA.
 * Подписи и форматы — здесь, экраны только показывают готовое.
 */
class UiData
{
    /** Мягкие цвета обложек тестов: [фон, цвет значка]. */
    private const COVERS = [
        ['#E1F2FB', '#0072BC'], ['#EFE8FB', '#5B3BA8'], ['#FFF1DC', '#8A5300'],
        ['#F1ECFA', '#5B3BA8'], ['#EAF4EE', '#1F6B45'], ['#E8EDF3', '#0B2E4F'], ['#E2F3EA', '#1F6B45'],
    ];

    public function __construct(private Notifications $notifications)
    {
    }

    // ───────────────────────── общее ─────────────────────────

    public function me(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'initials' => $u->initials ?: mb_strtoupper(mb_substr($u->name, 0, 2)),
            'avatar' => $u->avatarUrl(),
            'role' => $u->role,
            'group' => $u->group?->name,
        ];
    }

    /** Шапка преподавателя: курс, пользователь, число новых уведомлений. */
    public function teacherBase(): array
    {
        $teacher = CurrentUser::teacher();

        return [
            'me' => $this->me($teacher),
            'course' => CurrentUser::course()->title,
            'unread' => $this->notifications->unreadCount($teacher),
            'types' => Question::TYPES,
            'difficulties' => Question::DIFFICULTIES,
            'aiEnabled' => config('agents.driver') === 'llm',
        ];
    }

    public function cover(Test $t): array
    {
        [$bg, $ink] = self::COVERS[$t->id % count(self::COVERS)];

        return ['bg' => $bg, 'ink' => $ink, 'image' => $t->coverUrl()];
    }

    /** Состояние теста для чипа: draft, open, soon, done, training. */
    public function state(Test $t): string
    {
        return match (true) {
            $t->status === 'draft' => 'draft',
            $t->status === 'training' => 'training',
            $t->status === 'closed' => 'done',
            $t->deadline_at !== null && $t->deadline_at->isPast() => 'done',
            $t->opens_at !== null && $t->opens_at->isFuture() => 'soon',
            default => 'open',
        };
    }

    public function stateLabel(Test $t, bool $long = false): string
    {
        return match ($this->state($t)) {
            'draft' => 'Черновик',
            'training' => 'Тренировка',
            'done' => 'Завершён',
            'soon' => 'Откроется '.$t->opens_at->translatedFormat('j F'),
            default => $long && $t->deadline_at ? 'Открыт до '.$t->deadline_at->translatedFormat('j F') : 'Открыт',
        };
    }

    // ───────────────────────── главная преподавателя ─────────────────────────

    public function teacherHome(): array
    {
        $teacher = CurrentUser::teacher();
        $tests = Test::where('course_id', CurrentUser::course()->id)->where('user_id', $teacher->id)
            ->with('groups')->withCount('questions')->latest('updated_at')->get();
        $best = Attempt::whereIn('test_id', $tests->pluck('id'))->whereIn('status', ['submitted', 'confirmed'])
            ->selectRaw('test_id, user_id, max(case when adaptive_level is null then percent else adaptive_score end) as best')
            ->groupBy('test_id', 'user_id')->get()->groupBy('test_id');
        $perGroup = User::where('role', User::ROLE_STUDENT)->selectRaw('group_id, count(*) as n')->groupBy('group_id')->pluck('n', 'group_id');

        return $this->teacherBase() + [
            'tests' => $tests->map(function (Test $t) use ($best, $perGroup) {
                $mine = $best->get($t->id, collect());
                $students = $t->forAll() ? (int) $perGroup->sum() : (int) $t->groups->sum(fn ($g) => $perGroup->get($g->id, 0));
                $state = $this->state($t);
                $meta = match ($state) {
                    'draft' => 'Изменён '.$this->relativeDay($t->updated_at),
                    'training' => 'Прошли '.$mine->count().' '.$this->plural($mine->count(), 'раз', 'раза', 'раз'),
                    'done' => $mine->avg('best') !== null ? 'Средний балл '.round($mine->avg('best')).($t->isAdaptive() ? ' из 100' : ' %') : 'Нет итоговых баллов',
                    'soon' => $students ? $students.' '.$this->plural($students, 'студент', 'студента', 'студентов') : 'Группа не выбрана',
                    default => 'Сдали '.$mine->count().' из '.max($students, $mine->count()),
                };

                return [
                    'id' => $t->code,
                    'title' => $t->title,
                    'state' => $state,
                    'stateLabel' => $this->stateLabel($t),
                    'subtitle' => $t->status === 'training' ? 'Тренировка · без оценки' : ($t->groupLabel() ?? 'Все студенты курса'),
                    'questions' => $t->questions_count.' '.$this->plural($t->questions_count, 'вопрос', 'вопроса', 'вопросов'),
                    'meta' => $meta,
                    'cover' => $this->cover($t),
                    'url' => route('teacher.test', $t),
                ];
            })->values()->all(),
            'hasGroups' => Group::where('user_id', $teacher->id)->exists(),
        ];
    }

    // ───────────────────────── страница теста ─────────────────────────

    /** Шапка и боковое меню страницы теста. */
    public function testHead(Test $t): array
    {
        $t->loadMissing('groups');

        return [
            'id' => $t->code,
            'title' => $t->title,
            'state' => $this->state($t),
            'stateLabel' => $this->stateLabel($t, true),
            'status' => $t->status,
            'cover' => $this->cover($t),
            'count' => $t->questions()->count(),
            'studentUrl' => route('student.start', $t),
            'previewUrl' => route('teacher.preview', ['test' => $t->code]),
            'started' => $t->attempts()->exists(),
            'adaptive' => $t->isAdaptive(),
            'adaptiveCount' => $t->adaptiveCount(),
            'individual' => $t->isIndividual(),
            'bankSize' => $t->bankSize(),
            'urls' => [
                'questions' => route('teacher.test', $t),
                'analytics' => route('teacher.test.analytics', $t),
                'settings' => route('teacher.test.settings', $t),
                'edit' => route('teacher.test.edit', $t),
            ],
        ];
    }

    /** Вопрос в списке банка теста и в редакторе: всё, что нужно карточке. */
    public function bankQuestion(Question $q, int $n = 0, ?bool $answered = null): array
    {
        return [
            'n' => $n,
            'id' => $q->code,
            'type' => $q->type,
            'typeLabel' => Question::TYPES[$q->type] ?? $q->type,
            'difficulty' => $q->difficulty,
            'difficultyLabel' => Question::DIFFICULTIES[$q->difficulty] ?? $q->difficulty,
            'topic' => $q->topic,
            'points' => $q->points,
            'status' => $q->status,
            'badge' => $q->status === 'pending' ? ($q->flag_text ? 'critic' : 'new') : null,
            'flag' => $q->flag_text ? ['text' => $q->flag_text, 'level' => $q->flag_level] : null,
            'fix' => ! $q->fix_applied ? ($q->critic['fix'] ?? null) : null,
            'text' => $q->text,
            'context' => $q->context,
            'options' => $q->options ?? [],
            'explanation' => $q->explanation,
            'reference' => $q->reference,
            'criteria' => $q->criteria ?? [],
            'sqlSchema' => $q->sql_schema,
            'mine' => $q->isOwnedBy(CurrentUser::teacher()),
            'answered' => $answered ?? Answer::where('question_id', $q->id)->exists(),
        ];
    }

    public function testQuestions(Test $t): array
    {
        $questions = $t->questions()->get();
        $answered = Answer::whereIn('question_id', $questions->pluck('id'))->distinct()->pluck('question_id')->flip();
        $i = 0;

        return $questions->map(function (Question $q) use (&$i, $answered) {
            return $this->bankQuestion($q, ++$i, $answered->has($q->id));
        })->values()->all();
    }

    /** Запуск генерации для баннера «Агенты составляют вопросы». */
    public function run(?GenerationRun $run): ?array
    {
        if (! $run) {
            return null;
        }

        return [
            'id' => $run->id,
            'status' => $run->status,
            'total' => (int) ($run->total ?: ($run->params['count'] ?? 0)),
            'written' => (int) $run->written,
            'checked' => (int) $run->checked,
            'rejected' => (int) $run->rejected,
            'error' => $run->error,
            'stage' => match (true) {
                in_array($run->status, ['done', 'failed', 'cancelled'], true) => null,
                (int) $run->written === 0 => 'Аналитик читает материалы',
                (int) $run->checked < (int) $run->written => 'Критик проверяет вопросы',
                default => 'Составитель пишет вопросы',
            },
        ];
    }

    public function testSettings(Test $t): array
    {
        $teacher = CurrentUser::teacher();
        $groups = Group::where('course_id', $t->course_id)->where(fn ($q) => $q->where('user_id', $teacher->id)->orWhereIn('id', $t->groups->pluck('id')))
            ->withCount('students')->orderBy('name')->get();

        return [
            'title' => $t->title,
            'opensDate' => $t->opens_at?->format('Y-m-d'),
            'opensTime' => $t->opens_at?->format('H:i'),
            'deadlineDate' => $t->deadline_at?->format('Y-m-d'),
            'deadlineTime' => $t->deadline_at?->format('H:i'),
            'minutes' => (int) $t->minutes,
            'attempts' => (int) $t->attempts_allowed,
            'weight' => $t->weight(),
            'maxPoints' => $t->maxPoints(),
            'shuffle' => $t->setting('shuffle', true),
            'individual' => $t->isIndividual(),
            'bankSize' => $t->bankSize(),
            'review' => $t->reviewMode() !== 'none',
            'autoGrade' => $t->autoGrade(),
            'proctoring' => $t->setting('proctoring'),
            'adaptive' => $t->isAdaptive(),
            'adaptiveCount' => $t->adaptiveCount(),
            'adaptiveThreshold' => $t->adaptiveThreshold(),
            'training' => ! $t->graded || $t->status === 'training',
            'audienceAll' => $t->forAll() && $t->status !== 'draft',
            'groups' => $t->groups->pluck('id')->all(),
            'allGroups' => $groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'students' => $g->students_count])->all(),
        ];
    }

    // ───────────────────────── аналитика теста ─────────────────────────

    public function testAnalytics(Test $t): array
    {
        $t->loadMissing('groups', 'questions');
        $max = $t->isAdaptive() ? 100 : $t->maxPoints();
        $all = $t->attempts()->with('user')->get()->groupBy('user_id');
        $participants = $t->participants()->orderBy('name')->get()->keyBy('id');
        foreach ($all->keys() as $uid) {
            if (! $participants->has($uid) && ($u = User::find($uid))) {
                $participants->put($uid, $u);
            }
        }

        $students = [];
        $bests = collect();
        foreach ($participants as $u) {
            $own = $all->get($u->id, collect());
            $done = $own->filter(fn (Attempt $a) => $a->isSubmitted());
            $adaptive = $t->isAdaptive() ? AdaptiveGrade::cell($own) : null;
            $best = $t->isAdaptive() ? AdaptiveGrade::best($own) : $done->sortByDesc(fn ($a) => [(float) $a->percent, $a->id])->first();
            $review = $adaptive['attempt'] ?? $best;
            if ($best) {
                $bests->push($best);
            }
            $students[] = [
                'name' => $u->name,
                'initials' => $this->initials($u),
                'state' => $adaptive ? 'done' : ($best ? 'done' : ($own->isNotEmpty() ? 'progress' : 'none')),
                'adaptive' => $adaptive !== null,
                'adaptiveLabel' => $adaptive['label'] ?? null,
                'adaptiveScore' => $adaptive['score'] ?? null,
                'levels' => $adaptive ? $done->sortBy('id')->map(fn ($level) => [
                    'name' => Question::DIFFICULTIES[$level->adaptive_level],
                    'url' => route('teacher.attempt', $level),
                ])->values()->all() : [],
                'percent' => $adaptive['percent'] ?? ($best ? (int) $best->percent : null),
                'points' => $best ? $this->num($t->pointsFor($best)) : null,
                'final' => $adaptive['final'] ?? ($best ? $best->status === 'confirmed' : null),
                'attemptUrl' => $review ? route('teacher.attempt', $review) : null,
            ];
        }
        usort($students, fn ($a, $b) => [($a['state'] === 'done' ? 0 : ($a['state'] === 'progress' ? 1 : 2)), -($a['percent'] ?? 0), $a['name']]
            <=> [($b['state'] === 'done' ? 0 : ($b['state'] === 'progress' ? 1 : 2)), -($b['percent'] ?? 0), $b['name']]);

        // Распределение баллов: четыре корзины по шкале теста
        $edges = [0, 0.5, 0.7, 0.85, 1.0001];
        $bins = [];
        for ($i = 0; $i < 4; $i++) {
            $lo = $max * $edges[$i];
            $hi = $max * $edges[$i + 1];
            $bins[] = [
                'label' => $this->num(round($lo, 1)).'–'.$this->num($i === 3 ? $max : round($hi - 0.1, 1)).' б.',
                'count' => $bests->filter(fn ($a) => ($p = ($a->adaptive_score ?? $a->exactPercent()) / 100) >= $edges[$i] && $p < $edges[$i + 1])->count(),
                'tone' => ['red', 'amber', 'blue', 'green'][$i],
            ];
        }

        // Трудные вопросы: меньше всего полностью верных ответов в лучших попытках
        $analyzed = $t->isAdaptive() ? $all->flatten(1)->where('status', 'confirmed') : $bests;
        $answers = Answer::whereIn('attempt_id', $analyzed->pluck('id'))->get()->groupBy('question_id');
        $hard = [];
        foreach ($t->questions as $q) {
            $list = $answers->get($q->id, collect());
            if ($list->isEmpty()) {
                continue;
            }
            $n = $list->count();
            $full = $list->filter(fn ($a) => (float) $a->score >= (float) $a->max_score && $a->max_score > 0)->count();
            $part = $list->filter(fn ($a) => (float) $a->score > 0 && (float) $a->score < (float) $a->max_score)->count();
            $row = [
                'id' => $q->code,
                'type' => $q->type,
                'text' => $q->text,
                'percent' => (int) round($full / $n * 100),
                'breakdown' => [
                    ['Полностью верно', (int) round($full / $n * 100), 'green'],
                    ['Частично', (int) round($part / $n * 100), 'amber'],
                    ['Неверно', (int) round(($n - $full - $part) / $n * 100), 'red'],
                ],
                'note' => null,
            ];
            if ($q->type === 'open' && $q->criteria) {
                $sums = [];
                foreach ($list as $a) {
                    foreach ($a->criteria ?? [] as $i => $c) {
                        $sums[$i] = ($sums[$i] ?? 0) + (float) ($c[0] ?? 0);
                    }
                }
                $worst = null;
                foreach ($q->criteria as $i => [$label, $cmax]) {
                    $share = $cmax > 0 ? ($sums[$i] ?? 0) / ($n * $cmax) : 1;
                    if ($worst === null || $share < $worst[1]) {
                        $worst = [$label, $share];
                    }
                }
                $row['note'] = 'Средний балл '.$this->num(round($list->avg('score'), 1)).' из '.$q->points
                    .($worst ? ' · чаще всего теряют критерий «'.$worst[0].'»' : '');
            }
            $hard[] = $row;
        }
        usort($hard, fn ($a, $b) => $a['percent'] <=> $b['percent']);

        $minutes = $t->isAdaptive()
            ? $all->map(fn ($own) => AdaptiveGrade::minutesSpent($own))->filter(fn ($minutes) => $minutes !== null)
            : $bests->map(fn ($a) => $a->minutesSpent());

        return [
            'submitted' => collect($students)->where('state', 'done')->count(),
            'total' => max($participants->count(), $bests->count()),
            'avg' => $bests->count() ? $this->num(round($bests->avg(fn ($a) => $a->adaptive_score ?? $t->pointsFor($a)), 1)) : null,
            'maxPoints' => $this->num($max),
            'avgMinutes' => $minutes->count() ? (int) round($minutes->avg()) : null,
            'limitMinutes' => $t->isAdaptive() ? null : (int) $t->minutes,
            'students' => $students,
            'bins' => $bins,
            'hard' => array_slice($hard, 0, 4),
            'pendingReviews' => Review::where('status', 'pending')->whereHas('answer.attempt', fn ($q) => $q->where('test_id', $t->id))->count(),
        ];
    }

    /** Последний сданный ответ каждого студента в выбранном тесте. */
    public function questionAnswers(Question $q, ?Test $test = null): Collection
    {
        return Answer::with('attempt.user')->where('question_id', $q->id)
            ->whereHas('attempt', fn ($a) => $a->whereIn('status', ['submitted', 'confirmed'])
                ->when($test, fn ($w) => $w->where('test_id', $test->id)))
            ->latest('id')->get()->unique(fn ($a) => $a->attempt->user_id);
    }

    public function insightFingerprint(Question $q, Collection $answers): string
    {
        return hash('sha256', serialize([
            config('agents.driver'), $q->text, $q->options, $q->criteria,
            $answers->map(fn (Answer $a) => [$a->id, $a->value, $a->score, $a->max_score])->values()->all(),
        ]));
    }

    /** Аналитика одного вопроса для вкладки карточки. */
    public function questionStats(Question $q, ?Test $test = null): array
    {
        $answers = $this->questionAnswers($q, $test);
        $insight = ($q->insight['test_id'] ?? null) === $test?->id ? $q->insight : null;
        $n = $answers->count();
        $full = $answers->filter(fn ($a) => (float) $a->score >= (float) $a->max_score && $a->max_score > 0)->count();

        $criteria = [];
        foreach ($q->criteria ?? [] as $i => [$label, $cmax]) {
            $avg = $n ? $answers->avg(fn ($a) => (float) ($a->criteria[$i][0] ?? 0)) : 0;
            $criteria[] = ['label' => $label, 'avg' => $this->num(round($avg, 1)), 'max' => $cmax, 'share' => $cmax ? round($avg / $cmax, 2) : 0];
        }

        $choices = [];
        if (in_array($q->type, ['single', 'multiple', 'tf'], true)) {
            foreach ($q->options ?? [] as $i => $o) {
                $picked = $answers->filter(fn ($a) => in_array($i, (array) ($a->value ?? []), true))->count();
                $choices[] = ['text' => $o['text'], 'correct' => ! empty($o['correct']), 'share' => $n ? (int) round($picked / $n * 100) : 0];
            }
        }

        return [
            'answered' => $n,
            'avg' => $n ? $this->num(round($answers->avg('score'), 1)) : null,
            'max' => $q->points,
            'full' => $n ? (int) round($full / $n * 100) : null,
            'criteria' => $criteria,
            'choices' => $choices,
            'insight' => $insight['note'] ?? null,
            'insightFresh' => ($insight['fingerprint'] ?? null) === $this->insightFingerprint($q, $answers),
            'answers' => in_array($q->type, ['open', 'sql'], true)
                ? $answers->take(30)->map(fn ($a) => [
                    'name' => $a->attempt->user->name,
                    'initials' => $this->initials($a->attempt->user),
                    'text' => is_string($a->value) ? $a->value : json_encode($a->value, JSON_UNESCAPED_UNICODE),
                    'score' => $this->num((float) $a->score),
                    'max' => $q->points,
                    'tone' => $this->tone($a->max_score > 0 ? (float) $a->score / (float) $a->max_score * 100 : 0),
                ])->values()->all()
                : [],
        ];
    }

    // ───────────────────────── журнал ─────────────────────────

    public function journal(): array
    {
        $teacher = CurrentUser::teacher();
        $course = CurrentUser::course();
        $groups = Group::where('course_id', $course->id)->where('user_id', $teacher->id)->orderBy('name')
            ->with(['students' => fn ($q) => $q->orderBy('name')])->get();
        $tests = Test::where('course_id', $course->id)->where('user_id', $teacher->id)
            ->whereNotIn('status', ['draft', 'training'])->where('graded', true)->with('groups', 'questions')->orderBy('id')->get();
        $studentIds = $groups->flatMap(fn ($g) => $g->students->pluck('id'));
        $attempts = Attempt::whereIn('test_id', $tests->pluck('id'))->whereIn('user_id', $studentIds)
            ->whereIn('status', ['grading', 'submitted', 'confirmed'])->get()
            ->groupBy(fn ($a) => $a->test_id.':'.$a->user_id);

        $groupRows = $groups->map(fn (Group $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'students' => $g->students->map(function (User $u) use ($tests, $attempts) {
                    $cells = [];
                    foreach ($tests as $t) {
                        $own = $attempts->get($t->id.':'.$u->id);
                        if ($own && $t->isAdaptive()) {
                            $grade = AdaptiveGrade::cell($own);
                            $points = isset($grade['score']) ? $t->points($grade['score']) ?? $grade['score'] : null;
                            $cells[$t->code] = [
                                'adaptive' => true,
                                'label' => $grade['label'],
                                'score' => $grade['score'],
                                'points' => isset($points) ? $this->num($points) : null,
                                'tone' => $this->tone($grade['score'] ?? 0),
                                'final' => $grade['final'],
                                'url' => route('teacher.attempt', $grade['attempt']),
                            ];
                            continue;
                        }
                        $a = $own?->sortByDesc(fn ($a) => [(float) $a->percent, $a->id])->first();
                        $cells[$t->code] = $a ? [
                            'points' => $this->num($t->pointsFor($a)),
                            'tone' => $this->tone($a->exactPercent()),
                            'final' => ! $own->contains(fn (Attempt $attempt) => $attempt->status !== 'confirmed'),
                            'url' => route('teacher.attempt', $a),
                        ] : null;
                    }

                    return ['id' => $u->id, 'name' => $u->name, 'initials' => $this->initials($u), 'cells' => $cells, 'pending' => $u->isPending()];
                })->values()->all(),
            ])->values();
        $testRows = $tests->map(function (Test $t) use ($groupRows, $groups) {
            $snapshots = [];
            if ($t->isAdaptive()) {
                foreach ($groupRows as $group) {
                    $points = [];
                    foreach ($group['students'] as $student) {
                        if (isset($student['cells'][$t->code]['points'])) {
                            $points[$student['id']] = $student['cells'][$t->code]['points'];
                        }
                    }
                    $snapshots[$group['id']] = JournalTransfer::hashColumn($points);
                }
            }

            return [
                'id' => $t->code,
                'title' => $t->title,
                'max' => $this->num($t->maxPoints()),
                'adaptive' => $t->isAdaptive(),
                'groups' => $t->forAll() ? $groups->modelKeys() : $t->groups->modelKeys(),
                'transferred' => JournalTransfer::currentMarks($t, $snapshots),
                'transferSnapshots' => $snapshots,
            ];
        })->values();

        return $this->teacherBase() + ['tests' => $testRows->all(), 'groups' => $groupRows->all()];
    }

    public function groupsPage(): array
    {
        $teacher = CurrentUser::teacher();
        $course = CurrentUser::course();
        $groups = Group::where('course_id', $course->id)->where('user_id', $teacher->id)->orderBy('name')
            ->with(['students' => fn ($q) => $q->orderBy('name'), 'tests' => fn ($q) => $q->withCount('questions')->with('questions')])->get();
        $myTests = Test::where('course_id', $course->id)->where('user_id', $teacher->id)->withCount('questions')->with('questions')->orderByDesc('id')->get();

        return $this->teacherBase() + [
            'groups' => $groups->map(fn (Group $g) => $this->group($g))->values()->all(),
            'myTests' => $myTests->map(fn (Test $t) => $this->testChip($t))->values()->all(),
        ];
    }

    public function group(Group $g): array
    {
        $g->loadMissing(['students' => fn ($q) => $q->orderBy('name'), 'tests' => fn ($q) => $q->withCount('questions')->with('questions')]);
        $active = $g->students->reject(fn (User $u) => $u->isPending())->count();

        return [
            'id' => $g->id,
            'name' => $g->name,
            'code' => mb_strtoupper($g->invite_code),
            'url' => $g->inviteUrl(),
            'open' => $g->invite_open,
            'studentsCount' => $g->students->count(),
            'active' => $active,
            'tests' => $g->tests->map(fn (Test $t) => $this->testChip($t))->values()->all(),
            'students' => $g->students->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'initials' => $this->initials($u),
                'pending' => $u->isPending(),
                'inviteUrl' => $u->isPending() ? route('invite.show', $u->invite_token) : null,
            ])->values()->all(),
        ];
    }

    public function testChip(Test $t): array
    {
        return [
            'id' => $t->code,
            'title' => $t->title,
            'state' => $this->state($t),
            'stateLabel' => $this->stateLabel($t),
            'meta' => ($n = $t->questions_count ?? $t->questions->count()).' '.$this->plural((int) $n, 'вопрос', 'вопроса', 'вопросов')
                .' · '.$this->num($t->maxPoints()).' б.',
            'cover' => $this->cover($t),
            'url' => route('teacher.test', $t),
        ];
    }

    // ───────────────────────── студент ─────────────────────────

    public function studentTests(): array
    {
        $student = CurrentUser::student();
        $tests = Test::where('course_id', CurrentUser::course()->id)->visibleTo($student)->withCount('questions')->orderBy('deadline_at')->orderBy('id')->get();
        $mine = Attempt::where('user_id', $student->id)->whereIn('test_id', $tests->pluck('id'))->get()->groupBy('test_id');

        $rows = $tests->map(function (Test $t) use ($mine) {
            $own = $mine->get($t->id, collect());
            if ($t->isAdaptive()) {
                return $this->adaptiveStudentTest($t, $own);
            }
            $done = $own->filter(fn (Attempt $a) => $a->isSubmitted());
            $inProgress = $own->first(fn (Attempt $a) => ! $a->isSubmitted());
            $left = max(0, (int) $t->attempts_allowed - $done->count());
            $state = $this->state($t);
            $count = $t->isIndividual() && $t->bankSize() ? min($t->questions_count, $t->bankSize()) : $t->questions_count;
            $bucket = match (true) {
                $t->status === 'training' => 'training',
                $state === 'open' && ! $inProgress && $left > 0 && $done->isEmpty() => 'todo',
                $state === 'open' && $inProgress !== null => 'todo',
                $done->isNotEmpty() => 'done',
                default => 'other',
            };
            $deadline = $t->deadline_at;

            return [
                'id' => $t->code,
                'title' => $t->title,
                'bucket' => $bucket,
                'subtitle' => CurrentUser::course()->title.($t->status === 'training' ? ' · тренировка' : ''),
                'facts' => $count.' '.$this->plural($count, 'вопрос', 'вопроса', 'вопросов')
                    .($t->minutes ? ' · '.$t->minutes.' мин' : '')
                    .($t->status === 'training' ? '' : ' · '.$t->attempts_allowed.' '.$this->plural($t->attempts_allowed, 'попытка', 'попытки', 'попыток')),
                'chip' => match (true) {
                    $t->status === 'training' => ['Тренировка', 'green'],
                    $state === 'soon' => ['Откроется '.$t->opens_at->translatedFormat('j F'), 'blue'],
                    $state === 'done' => ['Завершён', 'gray'],
                    $deadline?->isToday() => ['Сегодня до '.$deadline->format('H:i'), 'red'],
                    $deadline !== null => ['До '.$deadline->translatedFormat('j F'), 'green'],
                    default => ['Открыт', 'green'],
                },
                'urgent' => $state === 'open' && $deadline !== null && $deadline->isToday() && $done->isEmpty()
                    ? '«'.$t->title.'» закрывается сегодня в '.$deadline->format('H:i') : null,
                'status' => match (true) {
                    $inProgress !== null => 'Начат — продолжите',
                    $done->isEmpty() => $t->status === 'training' ? 'Без оценки' : 'Не начат',
                    $left > 0 && $state === 'open' => 'Осталось '.$left.' '.$this->plural($left, 'попытка', 'попытки', 'попыток'),
                    default => 'Сдан',
                },
                'action' => match (true) {
                    $t->status === 'training' => ['Тренироваться', route('student.test', ['test' => $t->code, 'mode' => 'training'])],
                    $inProgress !== null => ['Продолжить', route('student.test', ['test' => $t->code])],
                    $state === 'open' && $left > 0 => ['Начать', route('student.start', $t)],
                    $done->isNotEmpty() => ['Результат', route('student.result', ['attempt' => $done->sortByDesc('id')->first()->id])],
                    default => null,
                },
                'cover' => $this->cover($t),
            ];
        });

        return [
            'me' => $this->me($student),
            'course' => CurrentUser::course()->title,
            'tests' => $rows->values()->all(),
        ];
    }

    private function adaptiveStudentTest(Test $test, Collection $attempts): array
    {
        $progress = $test->adaptiveState(CurrentUser::student(), $attempts->whereNotNull('adaptive_level'));
        $state = $progress['state'];
        $deadline = $progress['deadline'];
        $lastAttempt = $progress['lastAttemptId'];
        $resultUrl = $lastAttempt ? route('student.result', ['attempt' => $lastAttempt]) : null;
        $count = $test->adaptiveCount();

        return [
            'id' => $test->code,
            'title' => $test->title,
            'bucket' => match ($state) {
                'ready', 'active', 'continue' => 'todo',
                'review', 'finished' => 'done',
                default => $attempts->isEmpty() ? 'other' : 'done',
            },
            'subtitle' => CurrentUser::course()->title.' · адаптивная сложность',
            'facts' => $count.' '.$this->plural($count, 'вопрос', 'вопроса', 'вопросов').' на уровень'
                .($test->minutes ? ' · '.$test->minutes.' мин на уровень' : ''),
            'chip' => match (true) {
                $state === 'review' => ['На проверке', 'amber'],
                $state === 'finished' => ['Завершён', 'gray'],
                $state === 'unavailable' => [$this->stateLabel($test, false), 'gray'],
                $deadline !== null => ['До '.$deadline->translatedFormat('j F, H:i'), 'green'],
                default => ['Открыт', 'green'],
            },
            'urgent' => null,
            'status' => match ($state) {
                'ready' => 'Не начат',
                'active' => 'Уровень начат',
                'review' => 'Уровень на проверке',
                'continue' => 'Доступен следующий уровень',
                'finished' => $progress['bestScore'] !== null ? $progress['bestScore'].' из 100' : 'Не зачтено',
                default => 'Тест недоступен',
            },
            'action' => match ($state) {
                'ready' => ['Начать', route('student.start', $test)],
                'active' => ['Продолжить', route('student.test', ['test' => $test->code])],
                'continue' => ['Продолжить', $resultUrl],
                default => $resultUrl ? ['Результат', $resultUrl] : null,
            },
            'cover' => $this->cover($test),
        ];
    }

    public function studentStart(Test $t, User $student): array
    {
        $done = $t->attempts()->where('user_id', $student->id)->whereIn('status', ['submitted', 'confirmed', 'grading'])->count();
        $count = $t->isIndividual() && $t->bankSize() ? min($t->questions()->count(), $t->bankSize()) : $t->questions()->count();
        $left = max(0, (int) $t->attempts_allowed - $done);
        $closing = null;
        if ($t->deadline_at && $t->minutes && $t->deadline_at->isFuture() && now()->diffInMinutes($t->deadline_at) < $t->minutes) {
            $closing = 'Тест закроется в '.$t->deadline_at->format('H:i').' · у вас будет '.(int) now()->diffInMinutes($t->deadline_at).' мин';
        } elseif ($t->deadline_at?->isToday()) {
            $closing = 'Тест закроется сегодня в '.$t->deadline_at->format('H:i');
        }

        return [
            'me' => $this->me($student),
            'test' => [
                'id' => $t->code,
                'title' => $t->title,
                'subtitle' => CurrentUser::course()->title.($t->deadline_at ? ' · до '.$t->deadline_at->translatedFormat('j F, H:i') : ''),
                'questions' => $t->isAdaptive() ? $t->adaptiveCount() : $count,
                'questionsLabel' => $t->isAdaptive() ? 'вопросов на уровень' : $this->plural($count, 'вопрос', 'вопроса', 'вопросов'),
                'minutes' => (int) $t->minutes,
                'attemptsLeft' => $t->isAdaptive() ? 1 : $left,
                'attemptsLabel' => $t->isAdaptive() ? 'попытка на уровень' : $this->plural($left, 'попытка', 'попытки', 'попыток'),
                'closing' => $closing,
                'strict' => $t->isProctored(),
                'review' => $t->reviewMode() !== 'none',
                'adaptive' => $t->isAdaptive(),
                'threshold' => $t->adaptiveThreshold(),
                'canStart' => $t->isAdaptive() ? $t->adaptiveState($student)['state'] === 'ready' : ($t->isOpenNow() && $left > 0 && $count > 0),
                'startUrl' => $t->isAdaptive() ? route('student.level.start', ['test' => $t, 'level' => 'easy']) : route('student.test', ['test' => $t->code]),
                'cover' => $this->cover($t),
            ],
        ];
    }

    public function studentResults(): array
    {
        $student = CurrentUser::student();
        $attempts = Attempt::with(['test' => fn ($q) => $q->withReviewAttemptsFor($student)->with('questions')])
            ->where('user_id', $student->id)->whereIn('status', ['submitted', 'confirmed', 'grading'])
            ->orderByDesc('submitted_at')->get();
        $graded = $attempts->filter(fn ($a) => $a->test->status !== 'training');
        // Лучшая попытка по каждому тесту — в журнал идёт она
        $byTest = $graded->groupBy('test_id');
        $best = $byTest->map(fn ($own) => $own->first()->test->isAdaptive() ? AdaptiveGrade::best($own)
            : $own->sortByDesc(fn ($a) => [(float) $a->percent, $a->id])->first())->filter();
        $points = $best->sum(fn ($a) => $a->test->pointsFor($a));
        $maxPoints = $best->sum(fn ($a) => $a->test->maxPoints());

        // Что повторить: темы с наименьшей долей баллов по всем сданным попыткам
        $topics = [];
        $answers = Answer::with('question')->whereIn('attempt_id', $graded->pluck('id'))->get();
        foreach ($answers as $a) {
            $topic = $a->question->topic ?: 'Без темы';
            $topics[$topic] ??= ['score' => 0, 'max' => 0, 'wrong' => 0, 'tests' => []];
            $topics[$topic]['score'] += (float) $a->score;
            $topics[$topic]['max'] += (float) $a->max_score;
            if ((float) $a->score < (float) $a->max_score) {
                $topics[$topic]['wrong']++;
                $topics[$topic]['tests'][$a->attempt_id] = true;
            }
        }
        $weak = collect($topics)->filter(fn ($t) => $t['max'] > 0 && $t['wrong'] > 0)
            ->map(fn ($t, $name) => ['name' => $name, 'percent' => (int) round($t['score'] / $t['max'] * 100),
                'meta' => $t['wrong'].' '.$this->plural($t['wrong'], 'ошибка', 'ошибки', 'ошибок')])
            ->sortBy('percent')->take(3)->values();
        $practice = null;
        $practiceCount = 0;
        $candidates = $graded->filter(fn (Attempt $a) => $a->status === 'confirmed' && $a->test->reviewMode() === 'full');
        if ($candidates->isNotEmpty()) {
            $candidates->loadMissing('answers');
            $protected = Test::secretQuestionIdsFor($student);
            foreach ($candidates as $candidate) {
                $practiceCount = $candidate->mistakePracticeQuestions($student, $protected)->count();
                if ($practiceCount) {
                    $practice = $candidate;
                    break;
                }
            }
        }

        return [
            'me' => $this->me($student),
            'course' => CurrentUser::course()->title,
            'stats' => [
                'tests' => $byTest->count(),
                'avg' => $best->count() ? (int) round($best->avg(fn ($a) => $a->adaptive_score ?? $a->percent)) : null,
                'points' => $this->num(round($points, 1)),
                'maxPoints' => $this->num(round($maxPoints, 1)),
            ],
            'attempts' => $attempts->map(function (Attempt $a) {
                $test = $a->test;
                $own = Attempt::where('test_id', $test->id)->where('user_id', $a->user_id)->orderBy('id')->pluck('id')->search($a->id) + 1;

                return [
                    'id' => $a->id,
                    'title' => $test->title,
                    'kind' => $test->status === 'training' ? 'training' : 'test',
                    'date' => $this->relativeDay($a->submitted_at, true).' · '.($a->adaptive_level
                        ? Question::DIFFICULTIES[$a->adaptive_level].' уровень' : 'попытка '.$own.' из '.max($own, (int) $test->attempts_allowed)),
                    'checking' => $a->status !== 'confirmed',
                    'score' => $a->adaptive_level ? (isset($a->adaptive_score) ? $a->adaptive_score.' из 100' : 'Не зачтено')
                        : $this->num($test->pointsFor($a)).' из '.$this->num($test->maxPoints()),
                    'percent' => $a->adaptive_level ? round($a->exactPercent(), 2) : (int) $a->percent,
                    'adaptiveLevel' => $a->adaptive_level,
                    'cover' => $this->cover($test),
                    'url' => route('student.result', ['attempt' => $a->id]),
                ];
            })->values()->all(),
            'weak' => $weak->all(),
            'practiceUrl' => $practice ? route('student.test', ['mode' => 'training', 'attempt' => $practice->id]) : null,
            'practiceCount' => $practiceCount,
        ];
    }

    /** Разбор попытки для студента: без правильных ответов, только верно/неверно, баллы и что повторить. */
    public function studentReview(Attempt $attempt, bool $forTeacher = false): array
    {
        $attempt->load(['test.questions', 'answers.question', 'answers.review', 'user']);
        $test = $attempt->test;
        $student = $attempt->user;
        $open = $forTeacher || ($test->reviewMode() !== 'none' && $test->reviewOpenFor($student));
        $answers = $attempt->answers->keyBy('question_id');
        $list = $attempt->questionList();
        $own = Attempt::where('test_id', $test->id)->where('user_id', $student->id)->orderBy('id')->pluck('id');

        $items = [];
        $right = 0;
        foreach ($list as $i => $q) {
            $a = $answers->get($q->id);
            $score = (float) ($a?->score ?? 0);
            $full = $score >= (float) $q->points;
            $right += $full ? 1 : 0;
            $items[] = [
                'n' => $i + 1,
                'id' => $q->code,
                'type' => $q->type,
                'typeLabel' => Question::TYPES[$q->type] ?? $q->type,
                'text' => $q->text,
                'topic' => $q->topic,
                'score' => $this->num($score),
                'max' => $q->points,
                'state' => ! ($a?->is_final ?? true) ? 'checking' : ($full ? 'ok' : ($score > 0 ? 'part' : 'no')),
                'answer' => $this->answerText($q, $a?->value),
                'highlighted' => $q->type === 'open' ? $a?->review?->answer_html : null,
                'criteria' => $q->type === 'open' || $forTeacher
                    ? collect($a?->criteria ?? [])->map(fn ($c, $k) => [
                        'score' => $this->num((float) ($c[0] ?? 0)),
                        'max' => $c[1] ?? 0,
                        'label' => $q->criteria[$k][0] ?? preg_replace('/:.*$/u', '', (string) ($c[2] ?? '')),
                        'note' => trim((string) preg_replace('/^[^:]*:\s*/u', '', (string) ($c[2] ?? ''))),
                        'state' => (float) ($c[0] ?? 0) >= (float) ($c[1] ?? 0) ? 'ok' : ((float) ($c[0] ?? 0) > 0 ? 'part' : 'no'),
                    ])->values()->all() : [],
                'reviewId' => $forTeacher && $q->type === 'open' ? $a?->review?->id : null,
                'reviewPending' => $forTeacher && $a?->review?->status === 'pending',
                'criteriaMax' => $q->type === 'open' ? array_map(fn ($c) => $c[1], $q->criteria ?: [['Ответ', $q->points]]) : [],
                'key' => $forTeacher ? $this->keyText($q) : null,
            ];
        }

        return [
            'me' => $this->me($forTeacher ? CurrentUser::user() : $student),
            'attempt' => [
                'id' => $attempt->id,
                'title' => $test->title,
                'who' => $forTeacher ? ['name' => $student->name, 'email' => $student->email, 'group' => $attempt->group?->name ?? $student->group?->name] : null,
                'label' => $test->title.' · '.($attempt->adaptive_level ? Question::DIFFICULTIES[$attempt->adaptive_level].' уровень'
                    : 'попытка '.($own->search($attempt->id) + 1).' из '.max($own->count(), (int) $test->attempts_allowed)),
                'adaptiveLevel' => $attempt->adaptive_level,
                'adaptiveScore' => $attempt->adaptive_score,
                'adaptiveBestScore' => $attempt->adaptive_level ? $test->attempts()->where('user_id', $student->id)
                    ->where('status', 'confirmed')->max('adaptive_score') : null,
                'levelPercent' => round($attempt->exactPercent(), 2),
                'points' => $attempt->adaptive_level ? $attempt->adaptive_score : $this->num($test->pointsFor($attempt)),
                'maxPoints' => $attempt->adaptive_level ? '100' : $this->num($test->maxPoints()),
                'right' => $right,
                'total' => $list->count(),
                'minutes' => $attempt->minutesSpent(),
                'limit' => (int) $test->minutes,
                'final' => $attempt->status === 'confirmed',
                'autoGrade' => $test->autoGrade(),
                'training' => $test->status === 'training',
                'open' => $open,
                'note' => $open ? null : ($test->reviewMode() === 'none'
                    ? 'Преподаватель не открыл разбор этого теста.'
                    : ($attempt->adaptive_level ? 'Разбор откроется после завершения теста.' : 'Разбор откроется, когда закончатся попытки или тест закроется.')),
                'summaryUrl' => $open && ! $forTeacher ? route('api.attempt.summary', $attempt) : null,
                'summary' => $attempt->cachedMentorSummary(),
                'items' => $open ? $items : [],
                'proctor' => $forTeacher ? app(FrontendData::class)->result($attempt, true)['result']['proctor'] : null,
            ],
        ];
    }

    /** Ответ студента словами: без правильного ответа. */
    public function answerText(Question $q, mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return 'нет ответа';
        }
        if (in_array($q->type, ['open', 'sql'], true)) {
            return (string) $value;
        }
        if ($q->type === 'match') {
            $key = $q->matchParts()['key'];
            $ok = 0;
            foreach ((array) $value as $i => $v) {
                $ok += isset($key[$i]) && (int) $v === $key[$i] ? 1 : 0;
            }

            return $ok.' из '.count($key).' пар';
        }
        $opts = $q->options ?? [];

        return collect((array) $value)->map(fn ($i) => $opts[(int) $i]['text'] ?? '')->filter()->implode('; ') ?: 'нет ответа';
    }

    /** Правильный ответ — только для преподавателя. */
    private function keyText(Question $q): ?string
    {
        return match ($q->type) {
            'open', 'sql' => $q->reference,
            'match' => collect($q->options ?? [])->pluck('text')->reject(fn ($t) => str_starts_with((string) $t, 'Лишнее:'))->implode('; '),
            default => collect($q->options ?? [])->filter(fn ($o) => ! empty($o['correct']))->pluck('text')->implode('; '),
        };
    }

    // ───────────────────────── форматы ─────────────────────────

    /** Цвет балла: зелёный от 85 %, синий от 70 %, жёлтый от 50 %, красный ниже. */
    public function tone(float $percent): string
    {
        return match (true) {
            $percent >= 85 => 'green',
            $percent >= 70 => 'blue',
            $percent >= 50 => 'amber',
            default => 'red',
        };
    }

    public function initials(User $u): string
    {
        if ($u->initials) {
            return $u->initials;
        }
        $parts = preg_split('/\s+/u', trim($u->name));

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    public function num(float|int|null $v): string
    {
        if ($v === null) {
            return '—';
        }
        $v = round((float) $v, 1);

        return str_replace('.', ',', (string) ($v == (int) $v ? (int) $v : $v));
    }

    public function relativeDay(?Carbon $d, bool $withTime = false): string
    {
        if (! $d) {
            return '—';
        }

        return match (true) {
            $d->isToday() => 'сегодня'.($withTime ? ', '.$d->format('H:i') : ''),
            $d->isYesterday() => 'вчера'.($withTime ? ', '.$d->format('H:i') : ''),
            default => $d->translatedFormat('j F'),
        };
    }

    public function plural(int $n, string $one, string $few, string $many): string
    {
        $n10 = $n % 10;
        $n100 = $n % 100;

        return $n10 === 1 && $n100 !== 11 ? $one : ($n10 >= 2 && $n10 <= 4 && ($n100 < 10 || $n100 >= 20) ? $few : $many);
    }

    public function groupsFor(User $teacher): Collection
    {
        return Group::where('course_id', CurrentUser::course()->id)->where('user_id', $teacher->id)->orderBy('name')->get();
    }
}
