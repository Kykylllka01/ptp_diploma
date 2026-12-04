<?php

namespace Tests\Feature;

use App\Http\Middleware\OneSessionPerAccount;
use App\Models\Attempt;
use App\Models\Material;
use App\Models\Question;
use App\Models\Test;
use Database\Seeders\AccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/** Пожелания преподавателя: разбор без ответов, правка теста, удаление материала с вопросами, один вход. */
class TeacherListTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }

    private function submitAs(string $code, array $answers): Attempt
    {
        $this->actingAs($this->student())->get('/student/test?test='.$code)->assertOk();
        $attempt = Attempt::latest('id')->firstOrFail();
        $this->postJson("/api/attempts/{$attempt->id}/submit", ['answers' => $answers])->assertOk();

        return $attempt;
    }


    public function test_old_tests_keep_their_review_switch(): void
    {
        $full = $this->makeTest('m1', [$this->singleQuestion('Q-1')], ['settings' => ['show_review' => true]]);
        $none = $this->makeTest('m2', [$this->singleQuestion('Q-2')], ['settings' => ['show_review' => false]]);

        $this->assertSame('full', $full->reviewMode());
        $this->assertSame('none', $none->reviewMode());
    }




    public function test_new_login_ends_the_session_on_the_other_device(): void
    {
        $this->singleQuestion('Q-1');
        $this->post('/login', ['email' => AccountsSeeder::STUDENT['email'], 'password' => AccountsSeeder::STUDENT['password']])->assertRedirect(route('home'));
        $this->get('/student/tests')->assertOk();

        // Тот же логин вошёл на другом устройстве
        OneSessionPerAccount::started($this->student()->fresh());

        $this->postJson('/api/questions/Q-1/check', ['answer' => [0]])->assertUnauthorized()->assertJsonPath('message', OneSessionPerAccount::MESSAGE);
        $this->get('/student/tests')->assertRedirect(route('login'));

        // Войти снова можно — и вернуться туда, куда шёл; уже новое устройство выйдет при следующем входе
        $this->post('/login', ['email' => AccountsSeeder::STUDENT['email'], 'password' => AccountsSeeder::STUDENT['password']])->assertRedirect(url('/student/tests'));
        $this->get('/student/tests')->assertOk();
    }
}
