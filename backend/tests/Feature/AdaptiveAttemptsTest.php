<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Test;
use App\Models\User;
use App\Http\Controllers\Api\QuestionController;
use App\Services\AttemptService;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

class AdaptiveAttemptsTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    private AttemptService $attempts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccountsAndCourse();
        $this->attempts = app(AttemptService::class);
    }

    private function adaptive(bool $manual = false): Test
    {
        $questions = [];
        foreach (['easy', 'medium', 'hard'] as $level) {
            for ($i = 1; $i <= 2; $i++) {
                $code = $level.$i;
                $questions[] = $manual ? $this->question($code, ['difficulty' => $level, 'type' => 'open',
                    'text' => $code, 'criteria' => [['Ответ', 1]]]) : $this->singleQuestion($code, 0, ['difficulty' => $level]);
            }
        }

        return $this->makeTest('adaptive', $questions, ['graded' => true, 'minutes' => 25, 'deadline_at' => now()->addHours(2),
            'settings' => ['adaptive' => true, 'adaptive_count' => 2, 'auto_grade' => ! $manual]]);
    }

    private function submitLevel(Attempt $attempt, mixed $value): Attempt
    {
        $this->attempts->save($attempt, $attempt->questionList()->mapWithKeys(fn ($q) => [$q->code => $value])->all(), [], 0);

        return $this->attempts->submit($attempt);
    }

    public function test_adaptive_sets_minimize_overlap_with_already_issued_sets_in_each_level(): void
    {
        $questions = [];
        foreach (['easy', 'medium'] as $level) {
            foreach (range(1, 30) as $number) {
                $questions[] = $this->singleQuestion($level.$number, 0, ['difficulty' => $level]);
            }
        }
        $test = $this->makeTest('adaptive-varied', $questions, [
            'graded' => true, 'group_name' => null, 'settings' => ['adaptive' => true, 'shuffle' => false],
        ]);
        $students = collect([$this->student(), ...User::factory()->count(19)->create(['role' => User::ROLE_STUDENT])]);
        $easy = $students->map(fn (User $student) => $this->attempts->start($test, $student, 'easy'));
        $easyIds = $easy->pluck('question_ids');

        $this->assertSame(array_fill(0, 20, 15), $easyIds->map(fn (array $ids) => count(array_unique($ids)))->all());
        $uniqueSets = $easyIds->map(function (array $ids) {
            sort($ids);

            return implode(',', $ids);
        })->unique();
        $this->assertCount(20, $uniqueSets);
        $this->assertSame([], array_intersect($easyIds[0], $easyIds[1]));
        $overlap = [count(array_intersect($easyIds[0], $easyIds[2])), count(array_intersect($easyIds[1], $easyIds[2]))];
        sort($overlap);
        $this->assertSame([7, 8], $overlap);
        $this->assertSame($easyIds[0], $this->attempts->start($test, $students[0], 'easy')->question_ids);

        foreach ($easy->take(2) as $attempt) {
            $this->submitLevel($attempt, [0]);
        }
        $firstMedium = $this->attempts->start($test, $students[0], 'medium');
        $secondMedium = $this->attempts->start($test, $students[1], 'medium');
        $this->assertCount(15, $firstMedium->question_ids);
        $this->assertCount(15, $secondMedium->question_ids);
        $this->assertSame([], array_intersect($firstMedium->question_ids, $secondMedium->question_ids));
        $this->assertSame(['medium'], $secondMedium->questionList()->pluck('difficulty')->unique()->values()->all());
    }

    public function test_level_is_stable_and_only_explicitly_advances(): void
    {
        $test = $this->adaptive();
        $student = $this->student();
        $easy = $this->attempts->start($test, $student, 'easy');
        $this->assertSame(['easy'], $easy->questionList()->pluck('difficulty')->unique()->values()->all());
        $duplicate = $this->attempts->start($test, $student, 'easy');
        $this->assertSame($easy->question_ids, $duplicate->question_ids);
        $this->assertTrue($easy->is($duplicate));
        $this->assertEquals($easy->endsAt(), $duplicate->endsAt());
        $this->assertSame(75, $this->submitLevel($easy, [0])->adaptive_score);
        $this->assertTrue($easy->is($this->attempts->start($test, $student)));
        $this->assertFalse($test->reviewOpenFor($student));
        $this->travel(10)->minutes();
        $medium = $this->attempts->start($test, $student, 'medium');
        $this->assertEquals($medium->started_at->copy()->addMinutes(25), $medium->endsAt());
        $this->assertNull($this->submitLevel($medium, [1])->adaptive_score);
        $state = $test->adaptiveState($student);
        $this->assertSame(75, $state['bestScore']);
        $this->assertSame('finished', $state['state']);
        $this->assertTrue($test->reviewOpenFor($student));
        $this->expectException(HttpException::class);
        $this->attempts->start($test, $student, 'hard');
    }

    public function test_student_can_finish_once_after_passing(): void
    {
        $test = $this->adaptive();
        $student = $this->student();
        $easy = $this->submitLevel($this->attempts->start($test, $student, 'easy'), [0]);
        $this->actingAs($student)->postJson("/api/attempts/{$easy->id}/finish")->assertOk();
        $finishedAt = $easy->fresh()->adaptive_finished_at;
        $this->travel(3)->minutes();
        $this->postJson("/api/attempts/{$easy->id}/finish")->assertOk();
        $this->assertEquals($finishedAt, $easy->fresh()->adaptive_finished_at);
        $this->expectException(HttpException::class);
        $this->attempts->start($test, $student, 'medium');
    }

    public function test_three_passed_levels_finish_without_a_fourth_attempt(): void
    {
        $test = $this->adaptive();
        $student = $this->student();
        foreach (['easy' => 75, 'medium' => 90, 'hard' => 100] as $level => $expected) {
            $attempt = $this->attempts->start($test, $student, $level);
            $this->assertSame([$level], $attempt->questionList()->pluck('difficulty')->unique()->values()->all());
            $this->assertSame($expected, $this->submitLevel($attempt, [0])->adaptive_score);
        }
        $state = $test->adaptiveState($student);
        $this->assertSame('finished', $state['state']);
        $this->assertNull($state['nextLevel']);
        $this->assertSame(100, $state['bestScore']);
        $this->assertTrue($attempt->is($this->attempts->start($test, $student, 'hard')));
        $this->assertSame(3, $test->attempts()->count());
    }

    public function test_manual_check_blocks_new_level_and_keeps_answers_private(): void
    {
        $test = $this->adaptive(true);
        $student = $this->student();
        $this->submitLevel($this->attempts->start($test, $student, 'easy'), 'Ответ');
        $this->travel(3)->hours();
        $this->assertFalse($test->reviewOpenFor($student));
        $this->assertContains($test->questions->first()->id, Test::secretQuestionIdsFor($student));
        $this->expectException(HttpException::class);
        $this->attempts->start($test, $student, 'medium');
    }

    public function test_deadline_pauses_until_all_answers_are_final_on_two_levels(): void
    {
        $this->freezeSecond();
        $test = $this->adaptive(true);
        $student = $this->student();
        $this->travel(110)->minutes();
        foreach (['easy', 'medium'] as $level) {
            $attempt = $this->submitLevel($this->attempts->start($test, $student, $level), 'Ответ');
            $this->assertSame('review', $test->adaptiveState($student)['state']);
            $answers = $attempt->answers()->orderBy('id')->get();
            foreach ($answers as $i => $answer) {
                $this->travel(2)->hours();
                $review = $answer->review;
                $review->update(['final_score' => 1, 'scores' => [1], 'status' => 'confirmed']);
                $this->attempts->applyReview($review);
                if ($i === 0) {
                    $this->assertNull($attempt->fresh()->adaptive_confirmed_at);
                    $this->assertSame('review', $test->adaptiveState($student)['state']);
                }
            }
            $this->assertEquals(now()->addMinutes(10), $test->personalDeadline($student));
            $this->attempts->recalculate($attempt);
            $this->assertEquals(now()->addMinutes(10), $test->personalDeadline($student));
        }
        $hard = $this->attempts->start($test, $student, 'hard');
        $this->assertEquals(now()->addMinutes(10), $hard->endsAt());
        $this->travel(10)->minutes();
        $this->assertSame(1, $this->attempts->finalizeOverdue());
        $this->assertSame(0, $this->attempts->finalizeOverdue());
        $this->assertNull($hard->fresh()->adaptive_score);
        $this->assertSame(90, $test->adaptiveState($student)['bestScore']);
    }

    public function test_threshold_uses_exact_fraction_and_only_the_final_mark_is_rounded(): void
    {
        $attempt = new Attempt(['adaptive_level' => 'easy', 'adaptive_rules' => ['threshold' => 85]]);
        $this->assertNull($attempt->levelScore(84.6, 100));
        $this->assertSame(61, $attempt->levelScore(85, 100));
        $this->assertSame(65, $attempt->levelScore(88.75, 100));
        $this->assertSame(66, $attempt->levelScore(90, 100));
        $this->assertSame(75, $attempt->levelScore(100, 100));
    }

    public function test_issued_adaptive_question_keeps_its_key_before_any_answer_is_saved(): void
    {
        $test = $this->adaptive();
        $student = $this->student();
        $attempt = $this->attempts->start($test, $student, 'easy');
        $this->assertSame(0, $attempt->answers()->count());
        $issued = $attempt->questionList()->first();
        $this->actingAs($this->teacher());
        $url = '/api/questions/'.$issued->code;
        $this->patchJson($url, ['points' => 3])->assertConflict();
        $this->postJson($url.'/regenerate')->assertConflict();
        $this->assertEquals(1, $issued->fresh()->points);
        $this->patchJson($url, ['explanation' => 'Уточнено пояснение'])->assertOk();
        $future = $test->questions()->where('difficulty', 'hard')->firstOrFail();
        $this->patchJson('/api/questions/'.$future->code, ['points' => 3])->assertOk();
        $ordinary = $this->makeTest('ordinary', [$this->singleQuestion('ordinary-question')]);
        $this->attempts->start($ordinary, $student);
        $this->patchJson('/api/questions/ordinary-question', ['points' => 3])->assertOk();
    }

    public function test_bulk_rejection_rolls_back_earlier_questions_when_a_level_would_be_empty(): void
    {
        $unused = $this->singleQuestion('unused');
        $test = $this->adaptive();
        $needed = $test->questions()->where('difficulty', 'hard')->firstOrFail();
        Route::post('/qa-bulk-reject', [QuestionController::class, 'bulk']);
        $this->actingAs($this->teacher())->postJson('/qa-bulk-reject', [
            'ids' => [$unused->code, $needed->code], 'action' => 'reject',
        ])->assertUnprocessable();
        $this->assertSame('approved', $unused->fresh()->status);
        $this->assertSame('approved', $needed->fresh()->status);
    }

    public function test_answers_can_be_saved_after_grading_fails_and_an_attempt_is_reopened(): void
    {
        $student = $this->student();
        $this->actingAs($student);
        $grading = $this->mock(GradingService::class);
        $grading->shouldReceive('grade')->twice()->andThrow(new \RuntimeException('temporary grading failure'));
        $service = app(AttemptService::class);
        $ordinary = $this->makeTest('ordinary', [$this->singleQuestion('ordinary-question')]);
        foreach ([$this->adaptive(), $ordinary] as $test) {
            $attempt = $service->start($test, $student);
            $code = $attempt->questionList()->first()->code;
            $endpoint = "/api/attempts/{$attempt->id}";
            $this->putJson($endpoint, ['answers' => [$code => [1]]])->assertOk();
            try {
                $service->submit($attempt);
                $this->fail('Ожидался сбой оценки.');
            } catch (\RuntimeException $error) {
                $this->assertSame('temporary grading failure', $error->getMessage());
            }
            $this->assertSame('in_progress', $attempt->fresh()->status);
            $this->putJson($endpoint, ['answers' => [$code => [0]]])->assertOk()->assertJsonPath('saved', true);
            $this->assertSame([0], $attempt->answers()->firstOrFail()->value);
            $this->assertNull($attempt->fresh()->submitted_at);
            $this->assertSame('confirmed', $this->attempts->submit($attempt->fresh())->status);
        }
    }
}
