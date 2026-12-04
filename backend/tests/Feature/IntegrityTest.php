<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Review;
use App\Models\User;
use App\Services\AttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/** Целостность попыток, состава тестов и проверки: гонки, брошенные попытки, неверные данные. */
class IntegrityTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }

    private function open(): \App\Models\Question
    {
        return $this->question('Q-9', ['type' => 'open', 'points' => 3, 'text' => 'Что такое 1НФ?', 'reference' => 'Атомарные значения',
            'criteria' => [['Определение', 2], ['Пример', 1]]]);
    }

    public function test_double_submit_grades_once(): void
    {
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1), $this->open()]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $answers = ['Q-1' => [1], 'Q-9' => 'Все значения атомарны, например один телефон в ячейке'];

        $this->postJson("/api/attempts/{$attempt->id}/submit", ['answers' => $answers])->assertOk();
        $this->postJson("/api/attempts/{$attempt->id}/submit", ['answers' => $answers])->assertOk();

        $this->assertSame(1, Review::count());
        $this->assertSame(2, Answer::count());
        $this->assertTrue($attempt->fresh()->isSubmitted());
    }

    public function test_autosave_after_submit_does_not_overwrite_graded_answers(): void
    {
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1)]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $this->postJson("/api/attempts/{$attempt->id}/submit", ['answers' => ['Q-1' => [1]]])->assertOk();

        app(AttemptService::class)->save($attempt, ['Q-1' => [0]], [], 0);

        $this->assertSame([1], Answer::firstOrFail()->value);
    }

    public function test_abandoned_attempt_is_submitted_when_student_comes_back(): void
    {
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1)], ['minutes' => 10]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $this->putJson("/api/attempts/{$attempt->id}", ['answers' => ['Q-1' => [1]]])->assertOk();
        $attempt->update(['started_at' => now()->subMinutes(30)]);   // закрыл вкладку и не вернулся вовремя

        $this->get('/student/tests')->assertOk();

        $attempt->refresh();
        $this->assertTrue($attempt->isSubmitted());
        $this->assertEquals(1, $attempt->score);   // сохранённый ответ засчитан
    }

    public function test_finalize_command_submits_overdue_attempts(): void
    {
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1)], ['minutes' => 10]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        Attempt::query()->update(['started_at' => now()->subHour()]);

        $this->artisan('attempts:finalize')->expectsOutputToContain('Сдано попыток: 1')->assertSuccessful();
        $this->assertTrue(Attempt::firstOrFail()->isSubmitted());
    }

    public function test_attempt_stuck_in_grading_is_submitted_again(): void
    {
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1)], ['minutes' => 45]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $this->putJson("/api/attempts/{$attempt->id}", ['answers' => ['Q-1' => [1]]])->assertOk();
        // Процесс сдачи сняли посреди оценки: отметка «оценивается» осталась, оценка откатилась
        Attempt::query()->update(['status' => 'grading']);

        $this->artisan('attempts:finalize')->expectsOutputToContain('Сдано попыток: 0')->assertSuccessful();
        $this->assertSame('grading', $attempt->fresh()->status);   // свежая сдача ещё может идти — не трогаем

        $this->travel(11)->minutes();
        $this->artisan('attempts:finalize')->expectsOutputToContain('Сдано попыток: 1')->assertSuccessful();

        $attempt->refresh();
        $this->assertSame('confirmed', $attempt->status);
        $this->assertEquals(1, $attempt->score);
    }

    public function test_timer_ends_at_deadline_when_it_comes_before_attempt_time(): void
    {
        $this->travelTo(today()->setTime(12, 0));   // «сегодня до …» не должно зависеть от того, когда запущены тесты
        $this->makeTest('m1', [$this->singleQuestion('Q-1', 1)], ['minutes' => 45, 'deadline_at' => now()->addMinutes(20)]);
        $this->makeTest('m2', [$this->singleQuestion('Q-2', 1)], ['minutes' => 45, 'deadline_at' => now()->addHours(3)]);
        $this->makeTest('m3', [$this->singleQuestion('Q-3', 1)], ['minutes' => 0]);
        $this->actingAs($this->student());

        $cut = $this->get('/student/test?test=m1')->assertOk()->viewData('appData')['attempt'];
        $this->assertSame(now()->addMinutes(20)->getTimestampMs(), $cut['endsAt']);
        $this->assertTrue($cut['cutByDeadline']);
        $this->assertSame(now()->addMinutes(20)->format('H:i'), $cut['deadlineTime']);   // по часам сервера, не устройства

        $full = $this->get('/student/test?test=m2')->assertOk()->viewData('appData')['attempt'];
        $this->assertSame(now()->addMinutes(45)->getTimestampMs(), $full['endsAt']);
        $this->assertFalse($full['cutByDeadline']);

        $free = $this->get('/student/test?test=m3')->assertOk()->viewData('appData')['attempt'];
        $this->assertNull($free['endsAt']);
    }

    public function test_check_tells_partly_right_answer_from_wrong_one(): void
    {
        $this->question('Q-M', ['type' => 'multiple', 'points' => 2, 'text' => 'Что верно о 1НФ?', 'options' => [
            ['text' => 'Атомарные значения', 'correct' => true], ['text' => 'Нет повторяющихся групп', 'correct' => true],
            ['text' => 'Нет транзитивных зависимостей'], ['text' => 'Есть внешний ключ'],
        ]]);
        $match = $this->question('Q-P', ['type' => 'match', 'points' => 2, 'text' => 'Сопоставьте', 'options' => [
            ['text' => '1НФ — атомарные значения', 'correct' => true], ['text' => '2НФ — нет частичных зависимостей', 'correct' => true],
            ['text' => '3НФ — нет транзитивных зависимостей', 'correct' => true],
        ]]);
        $this->actingAs($this->teacher());
        $check = fn ($code, $answer) => $this->postJson("/api/questions/{$code}/preview-check", ['answer' => $answer])->assertOk()->json();

        $this->assertSame('выбрано верных 1 из 2, неверных — 1', $check('Q-M', [0, 2])['partial']);
        $this->assertSame('выбрано верных 1 из 2', $check('Q-M', [1])['partial']);
        $this->assertNull($check('Q-M', [2, 3])['partial']);                     // ни одного верного — просто «неверно»
        $this->assertNull($check('Q-M', [0, 1])['partial']);                     // полностью верно
        $this->assertSame(0, $check('Q-M', [0, 2])['score']);                    // засчитывается только целиком, как в тесте

        $key = $match->matchParts()['key'];
        $twoOfThree = [$key[0], $key[1], $key[1]];
        $this->assertSame('верно сопоставлено 2 из 3', $check('Q-P', $twoOfThree)['partial']);
        $this->assertTrue($check('Q-P', $key)['correct']);
    }

    public function test_answer_of_wrong_shape_does_not_break_submission(): void
    {
        $this->makeTest('m1', [$this->question('Q-1', ['type' => 'sql', 'points' => 2, 'text' => 'Все студенты', 'reference' => 'SELECT * FROM students']),
            $this->singleQuestion('Q-2', 1)]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();

        // Массив вместо SQL-строки и номера вариантов вне вопроса
        $this->putJson("/api/attempts/{$attempt->id}", ['answers' => ['Q-1' => [1, 2], 'Q-2' => [1, 99, -3]]])->assertOk();
        $this->postJson("/api/attempts/{$attempt->id}/submit")->assertOk();

        $this->assertNull(Answer::whereHas('question', fn ($q) => $q->where('code', 'Q-1'))->value('value'));
        $this->assertSame([1], Answer::whereHas('question', fn ($q) => $q->where('code', 'Q-2'))->first()->value);
    }






    public function test_answered_question_keeps_its_key_and_only_test_author_confirms_scores(): void
    {
        $q = $this->open();
        $this->makeTest('m1', [$q], ['user_id' => $this->teacher()->id]);
        $this->actingAs($this->student())->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $this->postJson("/api/attempts/{$attempt->id}/submit", ['answers' => ['Q-9' => 'Атомарные значения в каждой ячейке']])->assertOk();
        $review = Review::firstOrFail();

        // На вопрос ответили: эталон и критерии менять нельзя, текст — можно
        $this->actingAs($this->teacher());
        $this->patchJson('/api/questions/Q-9', ['criteria' => [['Определение', 3]]])->assertStatus(409);
        $this->patchJson('/api/questions/Q-9', ['reference' => 'Другой эталон'])->assertStatus(409);
        $this->postJson('/api/questions/Q-9/regenerate')->assertStatus(409);
        $this->patchJson('/api/questions/Q-9', ['text' => 'Что такое первая нормальная форма?', 'criteria' => [['Определение', 2], ['Пример', 1]]])->assertOk();

        // Оценку подтверждает автор теста, а не любой преподаватель курса
        $colleague = User::create(['name' => 'Петрова А. С.', 'email' => 'petrova@utmn.local', 'password' => 'colleague123', 'role' => User::ROLE_TEACHER]);
        $this->actingAs($colleague)->patchJson("/api/reviews/{$review->id}", ['scores' => [2, 1]])->assertForbidden();
        $this->actingAs($this->teacher())->patchJson("/api/reviews/{$review->id}", ['scores' => [2, 1]])->assertOk();
    }
}
