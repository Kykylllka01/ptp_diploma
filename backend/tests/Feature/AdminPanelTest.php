<?php

namespace Tests\Feature;

use App\Models\LlmCall;
use App\Models\TeacherInvite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/** Админ-панель: администратор выдаёт преподавателям ссылки, по ним они регистрируются сами. */
class AdminPanelTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }

    private function admin(): User
    {
        $this->artisan('admin:create', ['email' => 'admin@utmn.local', 'name' => 'Админов Сергей', '--password' => 'admin12345'])->assertExitCode(0);

        return User::where('email', 'admin@utmn.local')->firstOrFail();
    }

    private function form(array $over = []): array
    {
        return $over + ['last_name' => 'петрова', 'first_name' => 'анна', 'middle_name' => 'сергеевна', 'email' => 'Petrova@UTMN.local',
            'password' => 'secret123', 'password_confirmation' => 'secret123'];
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function invite(int $maxUses = 1, int $days = 7): TeacherInvite
    {
        $r = $this->actingAs($this->admin())->postJson('/api/admin/invites', ['note' => 'Петрова, кафедра ИБ', 'max_uses' => $maxUses, 'days' => $days])
            ->assertOk()->json();
        $this->guest();

        return TeacherInvite::findOrFail($r['id']);
    }

    public function test_admin_logs_in_to_own_panel_and_others_cannot_open_it(): void
    {
        $admin = $this->admin();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->post('/login', ['email' => 'admin@utmn.local', 'password' => 'admin12345'])->assertRedirect(route('home'));
        $this->get('/')->assertRedirect(route('admin.index'));
        $page = $this->get('/admin')->assertOk()->viewData('appData');
        $this->assertSame(1, $page['stats']['teachers']);
        $this->get('/profile')->assertOk()->assertSee('Администратор');

        // Преподаватель и студент в админ-панель не попадают, её API для них закрыт
        $this->actingAs($this->teacher())->get('/admin')->assertRedirect(route('home'));
        // А администратор — в кабинет преподавателя
        $this->actingAs($admin)->get('/teacher/dashboard')->assertRedirect(route('home'));
    }




    public function test_admin_resets_password_and_closes_access(): void
    {
        $admin = $this->admin();
        $teacher = $this->teacher();

        $r = $this->actingAs($admin)->postJson('/api/admin/teachers/'.$teacher->id.'/password')->assertOk()->json();
        $this->assertTrue(Hash::check($r['password'], $teacher->fresh()->password));
        // Только преподавателям
        $this->postJson('/api/admin/teachers/'.$this->student()->id.'/password')->assertNotFound();
        $this->patchJson('/api/admin/teachers/'.$admin->id, ['disabled' => true])->assertNotFound();

        $this->patchJson('/api/admin/teachers/'.$teacher->id, ['disabled' => true])->assertOk()->assertJsonPath('disabled', true);
        // Открытая сессия заканчивается, войти заново нельзя
        $this->actingAs($teacher->fresh())->get('/teacher/dashboard')->assertRedirect(route('login'));
        $this->guest();
        $this->post('/login', ['email' => $teacher->email, 'password' => $r['password']])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($admin)->patchJson('/api/admin/teachers/'.$teacher->id, ['disabled' => false])->assertOk()->assertJsonPath('disabled', false);
        $this->guest();
        $this->post('/login', ['email' => $teacher->email, 'password' => $r['password']])->assertRedirect(route('home'));
    }

    public function test_llm_spending_is_shown_in_admin_panel_in_rubles_not_in_teacher_profile(): void
    {
        config(['agents.usd_rub' => ['live' => false, 'rate' => 100]]);
        LlmCall::create(['agent' => 'writer', 'model' => 'deepseek-flash', 'prompt_version' => 'v1', 'tokens_in' => 1000, 'tokens_out' => 500, 'cost_usd' => 0.25, 'status' => 'ok']);
        LlmCall::create(['agent' => 'grader', 'model' => 'deepseek-flash', 'prompt_version' => 'v1', 'tokens_in' => 200, 'tokens_out' => 100, 'cost_usd' => 0.05, 'status' => 'ok']);

        $llm = $this->actingAs($this->admin())->get('/admin')->assertOk()->viewData('appData')['llm'];
        $this->assertSame(2, $llm['calls']);
        $this->assertSame(1800, $llm['tokens']);
        $this->assertEquals(30.0, $llm['rub']);              // ($0,25 + $0,05) × 100 ₽
        $this->assertSame('Составитель', $llm['agents'][0]['agent']);
        $this->assertEquals(25.0, $llm['agents'][0]['rub']);

        $this->actingAs($this->teacher())->get('/profile')->assertOk()->assertDontSee('Нейросеть');
    }
}
