<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Review;
use App\Models\Test;
use Database\Seeders\AccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/** Сквозные сценарии: вход и роли, экраны, генерация агентами-заготовками, оценка попытки, сборка теста. */
class FlowTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    private const SQL_REFERENCE = 'SELECT g.name, COUNT(s.id) AS students FROM groups g LEFT JOIN students s ON s.group_id = g.id GROUP BY g.name ORDER BY students DESC';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }



    public function test_roles_cannot_open_each_others_screens(): void
    {
        $this->singleQuestion('Q-1');

        $this->actingAs($this->student())->get('/teacher/bank')->assertRedirect(route('home'));
        $this->actingAs($this->student())->patchJson('/api/questions/Q-1', ['status' => 'approved'])->assertForbidden();
        $this->actingAs($this->teacher())->get('/student/test')->assertRedirect(route('home'));
    }





    public function test_sql_sandbox_allows_only_select(): void
    {
        $this->actingAs($this->student());
        $this->postJson('/api/sql/run', ['sql' => 'DELETE FROM students'])->assertOk()->assertJson(['ok' => false]);
        $this->postJson('/api/sql/run', ['sql' => 'SELECT 1; DELETE FROM students'])->assertOk()->assertJson(['ok' => false]);
        $this->postJson('/api/sql/run', ['sql' => 'SELECT COUNT(*) FROM students'])->assertOk()->assertJson(['ok' => true, 'rows' => [[125]]]);
        $this->postJson('/api/sql/run', ['sql' => 'SELECT nope FROM students'])->assertOk()->assertJson(['ok' => false]);
    }

}
