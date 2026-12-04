<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Material;
use App\Models\Question;
use App\Models\Test;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/** Несколько преподавателей на одном курсе: у записей есть автор, по умолчанию каждый видит своё, удаляет только автор. */
class MultiTeacherTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
        Storage::fake();
    }

    private function colleague(): User
    {
        $this->artisan('teacher:create', ['email' => 'Petrova@UTMN.local', 'name' => 'Петрова Анна Сергеевна', '--password' => 'colleague123'])->assertExitCode(0);

        return User::where('email', 'petrova@utmn.local')->firstOrFail();
    }

    public function test_admin_creates_teacher_account_from_console(): void
    {
        $t = $this->colleague();
        $this->assertSame(User::ROLE_TEACHER, $t->role);
        $this->assertSame('Петрова А. С.', $t->name);
        $this->assertSame('Анна Сергеевна', $t->full_name);
        $this->assertSame('ПА', $t->initials);
        $this->assertTrue(Hash::check('colleague123', $t->password));

        // Та же почта второй раз и короткий пароль — отказ
        $this->artisan('teacher:create', ['email' => 'petrova@utmn.local', 'name' => 'Кто-то'])->assertExitCode(1);
        $this->artisan('teacher:create', ['email' => 'new@utmn.local', 'name' => 'Новый', '--password' => 'short'])->assertExitCode(1);
        // Без --password выдаётся случайный и печатается один раз
        $this->artisan('teacher:create', ['email' => 'ivanov@utmn.local', 'name' => 'Иванов Пётр'])
            ->expectsOutputToContain('Временный пароль:')->assertExitCode(0);
        $this->post('/login', ['email' => 'petrova@utmn.local', 'password' => 'colleague123'])->assertRedirect(route('home'));
    }





}
