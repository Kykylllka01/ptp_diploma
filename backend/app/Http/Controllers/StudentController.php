<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\Test;
use App\Services\AttemptService;
use App\Services\FrontendData;
use App\Services\UiData;
use App\Support\CurrentUser;
use Illuminate\Http\Request;

/** Экраны студента: мои тесты, перед началом, прохождение, результаты и разбор. */
class StudentController extends Controller
{
    public function __construct(private FrontendData $data, private UiData $ui, private AttemptService $attempts)
    {
    }

    public function tests()
    {
        // Брошенные попытки (время вышло, вкладка закрыта) сдаются с тем, что сохранилось
        $this->attempts->finalizeOverdue(null, CurrentUser::student());

        return view('student.tests', [
            'title' => 'Мои тесты', 'active' => 'tests', 'script' => 'student-tests',
            'appData' => $this->ui->studentTests(),
        ]);
    }

    /** Экран перед началом: сколько вопросов, минут и попыток, правила. */
    public function start(Test $test)
    {
        $student = CurrentUser::student();
        $test = Test::visibleTo($student)->where('course_id', CurrentUser::course()->id)->whereKey($test->id)->firstOrFail();
        $current = $this->attempts->current($test, $student);
        if ($current && ! $current->isSubmitted()) {
            return redirect()->route('student.test', ['test' => $test->code]);
        }

        return view('student.start', [
            'title' => $test->title, 'active' => 'tests', 'script' => 'student-start',
            'appData' => $this->ui->studentStart($test, $student),
        ]);
    }

    /** Прохождение теста. ?test=код — какой тест, ?mode=training — тренировка без оценки. */
    public function test(Request $request)
    {
        $training = $request->query('mode') === 'training';
        $student = CurrentUser::student();
        $this->attempts->finalizeOverdue(null, $student);
        $base = ['me' => $this->ui->me($student), 'course' => CurrentUser::course()->title, 'exitUrl' => route('student.tests')];

        // Тренировка по ошибкам: вопросы, на которые в сданной попытке дан неверный ответ
        if ($training && $request->filled('attempt')) {
            $source = Attempt::where('user_id', $student->id)->where('status', '!=', 'in_progress')->findOrFail($request->query('attempt'));
            abort_unless($source->test->reviewOpenFor($student), 403, 'Тренировка по ошибкам откроется, когда закончатся попытки или тест закроется');
            $wrong = $source->answers()->with('question')->get()
                ->filter(fn ($a) => $a->question->type !== 'open' && (float) $a->score < (float) $a->max_score)
                ->pluck('question_id')
                ->diff(Test::secretQuestionIdsFor($student, $source->test));
            $test = $source->test;
            $test->setRelation('questions', $test->questions()->whereIn('questions.id', $wrong)->get());
            $test->title = 'Тренировка по ошибкам · '.$test->title;

            return view('student.test', [
                'title' => $test->title, 'script' => 'player', 'testTitle' => $test->title,
                'appData' => $base + ['mode' => 'training'] + $this->data->attempt($test, null),
            ]);
        }

        $tests = Test::visibleTo($student)->where('course_id', CurrentUser::course()->id);
        $test = $request->filled('test')
            ? $tests->where('code', $request->query('test'))->firstOrFail()
            : $tests->where('status', $training ? 'training' : 'running')->orderBy('id')->firstOrFail();
        abort_if($training && $test->status !== 'training', 403, 'Этот тест нельзя открыть как тренировку');
        if ($test->status === 'training') {
            $training = true;
        }

        if ($training) {
            $attempt = null;
        } else {
            abort_unless($test->isOpenNow(), 403, 'Тест сейчас недоступен');
            abort_unless($test->questions()->exists(), 403, 'В тесте ещё нет вопросов');
            $current = $this->attempts->current($test, $student);
            if ($current && $current->isSubmitted() && $test->attempts_allowed <= $test->attempts()->where('user_id', $student->id)->count()) {
                return redirect()->route('student.result', ['attempt' => $current->id]);
            }
            $attempt = $this->attempts->start($test, $student);
        }

        return view('student.test', [
            'title' => $test->title, 'script' => 'player', 'testTitle' => $test->title,
            'appData' => $base + ['mode' => $training ? 'training' : 'test'] + $this->data->attempt($test, $attempt),
        ]);
    }

    public function results()
    {
        $this->attempts->finalizeOverdue(null, CurrentUser::student());

        return view('student.results', [
            'title' => 'Результаты', 'active' => 'results', 'script' => 'student-results',
            'appData' => $this->ui->studentResults(),
        ]);
    }

    /** Разбор попытки: ?attempt=ID, без параметра — последняя сданная. */
    public function result(Request $request)
    {
        $student = CurrentUser::student();
        $this->attempts->finalizeOverdue(null, $student);
        $attempt = $request->filled('attempt')
            ? Attempt::where('user_id', $student->id)->findOrFail($request->query('attempt'))
            : Attempt::where('user_id', $student->id)->where('status', '!=', 'in_progress')->latest('submitted_at')->first();
        if (! $attempt || ! $attempt->isSubmitted()) {
            return redirect()->route('student.results');
        }

        return view('student.result', [
            'title' => 'Разбор: '.$attempt->test->title, 'active' => 'results', 'script' => 'student-review',
            'appData' => $this->ui->studentReview($attempt),
        ]);
    }
}
