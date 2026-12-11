<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Test;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

class AdaptiveBuilderTest extends TestCase
{
    use MakesCourseData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
        $this->actingAs($this->teacher());
    }

    public function test_teacher_can_explicitly_reduce_all_three_levels_before_publishing(): void
    {
        $code = $this->postJson('/api/tests', ['title' => 'Три уровня', 'format' => 'bank', 'adaptive' => true])
            ->assertOk()->json('test.id');
        $test = Test::where('code', $code)->firstOrFail();
        $this->assertSame(15, $test->settings['adaptive_count']);
        $this->assertSame(85, $test->settings['adaptive_threshold']);
        foreach (['easy' => 15, 'medium' => 15, 'hard' => 12] as $difficulty => $count) {
            for ($i = 1; $i <= $count; $i++) {
                $question = $this->singleQuestion($difficulty.$i, 0, ['difficulty' => $difficulty, 'status' => 'pending']);
                $test->questions()->attach($question->id, ['position' => $question->id]);
            }
        }
        $test->groups()->attach($this->student()->group_id);
        foreach ([['check' => true], []] as $body) {
            $this->postJson("/api/tests/$code/publish", $body)->assertOk()->assertJsonPath('published', false)
                ->assertJsonFragment(['availablePerLevel' => 12, 'code' => 'adaptive_bank'])
                ->assertJsonFragment(['text' => 'Сложный — добавить 3 (есть 12 из 15)']);
        }
        $this->assertSame(15, $test->fresh()->adaptiveCount());
        $this->patchJson("/api/tests/$code", ['adaptive_count' => 12])->assertOk()->assertJsonPath('settings.adaptiveCount', 12);
        $this->postJson("/api/tests/$code/publish")->assertOk()->assertJsonPath('published', true);
        $this->assertSame(42, $test->questions()->where('status', 'approved')->count());
        $this->patchJson("/api/tests/$code", ['adaptive_count' => 13])->assertUnprocessable();
        $this->assertSame(12, $test->fresh()->adaptiveCount());
    }

    public function test_creation_with_materials_preserves_adaptive_settings_and_legacy_creation_stays_classic(): void
    {
        Queue::fake();
        $material = Material::create(['course_id' => Course::firstOrFail()->id, 'title' => 'Лекция',
            'kind' => 'TXT', 'status' => 'ready', 'has_text' => true]);
        $this->postJson('/api/tests/ai', ['title' => 'По материалам', 'adaptive' => true, 'adaptive_threshold' => 80,
            'material_ids' => [$material->id], 'types' => ['single'], 'count' => 45, 'difficulty' => ['easy', 'medium', 'hard']])->assertOk();
        $test = Test::where('title', 'По материалам')->firstOrFail();
        $this->assertTrue($test->isAdaptive());
        $this->assertSame(80, $test->adaptiveThreshold());
        $this->assertSame(15, $test->adaptiveCount());
        $this->postJson('/api/tests', ['title' => 'Обычный', 'format' => 'classic'])->assertOk()->assertJsonPath('test.adaptive', false);
    }

    public function test_old_draft_can_enable_levels_but_rejected_questions_cannot_fill_empty_level(): void
    {
        $test = $this->makeTest('old', [], ['user_id' => $this->teacher()->id, 'status' => 'draft', 'graded' => true]);
        $this->assertFalse($test->isAdaptive());
        foreach (['easy', 'medium', 'hard'] as $difficulty) {
            $question = $this->singleQuestion('q'.$difficulty, 0, ['difficulty' => $difficulty, 'status' => $difficulty === 'hard' ? 'rejected' : 'approved']);
            $test->questions()->attach($question->id, ['position' => $question->id]);
        }
        $this->patchJson('/api/tests/old', ['adaptive' => true, 'adaptive_count' => 1, 'proctoring' => true])
            ->assertOk()->assertJsonPath('settings.adaptive', true)->assertJsonPath('settings.adaptiveThreshold', 85);
        $this->postJson('/api/tests/old/publish')->assertOk()->assertJsonFragment(['availablePerLevel' => 0])->assertJsonPath('published', false);
        $this->postJson('/api/tests/old/status', ['status' => 'running'])->assertUnprocessable();
        foreach ([['adaptive_threshold' => 100], ['adaptive_threshold' => 0], ['adaptive_count' => 0], ['training' => true]] as $body) {
            $this->patchJson('/api/tests/old', $body)->assertUnprocessable();
        }
        $test->questions()->where('difficulty', 'hard')->firstOrFail()->update(['status' => 'approved']);
        $this->postJson('/api/tests/old/publish')->assertOk()->assertJsonPath('published', true);
        $this->patchJson('/api/questions/qhard', ['difficulty' => 'medium'])->assertUnprocessable();
        $this->patchJson('/api/questions/qhard', ['status' => 'rejected'])->assertUnprocessable();
        $this->deleteJson('/api/tests/old/bank', ['ids' => ['qhard']])->assertUnprocessable();
        $this->assertSame(1, $test->questions()->where('difficulty', 'hard')->where('status', 'approved')->count());
    }
}
