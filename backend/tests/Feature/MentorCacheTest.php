<?php

namespace Tests\Feature;

use App\Agents\Contracts\MentorAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

class MentorCacheTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }

    public function test_question_insight_refreshes_when_an_answer_changes(): void
    {
        $question = $this->singleQuestion('Q-A');
        $student = $this->student();
        $test = $this->makeTest('insight', [$question], ['user_id' => $this->teacher()->id]);
        $attempt = $test->attempts()->create(['user_id' => $student->id, 'status' => 'confirmed']);
        $answer = $attempt->answers()->create(['question_id' => $question->id, 'value' => [0], 'score' => 1, 'max_score' => 1]);
        $this->mock(MentorAgent::class)->shouldReceive('insight')->twice()->andReturn('Первый разбор', 'Обновлённый разбор');

        $this->actingAs($this->teacher());
        $url = '/api/questions/Q-A/insight?test=insight';
        $this->postJson($url)->assertOk()->assertJsonPath('insight', 'Первый разбор');
        $this->getJson('/api/questions/Q-A/stats?test=insight')->assertOk()->assertJsonPath('insightFresh', true);
        $this->postJson($url)->assertOk()->assertJsonPath('insight', 'Первый разбор');
        $answer->update(['score' => 0]);
        $this->getJson('/api/questions/Q-A/stats?test=insight')->assertOk()->assertJsonPath('insightFresh', false);
        $this->postJson($url)->assertOk()->assertJsonPath('insight', 'Обновлённый разбор');
    }

    public function test_fallback_summary_is_not_cached_after_a_mentor_failure(): void
    {
        $student = $this->student();
        $test = $this->makeTest('summary', [$this->singleQuestion('Q-A')], ['status' => 'closed']);
        $attempt = $test->attempts()->create(['user_id' => $student->id, 'status' => 'confirmed']);
        $this->mock(MentorAgent::class)
            ->shouldReceive('summarize')->once()->andThrow(new RuntimeException('Сбой модели'))
            ->shouldReceive('summarize')->once()->andReturn(['summary' => 'Ответ модели', 'good' => [], 'work' => []]);

        $url = '/api/attempts/'.$attempt->id.'/summary';
        $this->actingAs($student)->postJson($url)->assertOk()->assertJsonStructure(['summary' => ['summary']]);
        $this->assertNull($attempt->fresh()->summary);
        $this->postJson($url)->assertOk()->assertJsonPath('summary.summary', 'Ответ модели');
        $this->postJson($url)->assertOk()->assertJsonPath('summary.summary', 'Ответ модели');
    }

    public function test_configured_sso_link_is_available_on_registration(): void
    {
        config(['ui.sso_url' => 'https://auth.example.test/sso']);
        $this->get('/register')->assertOk()
            ->assertSee('href="https://auth.example.test/sso"', false);
    }
}
