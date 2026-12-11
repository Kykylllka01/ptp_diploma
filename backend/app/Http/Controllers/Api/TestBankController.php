<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RunGenerationPipeline;
use App\Models\Answer;
use App\Models\GenerationRun;
use App\Models\Group;
use App\Models\Material;
use App\Models\Question;
use App\Models\Test;
use App\Services\AdaptiveQuestionBank;
use App\Services\GenerationPipeline;
use App\Services\UiData;
use App\Support\CurrentUser;
use App\Support\QueueWorker;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Банк вопросов теста (2.0): у каждого теста свой банк. Вопросы в него генерируют агенты,
 * пишет преподаватель или копирует из других своих тестов. Тест «с банком вопросов» даёт
 * каждому студенту N случайных вопросов из банка, классический — все вопросы по порядку.
 */
class TestBankController extends Controller
{
    private const ADAPTIVE_RULES = [
        'adaptive' => 'sometimes|boolean',
        'adaptive_count' => 'sometimes|integer|min:1|max:500',
        'adaptive_threshold' => 'sometimes|integer|min:1|max:99',
    ];

    private function adaptiveDefaults(array $data): array
    {
        return [
            'adaptive' => (bool) ($data['adaptive'] ?? false),
            'adaptive_count' => (int) ($data['adaptive_count'] ?? 15),
            'adaptive_threshold' => (int) ($data['adaptive_threshold'] ?? 85),
        ];
    }

    public function __construct(private UiData $ui)
    {
    }

    /** Новый тест-черновик: название и вид (классический или с банком вопросов). */
    public function create(Request $request)
    {
        $data = $request->validate(self::ADAPTIVE_RULES + [
            'title' => 'required|string|max:255',
            'format' => ['required', Rule::in(['classic', 'bank'])],
        ], ['title.required' => 'Назовите тест']);

        $test = Test::create([
            'code' => 't'.Str::lower(Str::random(6)),
            'course_id' => CurrentUser::course()->id,
            'user_id' => CurrentUser::teacher()->id,
            'title' => trim($data['title']),
            'status' => 'draft',
            'mode' => 'manual',
            // Пока группы не выбраны, тест никто не видит
            'audience' => 'groups',
            'minutes' => 40,
            'attempts_allowed' => 1,
            'graded' => true,
            'settings' => $this->adaptiveDefaults($data) + [
                'shuffle' => true,
                // Студент видит свои ответы и баллы, правильные ответы — никогда
                'review' => 'answers',
                'show_review' => true,
                'auto_grade' => true,
                'individual' => $data['format'] === 'bank',
                'bank_size' => $data['format'] === 'bank' ? 10 : null,
                'proctoring' => false,
                'weight' => null,
            ],
        ]);

        return ['test' => $this->ui->testHead($test), 'url' => route('teacher.test', $test), 'editUrl' => route('teacher.test.edit', $test)];
    }

    /** Новый тест по материалам: черновик и запуск агентов одним запросом. */
    public function createWithAi(Request $request)
    {
        $data = $this->validateGeneration($request, true);
        $adaptive = $this->adaptiveDefaults($request->validate(self::ADAPTIVE_RULES));
        $test = Test::create([
            'code' => 't'.Str::lower(Str::random(6)),
            'course_id' => CurrentUser::course()->id,
            'user_id' => CurrentUser::teacher()->id,
            'title' => trim($data['title']),
            'status' => 'draft',
            'mode' => 'manual',
            'audience' => 'groups',
            'minutes' => 40,
            'attempts_allowed' => 1,
            'graded' => true,
            'about' => $data['notes'] ?? null,
            'settings' => $adaptive + ['shuffle' => true, 'review' => 'answers', 'show_review' => true, 'auto_grade' => true,
                'individual' => false, 'bank_size' => null, 'proctoring' => false, 'weight' => null],
        ]);
        $run = $this->startRun($test, $data);

        return ['url' => route('teacher.test', ['test' => $test, 'run' => $run->id]), 'run' => $this->ui->run($run)];
    }

    /** «Сгенерировать ещё» в банке теста. */
    public function generate(Request $request, Test $test)
    {
        $this->author($test);
        $data = $this->validateGeneration($request, false);
        $run = $this->startRun($test, $data);

        return ['run' => $this->ui->run($run)];
    }

    public function run(GenerationRun $run)
    {
        abort_unless($run->user_id === CurrentUser::teacher()->id, 404);

        return ['run' => $this->ui->run($run)];
    }

    public function questions(Test $test)
    {
        $this->author($test);

        return ['questions' => $this->ui->testQuestions($test), 'test' => $this->ui->testHead($test)];
    }

    /** Новый вопрос в банке теста (ручное добавление): пустой шаблон нужного типа. */
    public function addQuestion(Request $request, Test $test)
    {
        $this->author($test);
        $this->notStarted($test);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'after' => 'nullable|string|max:20',
            'copy' => 'nullable|string|max:20',
        ]);
        $course = CurrentUser::course();
        $template = ! empty($data['copy']) ? $test->questions()->where('code', $data['copy'])->first() : null;

        $q = new Question($template ? $template->only(['type', 'difficulty', 'topic', 'points', 'text', 'context', 'options', 'explanation', 'reference', 'criteria', 'sql_schema', 'tags']) : [
            'type' => $data['type'],
            'difficulty' => 'medium',
            'topic' => ($course->topics ?? [])[0] ?? null,
            'points' => $data['type'] === 'open' ? 3 : 1,
            'text' => '',
            'options' => $this->templateOptions($data['type']),
            'criteria' => $data['type'] === 'open' ? [['Ответ по существу вопроса', 2], ['Приведён пример', 1]] : null,
        ]);
        $q->fill([
            'code' => Question::nextCode(),
            'course_id' => $course->id,
            'user_id' => CurrentUser::teacher()->id,
            'source' => 'Добавлен вручную',
            'status' => 'approved',
        ]);
        $q->addHistory($template ? 'Скопирован из '.$template->code : 'Преподаватель добавил вопрос вручную');

        DB::transaction(function () use ($test, $q, $data) {
            $q->save();
            $this->insertAt($test, $q, $data['after'] ?? null);
        });

        return ['question' => $this->ui->bankQuestion($q), 'questions' => $this->ui->testQuestions($test)];
    }

    /** Копировать вопросы из других своих тестов: в этом тесте появляются их копии. */
    public function import(Request $request, Test $test)
    {
        $this->author($test);
        $this->notStarted($test);
        $data = $request->validate(['ids' => 'required|array|min:1|max:300', 'ids.*' => 'string|max:20']);
        $teacher = CurrentUser::teacher();
        $have = $test->questions()->get();
        $sources = Question::whereIn('code', $data['ids'])->where('course_id', $test->course_id)
            ->whereHas('tests', fn ($t) => $t->where('user_id', $teacher->id))->get();

        $added = DB::transaction(function () use ($test, $sources, $have) {
            $added = 0;
            foreach ($sources as $src) {
                // Уже есть в тесте (сам вопрос или его копия с тем же текстом) — не дублируем
                if ($have->contains(fn ($q) => $q->id === $src->id || ($q->text === $src->text && $q->type === $src->type))) {
                    continue;
                }
                $copy = $src->replicate(['code', 'generation_run_id', 'insight', 'history']);
                $copy->code = Question::nextCode();
                $copy->user_id = CurrentUser::teacher()->id;
                $copy->status = 'approved';
                $copy->history = [];
                $copy->addHistory('Скопирован из '.$src->code);
                $copy->save();
                $this->insertAt($test, $copy, null);
                $added++;
            }

            return $added;
        });

        return ['added' => $added, 'questions' => $this->ui->testQuestions($test)];
    }

    /** Свои тесты и их вопросы для окна «Из других тестов». */
    public function library(Test $test)
    {
        $this->author($test);
        $here = $test->questions()->get(['questions.id', 'text', 'type']);
        $tests = Test::where('course_id', $test->course_id)->where('user_id', CurrentUser::teacher()->id)
            ->whereKeyNot($test->id)->with('questions')->orderByDesc('id')->get()
            ->filter(fn (Test $t) => $t->questions->isNotEmpty());

        return ['tests' => $tests->map(fn (Test $t) => [
            'id' => $t->code,
            'title' => $t->title,
            'questions' => $t->questions->map(fn (Question $q) => [
                'id' => $q->code,
                'text' => $q->text,
                'type' => $q->type,
                'meta' => (Question::TYPES[$q->type] ?? $q->type).' · '.(Question::DIFFICULTIES[$q->difficulty] ?? ''),
                'inTest' => $here->contains(fn ($h) => $h->id === $q->id || ($h->text === $q->text && $h->type === $q->type)),
            ])->values()->all(),
        ])->values()->all()];
    }

    /** Убрать вопросы из банка теста. Вопрос, которого больше нигде нет и на который не отвечали, удаляется. */
    public function remove(Request $request, Test $test)
    {
        $this->author($test);
        $this->notStarted($test);
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'string|max:20']);
        $questions = $test->questions()->whereIn('code', $data['ids'])->get();
        if (in_array($test->status, ['running', 'training'], true) && $test->questions()->count() - $questions->count() < 1) {
            return response()->json(['message' => 'В открытом тесте должен остаться хотя бы один вопрос'], 422);
        }
        DB::transaction(function () use ($test, $questions) {
            $test = Test::lockForUpdate()->findOrFail($test->id);
            $this->notStarted($test);
            $test->questions()->detach($questions->pluck('id'));
            if ($test->status === 'running' && ($problem = AdaptiveQuestionBank::shortage($test, $test->settings ?? [], true))) {
                abort(422, $problem['text']);
            }
            foreach ($questions as $q) {
                if (! $q->tests()->exists() && ! Answer::where('question_id', $q->id)->exists()) {
                    $q->delete();
                }
            }
        });

        return ['removed' => $questions->count(), 'questions' => $this->ui->testQuestions($test)];
    }

    /** Порядок вопросов в банке теста. */
    public function reorder(Request $request, Test $test)
    {
        $this->author($test);
        $this->notStarted($test);
        $data = $request->validate(['ids' => 'required|array|max:500', 'ids.*' => 'string|max:20']);
        $ids = Question::whereIn('code', $data['ids'])->pluck('id', 'code');
        DB::transaction(function () use ($test, $data, $ids) {
            foreach (array_values($data['ids']) as $i => $code) {
                if ($id = $ids[$code] ?? null) {
                    $test->questions()->updateExistingPivot($id, ['position' => $i + 1]);
                }
            }
        });

        return ['questions' => $this->ui->testQuestions($test)];
    }

    /** «Одобрить все»: вопросы с пометкой Критика или новые становятся рабочими. */
    public function approveAll(Test $test)
    {
        $this->author($test);
        foreach ($test->questions()->where('status', 'pending')->get() as $q) {
            $q->status = 'approved';
            $q->flag_text = $q->flag_level = null;
            $q->addHistory('Преподаватель одобрил');
            $q->save();
        }

        return ['questions' => $this->ui->testQuestions($test)];
    }

    /** Параметры теста: каждое поле сохраняется сразу. */
    public function settings(Request $request, Test $test)
    {
        $this->author($test);
        $data = $request->validate(self::ADAPTIVE_RULES + [
            'title' => 'sometimes|string|min:1|max:255',
            'opens_at' => 'sometimes|nullable|date',
            'deadline_at' => 'sometimes|nullable|date',
            'minutes' => 'sometimes|integer|min:0|max:600',
            'attempts' => 'sometimes|integer|min:1|max:99',
            'weight' => 'sometimes|nullable|numeric|min:0|max:1000',
            'bank_size' => 'sometimes|nullable|integer|min:1|max:500',
            'shuffle' => 'sometimes|boolean',
            'individual' => 'sometimes|boolean',
            'review' => 'sometimes|boolean',
            'auto_grade' => 'sometimes|boolean',
            'proctoring' => 'sometimes|boolean',
            'training' => 'sometimes|boolean',
            'groups' => 'sometimes|array|max:50',
            'groups.*' => ['integer', Rule::exists('student_groups', 'id')->where('course_id', $test->course_id)
                ->where(fn ($query) => $query->where('user_id', CurrentUser::teacher()->id)
                    ->orWhereIn('id', $test->groups()->pluck('student_groups.id')))],
        ], ['title.min' => 'Название не может быть пустым']);

        DB::transaction(function () use ($test, $data) {
            $test = Test::lockForUpdate()->findOrFail($test->id);
            $opens = array_key_exists('opens_at', $data) ? ($data['opens_at'] ? Carbon::parse($data['opens_at']) : null) : $test->opens_at;
            $deadline = array_key_exists('deadline_at', $data) ? ($data['deadline_at'] ? Carbon::parse($data['deadline_at']) : null) : $test->deadline_at;
            if ($opens && $deadline && $deadline->lte($opens)) {
                abort(422, 'Тест должен закрываться позже, чем открывается');
            }
            $settings = $test->settings ?? [];
            $adaptive = (bool) ($data['adaptive'] ?? $settings['adaptive'] ?? false);
            $locked = ['shuffle', 'individual', 'bank_size', ...array_keys(self::ADAPTIVE_RULES)];
            if ($adaptive) {
                $locked[] = 'minutes';
            }
            if (array_intersect($locked, array_keys($data)) && $test->attempts()->exists()) {
                abort(409, 'Тест уже проходили — правила и состав варианта менять нельзя');
            }
            if ($adaptive && ($data['training'] ?? ! $test->graded)) {
                abort(422, 'Адаптивная сложность доступна только в оцениваемом тесте');
            }
            foreach (['adaptive_count', 'adaptive_threshold'] as $key) {
                if (array_key_exists($key, $data)) {
                    $settings[$key] = (int) $data[$key];
                }
            }
            if (array_key_exists('adaptive', $data)) {
                $settings['adaptive'] = $adaptive;
            }
            if ($adaptive && $test->status === 'running' && array_intersect(['adaptive', 'adaptive_count'], array_keys($data))) {
                if ($problem = AdaptiveQuestionBank::shortage($test, $settings, true)) {
                    abort(422, $problem['text']);
                }
            }
            foreach (['shuffle', 'individual', 'auto_grade', 'proctoring'] as $key) {
                if (array_key_exists($key, $data)) {
                    $settings[$key] = (bool) $data[$key];
                }
            }
            if (array_key_exists('review', $data)) {
                // Правильные ответы студент не видит никогда: только свои ответы, баллы и рекомендации
                $settings['review'] = $data['review'] ? 'answers' : 'none';
                $settings['show_review'] = (bool) $data['review'];
            }
            if (array_key_exists('weight', $data)) {
                $settings['weight'] = $data['weight'] === null || $data['weight'] === '' ? null : round((float) $data['weight'], 1);
            }
            if (array_key_exists('bank_size', $data)) {
                $settings['bank_size'] = $data['bank_size'];
            }
            if (! empty($settings['individual']) && empty($settings['bank_size'])) {
                $settings['bank_size'] = max(1, min(10, $test->questions()->count()));
            }
            $update = ['settings' => $settings, 'opens_at' => $opens, 'deadline_at' => $deadline];
            foreach (['title' => 'title', 'minutes' => 'minutes', 'attempts' => 'attempts_allowed'] as $in => $col) {
                if (array_key_exists($in, $data)) {
                    $update[$col] = is_string($data[$in]) ? trim($data[$in]) : $data[$in];
                }
            }
            if (array_key_exists('training', $data)) {
                $update['graded'] = ! $data['training'];
                if (in_array($test->status, ['running', 'training'], true)) {
                    $update['status'] = $data['training'] ? 'training' : 'running';
                }
                $settings['publish_as'] = $data['training'] ? 'training' : 'running';
                $update['settings'] = $settings;
            }
            if (array_key_exists('groups', $data)) {
                $test->groups()->sync(array_values(array_unique($data['groups'])));
                $update['audience'] = 'groups';
            }
            $test->update($update);
        });
        $test->refresh();

        return ['settings' => $this->ui->testSettings($test), 'test' => $this->ui->testHead($test)];
    }

    /** Проверка перед публикацией: только проблемы. Без красных проблем тест публикуется. */
    public function publish(Request $request, Test $test)
    {
        $this->author($test);
        return DB::transaction(function () use ($request, $test) {
            $test = Test::lockForUpdate()->findOrFail($test->id);
            return $this->publishChecked($test, $request->boolean('check'));
        });
    }

    private function publishChecked(Test $test, bool $check): array
    {
        $problems = $this->problems($test);
        if ($check || collect($problems)->contains('level', 'red')) {
            return ['problems' => $problems, 'published' => false];
        }
        foreach ($test->questions()->where('status', 'pending')->get() as $q) {
            $q->update(['status' => 'approved', 'flag_text' => null, 'flag_level' => null]);
        }
        $training = ($test->settings['publish_as'] ?? null) === 'training' || ! $test->graded;
        $test->update([
            'status' => $training ? 'training' : 'running',
            'opens_at' => $test->opens_at ?? now(),
        ]);

        return ['problems' => [], 'published' => true, 'test' => $this->ui->testHead($test->fresh())];
    }

    /** Закрыть приём досрочно, открыть снова или вернуть в черновики. */
    public function status(Request $request, Test $test)
    {
        $this->author($test);
        $data = $request->validate(['status' => ['required', Rule::in(['closed', 'running', 'draft'])]]);
        return DB::transaction(function () use ($test, $data) {
            $test = Test::lockForUpdate()->findOrFail($test->id);
            return $this->changeStatus($test, $data['status']);
        });
    }

    private function changeStatus(Test $test, string $status)
    {
        if ($status === 'draft' && $test->attempts()->exists()) {
            return response()->json(['message' => 'Тест уже проходили — вернуть его в черновики нельзя'], 409);
        }
        if ($status === 'running' && ($problem = $this->questionContentProblem($test))) {
            return response()->json(['message' => $problem['title']], 422);
        }
        if ($status === 'running' && ($problem = AdaptiveQuestionBank::shortage($test, $test->settings ?? [], true))) {
            return response()->json(['message' => $problem['text']], 422);
        }
        $update = ['status' => $status];
        if ($status === 'running' && $test->deadline_at?->isPast()) {
            $update['deadline_at'] = now()->addWeek()->setTime(23, 59);
        }
        $test->update($update);

        return ['test' => $this->ui->testHead($test->fresh())];
    }

    /** Обложка: загрузить картинку или собрать узор по названию. */
    public function cover(Request $request, Test $test)
    {
        $this->author($test);
        if ($request->boolean('generate')) {
            $path = 'covers/'.$test->code.'-'.Str::random(6).'.svg';
            Storage::put($path, $this->patternSvg($test->title.microtime()));
        } else {
            $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120'],
                ['image.required' => 'Выберите картинку', 'image.image' => 'Нужна картинка JPG, PNG или WebP', 'image.max' => 'Картинка больше 5 МБ']);
            $path = $request->file('image')->store('covers');
        }
        if ($test->cover_path) {
            Storage::delete($test->cover_path);
        }
        $test->update(['cover_path' => $path]);

        return ['cover' => $this->ui->cover($test)];
    }

    public function removeCover(Test $test)
    {
        $this->author($test);
        if ($test->cover_path) {
            Storage::delete($test->cover_path);
        }
        $test->update(['cover_path' => null]);

        return ['cover' => $this->ui->cover($test)];
    }

    public function destroy(Test $test)
    {
        $this->author($test);
        DB::transaction(function () use ($test) {
            $questions = $test->questions()->get();
            $test->delete();
            // Вопросы банка этого теста, которых нет в других тестах и на которые не отвечали, удаляются вместе с ним
            foreach ($questions as $q) {
                if (! $q->tests()->exists() && ! Answer::where('question_id', $q->id)->exists()) {
                    $q->delete();
                }
            }
        });
        if ($test->cover_path) {
            Storage::delete($test->cover_path);
        }

        return response()->noContent();
    }

    // ─────────────────────────────────────────────

    private function problems(Test $test): array
    {
        $out = [];
        $count = $test->questions()->count();
        if ($problem = $this->questionContentProblem($test)) {
            $out[] = $problem;
        }
        if ($test->groups()->doesntExist() && $test->audience === 'groups') {
            $out[] = ['level' => 'red', 'code' => 'groups', 'title' => 'Не выбрана группа', 'text' => 'Тест никто не увидит'];
        }
        if ($test->deadline_at && $test->deadline_at->isPast()) {
            $out[] = ['level' => 'red', 'code' => 'dates', 'title' => 'Срок уже прошёл', 'text' => 'Перенесите дату закрытия'];
        }
        if ($problem = AdaptiveQuestionBank::shortage($test, $test->settings ?? [])) {
            $out[] = $problem;
        }
        if (! $test->setting('adaptive') && $test->isIndividual() && $test->bankSize() && $count > 0 && $count < $test->bankSize()) {
            $out[] = ['level' => 'amber', 'code' => 'bank', 'title' => 'В банке меньше вопросов, чем в варианте',
                'text' => 'Каждый получит все '.$count.' вместо '.$test->bankSize()];
        }
        $pending = $test->questions()->where('status', 'pending')->count();
        if ($pending) {
            $out[] = ['level' => 'amber', 'code' => 'pending', 'title' => $pending.' '.$this->ui->plural($pending, 'вопрос ещё не просмотрен', 'вопроса ещё не просмотрены', 'вопросов ещё не просмотрены'),
                'text' => 'В тест они попадут как есть'];
        }
        $badOpen = $test->questions()->where('type', 'open')->get()->filter(fn ($q) => ! $q->criteria || array_sum(array_column($q->criteria, 1)) !== (int) $q->points)->count();
        if ($badOpen) {
            $out[] = ['level' => 'amber', 'code' => 'criteria', 'title' => 'Критерии не сходятся с баллами',
                'text' => $badOpen.' '.$this->ui->plural($badOpen, 'развёрнутый вопрос', 'развёрнутых вопроса', 'развёрнутых вопросов')];
        }

        return $out;
    }

    private function questionContentProblem(Test $test): ?array
    {
        $texts = $test->questions()->when($test->setting('adaptive'), fn ($q) => $q->where('status', '!=', 'rejected'))->pluck('questions.text');
        if ($texts->isEmpty()) {
            return ['level' => 'red', 'code' => 'questions', 'title' => 'В банке нет вопросов', 'text' => 'Студенту нечего проходить'];
        }
        $blank = $texts->filter(fn ($text) => ! preg_match('/\S/u', (string) $text))->count();
        if ($blank) {
            return ['level' => 'red', 'code' => 'questions', 'title' => 'Заполните текст вопросов', 'text' => 'Без текста: '.$blank];
        }

        return null;
    }

    private function validateGeneration(Request $request, bool $withTitle): array
    {
        $data = $request->validate([
            'title' => $withTitle ? 'required|string|max:255' : 'nullable',
            'notes' => 'nullable|string|max:2000',
            'material_ids' => 'required|array|min:1|max:20',
            'material_ids.*' => ['integer', Rule::exists('materials', 'id')->where('course_id', CurrentUser::course()->id)],
            'count' => 'required|integer|min:1|max:60',
            'types' => 'required|array|min:1',
            'types.*' => Rule::in(array_keys(Question::TYPES)),
            'difficulty' => 'nullable|array',
            'difficulty.*' => Rule::in(['easy', 'medium', 'hard']),
            'lang' => 'nullable|string|max:10',
        ], [
            'title.required' => 'Назовите тест',
            'material_ids.required' => 'Добавьте хотя бы один материал',
            'types.required' => 'Выберите хотя бы один тип вопросов',
        ]);
        $ready = Material::whereIn('id', $data['material_ids'])->where('has_text', true)->count();
        if (! $ready) {
            abort(response()->json(['message' => 'В материалах не найден текст — загрузите PDF с текстовым слоем, DOCX или PPTX'], 422));
        }
        $levels = array_values(array_unique($data['difficulty'] ?? []));
        $data['difficulty'] = $levels ?: 'mixed';

        return $data;
    }

    private function startRun(Test $test, array $data): GenerationRun
    {
        $run = GenerationRun::create([
            'course_id' => $test->course_id,
            'user_id' => CurrentUser::teacher()->id,
            'status' => 'queued',
            'params' => [
                'material_ids' => array_map('intval', $data['material_ids']),
                'types' => $data['types'],
                'count' => (int) $data['count'],
                'difficulty' => $data['difficulty'],
                'lang' => $data['lang'] ?? 'ru',
                'notes' => $data['notes'] ?? null,
                'test_id' => $test->id,
            ],
        ]);
        try {
            RunGenerationPipeline::dispatch($run);
        } catch (Throwable $e) {
            report($e);
            GenerationPipeline::markFailed($run, 'Не удалось запустить агентов: '.$e->getMessage());
        }
        try {
            QueueWorker::ensureRunning();
        } catch (Throwable $e) {
            report($e);
        }

        return $run->fresh();
    }

    private function insertAt(Test $test, Question $q, ?string $after): void
    {
        $list = $test->questions()->get()->pluck('code')->all();
        $pos = $after !== null && ($i = array_search($after, $list, true)) !== false ? $i + 1 : count($list);
        array_splice($list, $pos, 0, [$q->code]);
        $test->questions()->attach($q->id, ['position' => $pos + 1]);
        $ids = Question::whereIn('code', $list)->pluck('id', 'code');
        foreach ($list as $i => $code) {
            $test->questions()->updateExistingPivot($ids[$code], ['position' => $i + 1]);
        }
    }

    private function templateOptions(string $type): ?array
    {
        return match ($type) {
            'single' => [['text' => '', 'correct' => true], ['text' => ''], ['text' => ''], ['text' => '']],
            'multiple' => [['text' => '', 'correct' => true], ['text' => '', 'correct' => true], ['text' => ''], ['text' => '']],
            'tf' => [['text' => 'Верно', 'correct' => true], ['text' => 'Неверно']],
            'match' => [['text' => ' — '], ['text' => ' — '], ['text' => ' — ']],
            default => null,
        };
    }

    private function author(Test $test): void
    {
        $this->onlyAuthor($test, 'Менять тест');
    }

    private function notStarted(Test $test): void
    {
        if ($test->attempts()->exists()) {
            abort(response()->json(['message' => 'Тест уже проходили — состав вопросов менять нельзя. Создайте новый тест и добавьте в него вопросы из этого'], 409));
        }
    }

    /** Абстрактная обложка-узор: мягкие пятна в цветах интерфейса, разные для каждого нажатия. */
    private function patternSvg(string $seed): string
    {
        mt_srand(crc32($seed));
        $palette = ['#9CCDEB', '#C8B9F0', '#AAE1C8', '#FFD7BE', '#7FB5E6', '#E6B8E8'];
        $bg = ['#E1F2FB', '#EFE8FB', '#EAF4EE', '#FFF1DC'][mt_rand(0, 3)];
        $blobs = '';
        for ($i = 0; $i < 5; $i++) {
            $blobs .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="%s" opacity="0.7"/>', mt_rand(0, 640), mt_rand(0, 240), mt_rand(60, 160), $palette[mt_rand(0, 5)]);
        }
        mt_srand();

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 240" preserveAspectRatio="xMidYMid slice">'
            .'<defs><filter id="b" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="40"/></filter></defs>'
            .'<rect width="640" height="240" fill="'.$bg.'"/><g filter="url(#b)">'.$blobs.'</g></svg>';
    }
}
