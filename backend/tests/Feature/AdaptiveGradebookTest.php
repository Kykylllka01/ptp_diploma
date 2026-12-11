<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Test;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\GradebookService;
use App\Services\UiData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

class AdaptiveGradebookTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    public function test_results_and_exports_separate_level_percentage_course_points_and_missing_grades(): void
    {
        $this->withoutVite();
        $this->seedAccountsAndCourse();
        $student = $this->student();
        $teacher = $this->teacher();
        $test = $this->makeTest('adaptive', [], [
            'user_id' => $teacher->id, 'graded' => true, 'settings' => ['adaptive' => true],
        ]);
        $this->level($test, $student, 'easy', 100, 75);
        $middle = $this->level($test, $student, 'medium', 85, 76);
        $failed = User::create(['name' => 'Белов', 'email' => 'failed@example.test', 'role' => 'student', 'group_id' => $student->group_id, 'password' => 'test-only']);
        $absent = User::create(['name' => 'Петров', 'email' => 'absent@example.test', 'role' => 'student', 'group_id' => $student->group_id, 'password' => 'test-only']);
        $this->level($test, $failed, 'easy', 84.6, null);
        $this->actingAs($teacher);
        foreach ([[null, 76], [0, 0], [10, 7.6]] as [$weight, $points]) {
            $test->update(['settings' => ['adaptive' => true, 'weight' => $weight]]);
            $rows = collect(app(GradebookService::class)->forTest($test)['students'])->keyBy('id');
            $this->assertEquals($points, $rows[$student->id]['points']);
            $this->assertSame(76, $rows[$student->id]['adaptiveScore']);
            $this->assertNull($rows[$failed->id]['points']);
            $this->assertSame('failed', $rows[$failed->id]['status']);
            $this->assertSame('none', $rows[$absent->id]['status']);
        }
        $analytics = app(AnalyticsService::class);
        $this->assertSame(76, $analytics->forTest($test)['avg']);
        $course = $analytics->forCourse($test->course_id);
        $this->assertSame(76, $course['avg']);
        $this->assertSame(2, $course['works']);
        $ui = app(UiData::class);
        $this->assertEquals(76, $ui->testAnalytics($test)['avg']);
        $cells = collect($ui->journal()['groups'][0]['students'])->keyBy('id');
        $this->assertSame('7,6', $cells[$student->id]['cells']['adaptive']['points']);
        $this->assertSame('Не зачтено · 84,6%', $cells[$failed->id]['cells']['adaptive']['label']);
        $this->assertNull($cells[$absent->id]['cells']['adaptive']);

        $url = '/api/journal/export?format=csv&groups[]='.$student->group_id.'&tests[]=adaptive';
        $csv = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('"7,6";"76";"Зачтено"', $csv);
        $this->assertStringContainsString('"";"";"Не зачтено · 84,6%"', $csv);
        $this->assertStringContainsString('"";"";"Не проходил"', $csv);
        $file = tempnam(sys_get_temp_dir(), 'gradebook');
        try {
            $xlsx = $this->get(str_replace('format=csv', 'format=xlsx', $url))->assertOk()->getContent();
            file_put_contents($file, $xlsx);
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($file));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringContainsString('<v>7.6</v>', $sheet);
            $this->assertStringContainsString('<v>76</v>', $sheet);
            $this->assertStringContainsString('Не зачтено · 84,6%', $sheet);
            $this->assertStringContainsString('Не проходил', $sheet);
        } finally {
            unlink($file);
        }
        $this->actingAs($student);
        $this->assertSame(76, $ui->studentResults()['stats']['avg']);

        $middle->update(['status' => 'submitted', 'adaptive_score' => null]);
        $this->actingAs($teacher);
        $pending = collect($ui->journal()['groups'][0]['students'])->firstWhere('id', $student->id)['cells']['adaptive'];
        $this->assertSame(75, $pending['score']);
        $this->assertSame('7,5', $pending['points']);
        $this->assertFalse($pending['final']);
        $this->getJson($url)->assertConflict();
    }

    public function test_transfer_marks_follow_the_amount_and_student_time_adds_submitted_levels(): void
    {
        $this->withoutVite();
        $this->seedAccountsAndCourse();
        $this->actingAs($this->teacher());
        $student = $this->student();
        $group = $student->group_id;
        $test = $this->makeTest('levels', [], ['settings' => ['adaptive' => true, 'weight' => 10], 'graded' => true, 'user_id' => $this->teacher()->id]);
        $ui = app(UiData::class);
        $transfer = ['groups' => [$group], 'tests' => ['levels']];
        $this->level($test, $student, 'easy', 100, 75)->update([
            'started_at' => now()->subDays(2)->subMinutes(6), 'submitted_at' => now()->subDays(2),
        ]);
        $snapshot = $ui->journal()['tests'][0]['transferSnapshots'];
        $this->postJson('/api/journal/transferred', $transfer + ['snapshots' => ['levels' => $snapshot]])->assertOk();
        $this->assertArrayHasKey($group, $ui->journal()['tests'][0]['transferred']);
        $failed = User::create(['name' => 'Белов', 'email' => 'failed@example.test', 'role' => 'student', 'group_id' => $group, 'password' => 'test-only']);
        $this->level($test, $failed, 'easy', 50, null)->update(['started_at' => now()->subMinutes(12)]);
        $this->assertArrayHasKey($group, $ui->journal()['tests'][0]['transferred']);
        $this->level($test, $student, 'medium', 85, 76)->update(['started_at' => now()->subMinutes(8)]);
        $row = $ui->journal()['tests'][0];
        $this->assertArrayNotHasKey($group, $row['transferred']);
        $this->assertArrayNotHasKey($group, app(GradebookService::class)->forTest($test->fresh())['transferred']);
        $this->postJson('/api/journal/transferred', $transfer + ['snapshots' => ['levels' => $snapshot]])->assertConflict();
        $this->postJson('/api/journal/transferred', $transfer + ['snapshots' => ['levels' => $row['transferSnapshots']]])->assertOk();
        $this->assertArrayHasKey($group, app(GradebookService::class)->forTest($test->fresh())['transferred']);
        $this->assertSame(13, $ui->testAnalytics($test)['avgMinutes']);
        $analytics = app(AnalyticsService::class)->forTest($test);
        $this->assertSame(13, $analytics['medianMinutes']);
        $this->assertEquals(14, collect($analytics['students'])->firstWhere('name', $student->name)['minutes']);
        $test->refresh()->update(['settings' => array_merge($test->settings, ['weight' => 0])]);
        $this->assertArrayNotHasKey($group, $ui->journal()['tests'][0]['transferred']);
        $this->postJson('/api/journal/transferred', $transfer)->assertOk();
        $this->level($test, $student, 'hard', 100, 100);
        $this->assertArrayHasKey($group, $ui->journal()['tests'][0]['transferred']);
    }

    private function level(Test $test, User $student, string $level, float $percent, ?int $grade): Attempt
    {
        return Attempt::create([
            'test_id' => $test->id, 'user_id' => $student->id, 'group_id' => $student->group_id,
            'status' => 'confirmed', 'adaptive_level' => $level, 'adaptive_score' => $grade,
            'score' => $percent, 'max_score' => 100, 'percent' => round($percent), 'started_at' => now(), 'submitted_at' => now(),
        ]);
    }
}
