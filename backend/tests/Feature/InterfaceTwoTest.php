<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Group;
use App\Models\Question;
use App\Models\Review;
use App\Models\Test;
use App\Models\User;
use Database\Seeders\AccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCourseData;
use Tests\TestCase;

/**
 * Интерфейс 2.0: все экраны открываются, регистрация по домену и коду группы, тест с банком вопросов,
 * проверка перед публикацией, параметры, группы, журнал с переносом в Модеус, уведомления,
 * автооценка без утверждения и ручная проверка, когда автооценка выключена.
 */
class InterfaceTwoTest extends TestCase
{
    use MakesCourseData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedAccountsAndCourse();
    }

    private function ownTest(string $code, array $questions, array $attrs = []): Test
    {
        $test = $this->makeTest($code, $questions, $attrs);
        $test->update(['user_id' => $this->teacher()->id]);

        return $test;
    }

    private function submit(Test $test, array $answers): Attempt
    {
        $this->get('/student/test?test='.$test->code)->assertOk();
        $attempt = Attempt::where('test_id', $test->id)->where('user_id', $this->student()->id)->latest('id')->firstOrFail();
        $this->postJson('/api/attempts/'.$attempt->id.'/submit', ['answers' => $answers])->assertOk();

        return $attempt->fresh();
    }

    // ───────────── вход и экраны ─────────────

    public function test_guest_is_sent_to_login_and_roles_land_on_their_home(): void
    {
        $this->get('/teacher')->assertRedirect('/login');
        $this->getJson('/api/notifications')->assertUnauthorized();

        $this->post('/login', AccountsSeeder::TEACHER)->assertRedirect(route('teacher.home'));
        $this->get('/')->assertRedirect(route('teacher.home'));
        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', AccountsSeeder::STUDENT)->assertRedirect();
        $this->get('/')->assertRedirect(route('student.tests'));
    }

    public function test_mistake_practice_only_appears_when_an_incorrect_question_can_be_checked(): void
    {
        $question = $this->singleQuestion('Q-practice');
        $test = $this->ownTest('practice', [$question], ['attempts_allowed' => 1]);
        $test->update(['settings' => ['review' => 'answers']]);
        $this->actingAs($this->student());
        $attempt = $this->submit($test, ['Q-practice' => [1]]);
        $practice = '/student/test?mode=training&attempt='.$attempt->id;

        $this->assertNull($this->get('/student/results')->assertOk()->viewData('appData')['practiceUrl']);
        $this->get($practice)->assertForbidden();

        $test->update(['settings' => ['review' => 'full']]);
        $data = $this->get('/student/results')->assertOk()->viewData('appData');
        $this->assertStringContainsString('mode=training', $data['practiceUrl']);
        $this->assertSame(1, $data['practiceCount']);
        $this->get($practice)->assertOk();
        $this->postJson('/api/questions/'.$question->code.'/check', ['attempt' => $attempt->id, 'answer' => [0]])
            ->assertOk()->assertJson(['correct' => true]);
    }

    public function test_auth_screens_open(): void
    {
        foreach (['/login', '/register', '/register?code=abc123', '/forgot', '/invite/nope'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/login')->assertSee('Войти с учётной записью ТюмГУ');
    }

    public function test_every_teacher_and_student_screen_opens(): void
    {
        $q = $this->singleQuestion('Q-1');
        $test = $this->ownTest('m1', [$q]);
        $this->ownTest('tr1', [$this->singleQuestion('Q-2')], ['status' => 'training', 'graded' => false]);

        $this->actingAs($this->student());
        $attempt = $this->submit($test, ['Q-1' => [0]]);
        foreach (['/student/tests', '/student/tests/m1', '/student/test?test=tr1', '/student/test?mode=training', '/student/results',
            '/student/result?attempt='.$attempt->id, '/profile'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($this->teacher());
        foreach (['/teacher', '/teacher/tests/new', '/teacher/tests/new/ai', '/teacher/tests/m1', '/teacher/tests/m1/analytics',
            '/teacher/tests/m1/settings', '/teacher/tests/m1/edit', '/teacher/journal', '/teacher/journal/groups',
            '/teacher/attempts/'.$attempt->id, '/teacher/preview?test=m1', '/profile'] as $url) {
            $this->get($url)->assertOk();
        }
        // Старые адреса 1.x ведут на новые экраны, а не в 404
        foreach (['/teacher/dashboard', '/teacher/bank', '/teacher/tests', '/teacher/gradebook', '/teacher/analytics'] as $url) {
            $this->get($url)->assertRedirect();
        }
    }

    public function test_roles_cannot_open_each_others_screens(): void
    {
        $this->ownTest('m1', [$this->singleQuestion('Q-1')]);
        $this->actingAs($this->student())->get('/teacher')->assertRedirect(route('home'));
        $this->actingAs($this->student())->patchJson('/api/tests/m1', ['title' => 'Взлом'])->assertForbidden();
        $this->actingAs($this->teacher())->get('/student/tests')->assertRedirect(route('home'));
    }

    public function test_another_teacher_cannot_touch_my_test(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1')]);
        $this->actingAs($this->student());
        $attempt = $this->submit($test, ['Q-1' => [0]]);
        $other = User::create(['name' => 'Другой Преподаватель', 'email' => 'other@utmn.ru', 'password' => 'secret123', 'role' => User::ROLE_TEACHER]);
        $this->actingAs($other);
        $this->get('/teacher/attempts/'.$attempt->id)->assertForbidden();
        $this->getJson('/api/questions/Q-1/stats?test=m1')->assertForbidden();
        $this->patchJson('/api/tests/m1', ['title' => 'Чужое'])->assertStatus(403);
        $this->deleteJson('/api/tests/m1')->assertStatus(403);
        $this->assertSame('Тест m1', Test::where('code', 'm1')->value('title'));
    }

    // ───────────── регистрация ─────────────

    public function test_registration_requires_group_code_and_creates_only_students(): void
    {
        $this->post('/register', ['name' => 'Иванова Анна', 'email' => 'anna@study.utmn.ru', 'password' => 'password1'])->assertSessionHasErrors('code');
        $this->post('/register', ['name' => 'Петров Пётр', 'email' => 'petrov@utmn.ru', 'password' => 'password1'])->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['email' => 'petrov@utmn.ru']);
        $this->assertGuest();

        $group = $this->group('Группа 1');
        $group->update(['invite_code' => 'abc12345', 'invite_open' => true]);
        $this->post('/register', ['name' => 'Сидоров Олег', 'email' => 'oleg@mail.ru', 'password' => 'password1', 'code' => 'https://site/join/ABC12345'])->assertOk();
        $oleg = User::where('email', 'oleg@mail.ru')->firstOrFail();
        $this->assertSame(User::ROLE_STUDENT, $oleg->role);
        $this->assertSame($group->id, $oleg->group_id);
        $this->post('/logout');

        $this->post('/register', ['name' => 'Без Кода', 'email' => 'x@mail.ru', 'password' => 'password1', 'code' => 'zzzzzzzz'])->assertSessionHasErrors('code');
    }

    // ───────────── тест: создание, банк, публикация ─────────────

    public function test_empty_question_blocks_publishing_and_reopening(): void
    {
        $this->actingAs($this->teacher());
        $draft = $this->postJson('/api/tests', ['title' => 'Пустой вопрос', 'format' => 'classic'])->assertOk();
        $code = $draft->json('test.id');
        $this->patchJson("/api/tests/$code", ['groups' => [$this->student()->group_id]])->assertOk();
        $this->postJson("/api/tests/$code/bank", ['type' => 'single'])->assertOk();

        foreach ([['check' => true], []] as $request) {
            $this->postJson("/api/tests/$code/publish", $request)->assertOk()
                ->assertJsonFragment(['level' => 'red', 'title' => 'Заполните текст вопросов', 'code' => 'questions'])
                ->assertJsonPath('published', false);
        }
        $this->postJson("/api/tests/$code/status", ['status' => 'running'])->assertUnprocessable();
        $this->assertSame('draft', Test::where('code', $code)->value('status'));
    }

    public function test_teacher_creates_bank_test_fills_it_and_publishes(): void
    {
        $this->actingAs($this->teacher());
        $r = $this->postJson('/api/tests', ['title' => 'Нормализация', 'format' => 'bank'])->assertOk()->json();
        $code = $r['test']['id'] ?? Test::latest('id')->value('code');
        $test = Test::where('code', $code)->firstOrFail();
        $this->assertSame('draft', $test->status);
        $this->assertTrue((bool) $test->settings['individual']);

        foreach (['single', 'multiple', 'open'] as $type) {
            $this->postJson("/api/tests/$code/bank", ['type' => $type])->assertOk();
        }
        $codes = $test->questions()->orderBy('position')->pluck('code')->all();
        $this->assertCount(3, $codes);

        // Пустые вопросы — красные проблемы, тест не публикуется
        $check = $this->postJson("/api/tests/$code/publish", ['check' => true])->assertOk()->json();
        $this->assertFalse($check['published']);
        $this->assertNotEmpty($check['problems']);

        foreach ($test->questions as $q) {
            $patch = ['text' => 'Что такое '.$q->code.'?'];
            if ($q->type !== 'open') {
                $patch['options'] = [['text' => 'Да', 'correct' => true], ['text' => 'Нет', 'correct' => false]];
            }
            $this->patchJson('/api/questions/'.$q->code, $patch)->assertOk();
        }
        $this->patchJson("/api/tests/$code", ['groups' => [$this->student()->group_id], 'bank_size' => 2,
            'deadline_at' => now()->addWeek()->toIso8601String()])->assertOk();

        $check = $this->postJson("/api/tests/$code/publish", ['check' => true])->assertOk()->json();
        $this->assertEmpty(array_filter($check['problems'], fn ($p) => ($p['level'] ?? '') === 'red'), json_encode($check['problems'], JSON_UNESCAPED_UNICODE));
        $this->postJson("/api/tests/$code/publish")->assertOk()->assertJson(['published' => true]);
        $this->assertSame('running', $test->fresh()->status);

        // Студент группы видит тест и получает 2 вопроса из банка
        $this->actingAs($this->student());
        $this->get('/student/tests')->assertOk()->assertSee('Нормализация');
        $this->get('/student/test?test='.$code)->assertOk();
        $attempt = Attempt::where('test_id', $test->id)->firstOrFail();
        $this->assertCount(2, $attempt->questionList());
    }

    public function test_bank_copy_remove_and_import_from_other_test(): void
    {
        $this->actingAs($this->teacher());
        $a = $this->ownTest('a1', [$this->singleQuestion('Q-1'), $this->singleQuestion('Q-2')], ['status' => 'draft']);
        $b = $this->ownTest('b1', [], ['status' => 'draft']);

        $this->postJson('/api/tests/a1/bank', ['type' => 'single', 'copy' => 'Q-1', 'after' => 'Q-1'])->assertOk();
        $this->assertSame(3, $a->questions()->count());
        $this->postJson('/api/tests/a1/bank', ['type' => 'bogus'])->assertStatus(422);

        $lib = $this->getJson('/api/tests/b1/bank/library')->assertOk()->json('tests');
        $this->assertSame('a1', $lib[0]['id']);
        $this->postJson('/api/tests/b1/bank/import', ['ids' => ['Q-1', 'Q-2']])->assertOk()->assertJson(['added' => 2]);
        $this->postJson('/api/tests/b1/bank/import', ['ids' => ['Q-1']])->assertOk()->assertJson(['added' => 0]);
        // Копии, а не те же вопросы: правка в одном тесте не меняет другой
        $this->assertSame(0, $b->questions()->whereIn('code', ['Q-1', 'Q-2'])->count());

        $this->deleteJson('/api/tests/a1/bank', ['ids' => ['Q-2']])->assertOk()->assertJson(['removed' => 1]);
        $this->assertNull(Question::where('code', 'Q-2')->first());
    }

    public function test_bank_is_frozen_after_first_attempt(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1')]);
        $this->actingAs($this->student());
        $this->submit($test, ['Q-1' => [0]]);

        $this->actingAs($this->teacher());
        $this->postJson('/api/tests/m1/bank', ['type' => 'single'])->assertStatus(409);
        $this->patchJson('/api/tests/m1', ['shuffle' => false])->assertStatus(409);
        $this->postJson('/api/tests/m1/status', ['status' => 'draft'])->assertStatus(409);
        // Дедлайн и закрытие менять можно
        $this->patchJson('/api/tests/m1', ['deadline_at' => now()->addDays(3)->toIso8601String()])->assertOk();
        $this->postJson('/api/tests/m1/status', ['status' => 'closed'])->assertOk();
    }

    public function test_settings_save_each_field_and_check_dates(): void
    {
        $this->ownTest('m1', [$this->singleQuestion('Q-1')], ['status' => 'draft']);
        $this->actingAs($this->teacher());
        $s = $this->patchJson('/api/tests/m1', ['title' => '  Новое имя ', 'minutes' => 30, 'attempts' => 2, 'weight' => 15,
            'review' => false, 'auto_grade' => false, 'proctoring' => true])->assertOk()->json('settings');
        $t = Test::where('code', 'm1')->first();
        $this->assertSame('Новое имя', $t->title);
        $this->assertSame(2, (int) $t->attempts_allowed);
        $this->assertFalse($t->autoGrade());
        $this->assertTrue($t->isProctored());
        $this->assertSame('none', $t->reviewMode());
        $this->assertNotEmpty($s);

        $this->patchJson('/api/tests/m1', ['opens_at' => now()->addDays(2)->toIso8601String(), 'deadline_at' => now()->addDay()->toIso8601String()])
            ->assertStatus(422);
        $this->patchJson('/api/tests/m1', ['title' => ''])->assertStatus(422);
    }

    public function test_deleting_test_keeps_nothing_dangling(): void
    {
        $this->ownTest('m1', [$this->singleQuestion('Q-1')], ['status' => 'draft']);
        $this->actingAs($this->teacher())->deleteJson('/api/tests/m1')->assertNoContent();
        $this->assertNull(Test::where('code', 'm1')->first());
    }

    // ───────────── прохождение и разбор ─────────────

    public function test_student_never_sees_correct_answers(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1', 2), $this->singleQuestion('Q-2', 1)]);
        $this->actingAs($this->student());
        $html = $this->get('/student/test?test=m1')->assertOk()->getContent();
        $this->assertStringNotContainsString('"correct"', $html);

        $attempt = $this->submit($test, ['Q-1' => [2], 'Q-2' => [0]]);
        $this->assertSame('confirmed', $attempt->status);
        $data = $this->get('/student/result?attempt='.$attempt->id)->assertOk()->viewData('appData');
        $this->assertTrue($data['attempt']['open']);
        $this->assertSame(1, $data['attempt']['right']);
        foreach ($data['attempt']['items'] as $item) {
            $this->assertNull($item['key']);
        }
        $this->assertSame(['ok', 'no'], array_column($data['attempt']['items'], 'state'));
    }

    public function test_open_answer_is_graded_by_ai_without_teacher_approval(): void
    {
        $open = $this->question('Q-9', ['type' => 'open', 'text' => 'Что такое транзакция?', 'points' => 3,
            'reference' => 'Группа операций, которая выполняется целиком или не выполняется вовсе.',
            'criteria' => [['Определение', 2], ['Пример', 1]]]);
        $test = $this->ownTest('m1', [$open]);
        $this->actingAs($this->student());
        $attempt = $this->submit($test, ['Q-9' => 'Транзакция — группа операций, которая выполняется целиком или не выполняется вовсе. Пример: перевод денег.']);

        // Очередь в тестах синхронная: оценка ИИ сразу итоговая, преподаватель ничего не утверждает
        $this->assertSame('confirmed', $attempt->fresh()->status);
        $this->getJson('/api/attempts/'.$attempt->id.'/state')->assertOk()->assertJson(['final' => true]);
    }

    public function test_without_auto_grade_teacher_scores_open_answer(): void
    {
        $open = $this->question('Q-9', ['type' => 'open', 'text' => 'Что такое индекс?', 'points' => 3,
            'reference' => 'Структура для быстрого поиска.', 'criteria' => [['Определение', 2], ['Пример', 1]]]);
        $test = $this->ownTest('m1', [$open]);
        $test->update(['settings' => array_merge($test->settings ?? [], ['auto_grade' => false])]);
        config(['agents.driver' => 'llm']);
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\GradeOpenAnswer::class]);
        $this->actingAs($this->student());
        $attempt = $this->submit($test, ['Q-9' => 'Это структура для быстрого поиска строк.']);
        $this->assertSame('submitted', $attempt->fresh()->status);
        \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\GradeOpenAnswer::class);

        $review = Review::firstOrFail();
        $this->actingAs($this->teacher());
        $gid = $this->student()->group_id;
        $transfer = ['groups' => [$gid], 'tests' => ['m1']];
        $this->getJson('/api/journal/export?format=csv&groups[]='.$gid.'&tests[]=m1')->assertConflict();
        $this->postJson('/api/journal/transferred', $transfer)->assertConflict();
        $this->assertNull($test->fresh()->settings['transferred'] ?? null);
        $this->get('/teacher/attempts/'.$attempt->id)->assertOk();
        $this->patchJson('/api/reviews/'.$review->id, ['scores' => [5, 1]])->assertStatus(422);
        $this->patchJson('/api/reviews/'.$review->id, ['scores' => [2, 0]])->assertOk();
        $this->assertSame('confirmed', $attempt->fresh()->status);
        $this->assertEquals(2, Answer::where('attempt_id', $attempt->id)->value('score'));
        $this->get('/api/journal/export?format=csv&groups[]='.$gid.'&tests[]=m1')->assertOk();
        $this->postJson('/api/journal/transferred', $transfer)->assertOk()
            ->assertJsonPath('transferred.m1.'.$gid, now()->format('d.m.Y'));
    }

    // ───────────── группы ─────────────

    public function test_groups_add_student_by_email_and_delete_group_keeps_accounts(): void
    {
        $this->actingAs($this->teacher());
        $g = $this->postJson('/api/groups', ['name' => 'ИБ-21'])->assertOk()->json('group');
        $this->postJson('/api/groups', ['name' => 'ИБ-21'])->assertStatus(422);
        $id = $g['id'];

        $r = $this->postJson("/api/groups/$id/students", ['email' => 'New.Student@study.utmn.ru', 'name' => 'новый студент'])->assertOk()->json();
        $this->assertNotEmpty($r['inviteUrl']);
        $new = User::where('email', 'new.student@study.utmn.ru')->firstOrFail();
        $this->assertTrue($new->isPending());

        $this->postJson("/api/groups/$id/students", ['email' => AccountsSeeder::TEACHER['email']])->assertStatus(422);
        $this->postJson("/api/groups/$id/students", ['email' => AccountsSeeder::STUDENT['email']])->assertOk();
        $this->assertSame($id, $this->student()->group_id);

        $this->ownTest('m1', [$this->singleQuestion('Q-1')], ['status' => 'draft', 'group_name' => null]);
        $this->postJson("/api/groups/$id/tests", ['test' => 'm1', 'attach' => true])->assertOk();
        $this->assertTrue(Test::where('code', 'm1')->first()->groups()->whereKey($id)->exists());

        $this->patchJson("/api/groups/$id", ['name' => 'ИБ-22'])->assertOk();
        $this->deleteJson("/api/groups/$id")->assertNoContent();
        $this->assertNull(Group::find($id));
        $this->assertNull($this->student()->group_id);
        $this->assertNotNull(User::where('email', 'new.student@study.utmn.ru')->first());

        // Приглашённый задаёт пароль по ссылке и входит
        $this->post('/logout');
        $this->post('/invite/'.$new->invite_token, ['name' => 'Новый Студент', 'password' => 'password1'])->assertRedirect(route('student.tests'));
        $this->assertFalse($new->fresh()->isPending());
    }

    public function test_teacher_cannot_manage_foreign_group(): void
    {
        $other = User::create(['name' => 'Другой', 'email' => 'other@utmn.ru', 'password' => 'secret123', 'role' => User::ROLE_TEACHER]);
        $g = $this->actingAs($this->teacher())->postJson('/api/groups', ['name' => 'Моя'])->json('group');
        $this->actingAs($other)->deleteJson('/api/groups/'.$g['id'])->assertStatus(403);
        $this->assertNotNull(Group::find($g['id']));
    }

    // ───────────── журнал и Модеус ─────────────

    public function test_journal_exports_points_to_csv_and_xlsx_and_marks_transfer(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1'), $this->singleQuestion('Q-2')]);
        $this->actingAs($this->student());
        $this->submit($test, ['Q-1' => [0], 'Q-2' => [3]]);

        $this->actingAs($this->teacher());
        $data = $this->get('/teacher/journal')->assertOk()->viewData('appData');
        $this->assertNotEmpty($data);
        $gid = $this->student()->group_id;

        $csv = $this->get('/api/journal/export?format=csv&groups[]='.$gid.'&tests[]=m1')->assertOk();
        $body = $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $csv->streamedContent() : $csv->getContent();
        $this->assertStringContainsString($this->student()->name, $body);
        $this->assertStringNotContainsString('отлично', mb_strtolower($body));
        $test->update(['title' => ' +Учебная ведомость']);
        $csv = $this->get('/api/journal/export?format=csv&groups[]='.$gid.'&tests[]=m1')->assertOk();
        $this->assertStringContainsString('"\' +Учебная ведомость', $csv->getContent());

        $xlsx = $this->get('/api/journal/export?format=xlsx&groups[]='.$gid.'&tests[]=m1')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('content-type'));

        $this->get('/api/journal/export?format=pdf&groups[]='.$gid.'&tests[]=m1')->assertSessionHasErrors();
        $this->postJson('/api/journal/transferred', ['groups' => [$gid], 'tests' => ['m1']])->assertOk()->assertJson(['ok' => true]);
    }

    // ───────────── уведомления ─────────────

    public function test_notifications_list_and_read(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1')]);
        $this->actingAs($this->student());
        $this->submit($test, ['Q-1' => [0]]);

        $this->actingAs($this->teacher());
        $r = $this->getJson('/api/notifications')->assertOk()->json();
        $this->assertArrayHasKey('items', $r);
        $this->assertArrayHasKey('unread', $r);
        $this->postJson('/api/notifications/read')->assertOk()->assertJson(['unread' => 0]);
        $this->assertSame(0, $this->getJson('/api/notifications')->json('unread'));
    }

    public function test_question_editor_saves_and_validates(): void
    {
        $this->ownTest('m1', [$this->singleQuestion('Q-1')], ['status' => 'draft']);
        $this->actingAs($this->teacher());
        $this->patchJson('/api/questions/Q-1', ['text' => 'Новый текст', 'points' => 2])->assertOk();
        $this->assertSame('Новый текст', Question::where('code', 'Q-1')->value('text'));
        $this->getJson('/api/questions/Q-1/stats?test=m1')->assertOk();
        $this->getJson('/api/tests/m1/bank')->assertOk()->assertJsonPath('questions.0.id', 'Q-1');
    }

    public function test_group_link_registers_guest_and_cannot_move_student_to_another_group(): void
    {
        $mine = $this->group('Группа 1');
        $other = $this->group('Чужая');
        $other->update(['invite_code' => 'other1234', 'invite_open' => true]);
        $this->get('/join/other1234')->assertRedirect(route('register', ['code' => 'other1234']));

        $this->actingAs($this->student())->post('/join/other1234/accept')->assertForbidden();
        $this->assertSame($mine->id, $this->student()->group_id);
    }

    public function test_each_student_gets_own_variant_from_bank(): void
    {
        $qs = collect(range(1, 12))->map(fn ($i) => $this->singleQuestion('Q-'.$i));
        $test = $this->ownTest('m1', $qs->all());
        $test->update(['settings' => ['individual' => true, 'bank_size' => 5, 'shuffle' => true, 'review' => 'answers', 'show_review' => true]]);
        $this->actingAs($this->student());
        $this->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $list = $attempt->questionList();
        $this->assertCount(5, $list);
        // Повторное открытие не меняет вариант
        $this->get('/student/test?test=m1')->assertOk();
        $this->assertSame($list->pluck('id')->all(), $attempt->fresh()->questionList()->pluck('id')->all());
        $this->assertEquals(5, $test->fresh()->maxPoints());
    }

    public function test_bank_shuffle_reduces_overlap_and_keeps_difficulty_quotas(): void
    {
        $questions = [];
        foreach (['easy' => 2, 'medium' => 6, 'hard' => 6] as $difficulty => $size) {
            foreach (range(1, $size) as $index) {
                $questions[] = $this->singleQuestion($difficulty.$index, 0, ['difficulty' => $difficulty]);
            }
        }
        $test = $this->ownTest('bank-shuffle', $questions, [
            'group_name' => null, 'settings' => ['individual' => true, 'bank_size' => 7, 'shuffle' => true],
        ]);
        $classic = $this->ownTest('classic-shuffle', $questions, [
            'group_name' => null, 'settings' => ['shuffle' => true],
        ]);
        $students = User::factory()->count(3)->create(['role' => User::ROLE_STUDENT]);
        $variants = [];
        foreach ($students as $student) {
            $view = $this->actingAs($student)->get('/student/test?test=bank-shuffle')->assertOk()->viewData('appData');
            $bankAttempt = $test->attempts()->where('user_id', $student->id)->firstOrFail();
            $this->assertTrue($view['attempt']['shuffle']);
            $this->assertSame(['easy' => 2, 'medium' => 3, 'hard' => 2], $bankAttempt->questionList()->pluck('difficulty')->countBy()->all());
            $variants[] = $bankAttempt->question_ids;

            $data = $this->get('/student/test?test=classic-shuffle')->assertOk()->viewData('appData');
            $this->assertCount(14, $data['attempt']['questions']);
            $this->assertTrue($data['attempt']['shuffle']);
            $this->assertNull($classic->attempts()->where('user_id', $student->id)->firstOrFail()->question_ids);
        }
        $this->assertCount(2, array_intersect($variants[0], $variants[1]));
        $this->assertNotSame($variants[0], $variants[2]);
        $this->assertNotSame($variants[1], $variants[2]);
    }

    public function test_proctoring_leaves_are_shown_to_teacher(): void
    {
        $test = $this->ownTest('m1', [$this->singleQuestion('Q-1')]);
        $test->update(['settings' => ['proctoring' => true]]);
        $this->actingAs($this->student());
        $this->get('/student/test?test=m1')->assertOk();
        $attempt = Attempt::firstOrFail();
        $this->postJson('/api/attempts/'.$attempt->id.'/proctor', ['kind' => 'hidden'])->assertOk()->assertJson(['count' => 1]);
        $this->postJson('/api/attempts/'.$attempt->id.'/proctor/back')->assertOk();
        $this->postJson('/api/attempts/'.$attempt->id.'/submit', ['answers' => ['Q-1' => [0]]])->assertOk();

        $data = $this->actingAs($this->teacher())->get('/teacher/attempts/'.$attempt->id)->assertOk()->viewData('appData');
        $this->assertNotEmpty($data['attempt']['proctor']);
        $this->assertNotNull($data['attempt']['who']);
    }
}
