<?php

namespace App\Http\Controllers\Api;

use App\Agents\Contracts\CriticAgent;
use App\Agents\Contracts\WriterAgent;
use App\Http\Controllers\Controller;
use App\Models\AgentLog;
use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\Test;
use App\Services\AdaptiveQuestionBank;
use App\Services\FrontendData;
use App\Services\GradingService;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuestionController extends Controller
{
    public function __construct(private FrontendData $data)
    {
    }

    /** GET /api/questions?status=&type[]=&difficulty[]=&topic[]=&material=&q= */
    public function index(Request $request)
    {
        $query = Question::where('course_id', CurrentUser::course()->id)->with('author:id,name');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }
        foreach (['type' => 'type', 'difficulty' => 'difficulty', 'topic' => 'topic'] as $param => $column) {
            if ($request->filled($param)) {
                $query->whereIn($column, (array) $request->input($param));
            }
        }
        if ($request->filled('material')) {
            $query->where('material_id', $request->material);
        }
        if ($request->filled('q')) {
            $like = '%'.$request->q.'%';
            $query->where(fn ($w) => $w->where('text', 'like', $like)->orWhere('code', 'like', $like));
        }

        return $query->orderBy('code')->get()->map(fn ($q) => $this->data->question($q));
    }

    public function show(Question $question)
    {
        $this->ownCourse($question);

        return $this->data->question($question);
    }

    /** «Добавить вручную»: пустой вопрос, который преподаватель заполняет в редакторе. */
    public function store(Request $request)
    {
        $data = $request->validate(['type' => ['sometimes', Rule::in(array_keys(Question::TYPES))]]);
        $course = CurrentUser::course();
        $type = $data['type'] ?? 'single';

        $q = new Question([
            'code' => Question::nextCode(),
            'course_id' => $course->id,
            'user_id' => CurrentUser::teacher()->id,
            'type' => $type,
            'difficulty' => 'medium',
            'topic' => ($course->topics ?? [])[0] ?? null,
            'source' => 'Добавлен вручную',
            'points' => 1,
            'status' => 'pending',
            'text' => 'Новый вопрос',
            'options' => [['text' => 'Верный вариант', 'correct' => true], ['text' => 'Неверный вариант'], ['text' => 'Неверный вариант'], ['text' => 'Неверный вариант']],
            'tags' => array_values(array_filter([($course->topics ?? [])[0] ?? null])),
        ]);
        $q->addHistory('Преподаватель добавил вопрос вручную');
        $q->save();

        return $this->data->question($q);
    }

    /**
     * Удалить вопрос можно, пока он нигде не использован: ни в одном тесте и без ответов студентов.
     * Иначе пропали бы результаты — такой вопрос отклоняют, а не удаляют.
     */
    public function destroy(Question $question)
    {
        abort_unless($question->course_id === CurrentUser::course()->id, 404);
        if (! $question->isOwnedBy(CurrentUser::teacher())) {
            abort(403, 'Удалить вопрос может только его автор: '.$question->author?->name);
        }
        if ($question->tests()->exists() || \App\Models\Answer::where('question_id', $question->id)->exists()) {
            return response()->json(['message' => 'Вопрос уже есть в тесте или на него отвечали студенты — удалить нельзя, отклоните его'], 409);
        }
        $question->delete();

        return response()->noContent();
    }

    /** Экспорт вопросов в Moodle XML (по умолчанию — все одобренные). */
    public function export(Request $request)
    {
        $course = CurrentUser::course();
        $query = Question::where('course_id', $course->id);
        $request->filled('ids') ? $query->whereIn('code', (array) $request->input('ids')) : $query->where('status', 'approved');
        $questions = $query->orderBy('topic')->orderBy('code')->get();

        $xml = new \XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('quiz');
        foreach ($questions->groupBy('topic') as $topic => $list) {
            $xml->startElement('question');
            $xml->writeAttribute('type', 'category');
            $xml->startElement('category');
            $xml->writeElement('text', '$course$/'.$course->title.'/'.($topic ?: 'Без темы'));
            $xml->endElement();
            $xml->endElement();
            foreach ($list as $q) {
                $this->moodleQuestion($xml, $q);
            }
        }
        $xml->endElement();

        return response($xml->outputMemory(), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="questions-moodle.xml"',
        ]);
    }

    private function moodleQuestion(\XMLWriter $xml, Question $q): void
    {
        $type = match ($q->type) {
            'single', 'multiple' => 'multichoice',
            'tf' => 'truefalse',
            'match' => 'matching',
            default => 'essay',
        };
        $html = fn (string $s) => nl2br(e($s), false);
        $text = ($q->context ? '<pre>'.e($q->context).'</pre>' : '').'<p>'.$html($q->text).'</p>';
        if ($q->type === 'sql') {
            $text .= '<p>Таблицы: '.e($q->sql_schema ?: '').'</p>';
        }
        $rich = function (string $tag, string $value, string $format = 'html') use ($xml) {
            $xml->startElement($tag);
            $xml->writeAttribute('format', $format);
            $xml->startElement('text');
            $xml->writeCdata($value);
            $xml->endElement();
            $xml->endElement();
        };

        $xml->startElement('question');
        $xml->writeAttribute('type', $type);
        $xml->startElement('name');
        $xml->writeElement('text', $q->code.' '.mb_substr($q->text, 0, 60));
        $xml->endElement();
        $rich('questiontext', $text);
        $rich('generalfeedback', $html((string) $q->explanation));
        $xml->writeElement('defaultgrade', (string) $q->points);

        if ($type === 'multichoice') {
            $correct = max(1, count($q->correctIndexes()));
            $xml->writeElement('single', $q->type === 'single' ? 'true' : 'false');
            $xml->writeElement('shuffleanswers', 'true');
            $xml->writeElement('answernumbering', 'abc');
            foreach ($q->options ?? [] as $o) {
                $xml->startElement('answer');
                $xml->writeAttribute('fraction', ! empty($o['correct']) ? (string) round(100 / $correct, 5) : ($q->type === 'multiple' ? (string) -round(100 / $correct, 5) : '0'));
                $xml->writeAttribute('format', 'html');
                $xml->startElement('text');
                $xml->writeCdata(e($o['text']));
                $xml->endElement();
                $xml->endElement();
            }
        } elseif ($type === 'truefalse') {
            $trueCorrect = ! empty(($q->options ?? [])[0]['correct']);
            foreach (['true' => $trueCorrect, 'false' => ! $trueCorrect] as $label => $ok) {
                $xml->startElement('answer');
                $xml->writeAttribute('fraction', $ok ? '100' : '0');
                $xml->writeElement('text', $label);
                $xml->endElement();
            }
        } elseif ($type === 'matching') {
            $parts = $q->matchParts();
            $xml->writeElement('shuffleanswers', 'true');
            foreach ($parts['terms'] as $i => $term) {
                $xml->startElement('subquestion');
                $xml->writeAttribute('format', 'html');
                $xml->writeElement('text', e($term));
                $xml->startElement('answer');
                $xml->writeElement('text', $parts['definitions'][$parts['key'][$i]]);
                $xml->endElement();
                $xml->endElement();
            }
            // Лишние определения — подвопросы без текста
            foreach ($parts['definitions'] as $j => $def) {
                if (! in_array($j, $parts['key'], true)) {
                    $xml->startElement('subquestion');
                    $xml->writeAttribute('format', 'html');
                    $xml->writeElement('text', '');
                    $xml->startElement('answer');
                    $xml->writeElement('text', $def);
                    $xml->endElement();
                    $xml->endElement();
                }
            }
        } else {
            $xml->writeElement('responseformat', $q->type === 'sql' ? 'monospaced' : 'editor');
            $xml->writeElement('responserequired', '1');
            $xml->writeElement('responsefieldlines', $q->type === 'sql' ? '8' : '12');
            $info = '<p><b>Эталон:</b></p><p>'.$html((string) $q->reference).'</p>';
            if ($q->criteria) {
                $info .= '<p><b>Критерии:</b></p><ol>'.collect($q->criteria)->map(fn ($c) => '<li>'.e($c[0]).' — '.$c[1].'</li>')->implode('').'</ol>';
            }
            $rich('graderinfo', $info);
        }
        $xml->endElement();
    }

    /** Сохранение правок преподавателя, одобрение или отклонение. */
    public function update(Request $request, Question $question)
    {
        $this->onlyAuthor($question, 'Изменить вопрос');
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
            'text' => 'sometimes|nullable|string|max:5000',
            'context' => 'sometimes|nullable|string|max:5000',
            'type' => ['sometimes', Rule::in(array_keys(Question::TYPES))],
            'difficulty' => ['sometimes', Rule::in(array_keys(Question::DIFFICULTIES))],
            'topic' => 'sometimes|string|max:255',
            'points' => 'sometimes|integer|min:1|max:100',
            'options' => 'sometimes|nullable|array',
            'options.*.text' => 'nullable|string|max:1000',
            'options.*.correct' => 'sometimes|boolean',
            'explanation' => 'sometimes|nullable|string|max:5000',
            'reference' => 'sometimes|nullable|string|max:10000',
            'criteria' => 'sometimes|nullable|array|max:8',
            'criteria.*' => 'array|size:2',
            'criteria.*.0' => 'required|string|max:500',
            'criteria.*.1' => 'required|integer|min:1|max:20',
            'tags' => 'sometimes|nullable|array',
            'critic' => 'sometimes|nullable|array',
            'fixApplied' => 'sometimes|boolean',
            'event' => 'sometimes|string|max:255',
        ]);

        if (isset($data['fixApplied'])) {
            $data['fix_applied'] = $data['fixApplied'];
        }
        // Черновик вопроса можно сохранять с пустыми полями: преподаватель заполнит их позже
        if (array_key_exists('text', $data)) {
            $data['text'] = (string) $data['text'];
        }
        if (! empty($data['options'])) {
            $data['options'] = array_map(fn ($o) => ['text' => (string) ($o['text'] ?? '')] + $o, array_values($data['options']));
        }
        if (($data['type'] ?? $question->type) === 'match' && ! empty($data['options'])) {
            $data['options'] = array_map(fn ($o) => ['text' => Question::normalizePair((string) $o['text'])] + $o, $data['options']);
        }
        // На вопрос уже отвечали: ключ, тип, баллы, эталон и критерии не меняются — иначе разойдутся
        // с уже выставленными оценками. Текст, пояснение и теги поправить можно
        $keyFields = ['type', 'options', 'points', 'reference', 'criteria'];
        // Варианты сравниваются по тексту и отметке «верный»: редактор может прислать их с лишними полями
        $norm = fn ($f, $v) => $f === 'options'
            ? array_map(fn ($o) => [trim((string) ($o['text'] ?? '')), ! empty($o['correct'])], array_values((array) $v))
            : $v;
        $changesKey = collect($keyFields)->contains(fn ($f) => array_key_exists($f, $data) && $norm($f, $data[$f]) != $norm($f, $question->{$f}));
        if ($changesKey && Answer::where('question_id', $question->id)->exists()) {
            return response()->json(['message' => 'На вопрос уже отвечали студенты: ключ, тип, баллы, эталон и критерии менять нельзя — оценки разошлись бы с ними. Отклоните вопрос и добавьте исправленный'], 409);
        }

        // Флаг критика снимаем, когда преподаватель принял решение
        if (in_array($data['status'] ?? null, ['approved', 'rejected'], true)) {
            $data['flag_text'] = null;
            $data['flag_level'] = null;
        }

        $question->fill(collect($data)->except(['fixApplied', 'event'])->all());
        $event = $data['event'] ?? match ($data['status'] ?? null) {
            'approved' => 'Преподаватель одобрил',
            'rejected' => 'Преподаватель отклонил',
            default => 'Преподаватель изменил вопрос',
        };
        $question->addHistory($event);
        if ($changesKey || $question->isDirty(['difficulty', 'status'])) {
            AdaptiveQuestionBank::saveQuestion($question, $changesKey);
        } else {
            $question->save();
        }

        return $this->data->question($question);
    }

    /** POST /api/questions/bulk {ids: [...], action: approve|reject} */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:2000',
            'ids.*' => 'string|max:20',
            'action' => ['required', Rule::in(['approve', 'reject', 'delete'])],
        ]);
        $questions = Question::where('course_id', CurrentUser::course()->id)->whereIn('code', $data['ids'])->get();
        if ($data['action'] === 'delete') {
            return $this->bulkDelete($questions);
        }
        $status = $data['action'] === 'approve' ? 'approved' : 'rejected';
        $teacher = CurrentUser::teacher();
        $foreign = $questions->reject(fn (Question $q) => $q->isOwnedBy($teacher))->count();
        $questions = $questions->filter(fn (Question $q) => $q->isOwnedBy($teacher));

        DB::transaction(function () use ($questions, $status) {
            foreach ($questions->sortBy('id') as $q) {
                $q->status = $status;
                $q->flag_text = $q->flag_level = null;
                $q->addHistory($status === 'approved' ? 'Преподаватель одобрил' : 'Преподаватель отклонил');
                AdaptiveQuestionBank::saveQuestion($q);
            }
        });

        return ['updated' => $questions->count(), 'ids' => $questions->pluck('code')->values(), 'foreign' => $foreign];
    }

    /**
     * Удаление выбранных вопросов — по тем же правилам, что и одного: только свои и только те,
     * что не стоят в тесте и на которые не отвечали студенты. Остальные пропускаются, их можно отклонить.
     */
    private function bulkDelete(Collection $questions): array
    {
        $teacher = CurrentUser::teacher();
        $ids = $questions->pluck('id');
        $used = DB::table('question_test')->whereIn('question_id', $ids)->pluck('question_id')
            ->merge(Answer::whereIn('question_id', $ids)->distinct()->pluck('question_id'))
            ->unique()->flip();
        $foreign = $questions->reject(fn (Question $q) => $q->isOwnedBy($teacher));
        $deletable = $questions->filter(fn (Question $q) => $q->isOwnedBy($teacher) && ! $used->has($q->id));
        Question::whereKey($deletable->pluck('id'))->delete();

        return [
            'deleted' => $deletable->pluck('code')->values(),
            'used' => $questions->filter(fn (Question $q) => $q->isOwnedBy($teacher) && $used->has($q->id))->count(),
            'foreign' => $foreign->count(),
        ];
    }

    /** Перегенерация: Составитель переписывает вопрос, Критик проверяет заново. */
    public function regenerate(Question $question, WriterAgent $writer, CriticAgent $critic)
    {
        $this->onlyAuthor($question, 'Перегенерировать вопрос');
        if (Answer::where('question_id', $question->id)->exists()) {
            return response()->json(['message' => 'На вопрос уже отвечали студенты — переписать его нельзя, оценки разошлись бы с ним'], 409);
        }
        AdaptiveQuestionBank::ensureKeyEditable($question);
        $draft = $writer->rewrite($question->only($question->getFillable()), $question->critic['checks'] ?? []);
        $verdict = $critic->review($draft);

        $question->fill(array_intersect_key($draft, array_flip(['text', 'context', 'options', 'explanation', 'reference', 'criteria', 'quote', 'points'])));
        $question->critic = ['score' => $verdict['score'], 'checks' => $verdict['checks']];
        $question->flag_text = $verdict['flag']['text'] ?? null;
        $question->flag_level = $verdict['flag']['level'] ?? null;
        $question->status = 'pending';
        $question->addHistory('Составитель переписал вопрос');
        AdaptiveQuestionBank::saveQuestion($question, changesKey: true);

        AgentLog::create(['agent' => 'writer', 'message' => $question->code.' переписан по запросу преподавателя']);

        return $this->data->question($question);
    }

    /**
     * Тренировка студента: проверить один ответ и вернуть пояснение.
     * {test: код тренировки} — вопрос из этой тренировки; {attempt: id} — работа над ошибками по своей сданной попытке.
     * Проверка отвечает «верно/неверно», поэтому ею можно подобрать ответ: она закрыта для вопросов,
     * которые студент ещё может получить в идущем тесте, и для попыток, после которых остались пересдачи.
     */
    public function check(Request $request, Question $question, GradingService $grading)
    {
        $student = CurrentUser::student();
        $data = $request->validate([
            'test' => 'nullable|string|max:20',
            'attempt' => 'nullable|integer',
            'answer' => 'nullable',
            'answer.*' => 'nullable|integer',
        ]);
        abort_if(is_string($request->input('answer')) && mb_strlen($request->input('answer')) > 10000, 422, 'Ответ слишком длинный');

        if (! empty($data['attempt'])) {
            $attempt = Attempt::where('user_id', $student->id)->where('status', '!=', 'in_progress')->find($data['attempt']);
            abort_unless($attempt && $attempt->answers()->where('question_id', $question->id)->exists(), 403, 'Вопроса нет в этой попытке');
            abort_unless($attempt->test->reviewOpenFor($student), 403, 'Проверка откроется, когда закончатся попытки или тест закроется');
            // Разбор без правильных ответов: проверка ответа на вопрос из этой попытки их бы показала
            abort_unless($attempt->test->reviewMode() === 'full', 403, 'В этом тесте правильные ответы не показываются');
        } else {
            $test = Test::visibleTo($student)->where('status', 'training')->where('code', $data['test'] ?? '')->first();
            abort_unless($test && $test->questions()->whereKey($question->id)->exists(), 403, 'Проверка доступна только в тренировке');
        }
        // Тот же вопрос может стоять в идущем или ещё не опубликованном тесте — там ответ пока секрет
        abort_if(in_array($question->id, Test::secretQuestionIdsFor($student), true), 403, 'Этот вопрос есть в идущем тесте — проверка откроется после него');

        return $this->feedback($grading, $question, $request->input('answer'), false, false);
    }

    /**
     * Пробное прохождение преподавателем: проверка с ключом. Для развёрнутого ответа
     * по запросу (agent=1) — оценка агентом-оценщиком, как у студентов.
     */
    public function previewCheck(Request $request, Question $question, GradingService $grading)
    {
        $this->ownCourse($question);
        return $this->feedback($grading, $question, $request->input('answer'), $request->boolean('agent'), true);
    }

    private function feedback(GradingService $grading, Question $q, mixed $answer, bool $withAgent, bool $withKey): array
    {
        $out = ['type' => $q->type, 'explanation' => $q->explanation, 'ref' => $q->source, 'max' => $q->points];

        if ($q->type === 'open') {
            // Развёрнутый ответ без агента не оценивается: показываем эталон и критерии для самопроверки
            // Эталон видит только преподаватель: студенту правильные ответы не показываются (2.0)
            $out += ['reference' => $withKey ? $q->reference : null, 'criteria' => $q->criteria ?? [], 'score' => null, 'correct' => null];
            if ($withAgent && GradingService::isAnswered($answer)) {
                $r = $grading->grade($q, (string) $answer);
                $out['score'] = $r['score'];
                $out['correct'] = $r['score'] >= $r['max'];
                $out['agent'] = $r['agent'] ?? null;
            }

            return $out;
        }

        $r = $grading->grade($q, $answer);
        $out += ['score' => $r['score'], 'correct' => $r['score'] >= $r['max'], 'criteria' => $r['criteria'] ?? []];
        $out['partial'] = $out['correct'] ? null : $this->partial($q, $answer, $r);
        if ($withKey) {
            $out['key'] = $this->keyText($q);
        }

        return $out;
    }

    /**
     * Ответ неверен, но не целиком: часть верных вариантов, часть пар или часть баллов за SQL.
     * Подсказка для самопроверки; в тесте вопросы с выбором и сопоставлением засчитываются только целиком.
     *
     * @return string|null что именно верно; null — верного нет совсем
     */
    private function partial(Question $q, mixed $answer, array $r): ?string
    {
        if ($q->type === 'sql') {
            return $r['score'] > 0 ? $r['score'].' из '.$r['max'].' '.$this->balls($r['max']) : null;
        }
        if ($q->type === 'match') {
            $key = $q->matchParts()['key'];
            $given = array_map('intval', array_values((array) ($answer ?? [])));
            $hit = count(array_filter($key, fn ($v, $i) => ($given[$i] ?? -1) === $v, ARRAY_FILTER_USE_BOTH));

            return $hit > 0 ? 'верно сопоставлено '.$hit.' из '.count($key) : null;
        }
        if ($q->type !== 'multiple') {
            return null;
        }
        $correct = $q->correctIndexes();
        $given = array_unique(array_map('intval', (array) ($answer ?? [])));
        $hit = count(array_intersect($given, $correct));
        $extra = count(array_diff($given, $correct));

        return $hit > 0 ? 'выбрано верных '.$hit.' из '.count($correct).($extra ? ', неверных — '.$extra : '') : null;
    }

    private function balls(int $n): string
    {
        $n %= 100;

        return $n > 10 && $n < 20 ? 'баллов' : match ($n % 10) { 1 => 'балла', default => 'баллов' };
    }

    /** Верный ответ словами — для разбора. */
    private function keyText(Question $q): string
    {
        return match ($q->type) {
            'match' => collect($q->matchParts()['terms'])->map(fn ($t, $i) => $t.' — '.$q->matchParts()['definitions'][$q->matchParts()['key'][$i]])->implode('; '),
            'sql', 'open' => (string) $q->reference,
            default => collect($q->options ?? [])->filter(fn ($o) => ! empty($o['correct']))->pluck('text')->implode('; '),
        };
    }
}
