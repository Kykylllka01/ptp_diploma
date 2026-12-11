<?php

namespace App\Http\Controllers;

use App\Models\Attempt;
use App\Models\GenerationRun;
use App\Models\Material;
use App\Models\Test;
use App\Services\AttemptService;
use App\Services\FrontendData;
use App\Services\UiData;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Экраны преподавателя нового интерфейса: «Главная» (мои тесты), создание теста,
 * страница теста (вопросы, аналитика, параметры), «Журнал» (баллы, Модеус, группы).
 * Данные уходят в шаблон как window.APP_DATA.
 */
class TeacherController extends Controller
{
    public function __construct(private UiData $ui, private AttemptService $attempts)
    {
    }

    public function home()
    {
        $this->attempts->finalizeOverdue();

        return $this->page('home', 'Мои тесты', 'home', $this->ui->teacherHome());
    }

    /** Старые адреса 1.x ведут на новую главную. */
    public function legacy()
    {
        return redirect()->route('teacher.home');
    }

    public function create()
    {
        return $this->page('create', 'Новый тест', 'home', $this->ui->teacherBase());
    }

    public function createAi()
    {
        return $this->page('create-ai', 'Новый тест', 'home', $this->ui->teacherBase() + [
            'defaultCount' => 10,
            'materialUrlEnabled' => config('ui.material_url_hosts') !== [],
            'accept' => '.pdf,.docx,.doc,.rtf,.pptx,.ppt,.odt,.odp,.txt,.md',
        ]);
    }

    /** Ручная сборка: вопросы теста одной лентой с редактором. */
    public function edit(Test $test)
    {
        $this->own($test);

        return $this->page('edit', $test->title, 'home', $this->ui->teacherBase() + [
            'test' => $this->ui->testHead($test),
            'questions' => $this->ui->testQuestions($test),
        ]);
    }

    public function test(Request $request, Test $test)
    {
        $this->own($test);
        $run = $request->filled('run')
            ? GenerationRun::where('user_id', CurrentUser::teacher()->id)->find((int) $request->query('run'))
            : GenerationRun::where('user_id', CurrentUser::teacher()->id)->whereIn('status', ['queued', 'running', 'cancelling'])
                ->latest('id')->get()->first(fn ($r) => (int) ($r->params['test_id'] ?? 0) === $test->id);

        return $this->page('test-questions', $test->title, 'home', $this->ui->teacherBase() + [
            'test' => $this->ui->testHead($test),
            'questions' => $this->ui->testQuestions($test),
            'run' => $this->ui->run($run),
            'settings' => $this->ui->testSettings($test),
        ]);
    }

    public function analytics(Test $test)
    {
        $this->own($test);
        $this->attempts->finalizeOverdue($test);

        return $this->page('test-analytics', $test->title.' · аналитика', 'home', $this->ui->teacherBase() + [
            'test' => $this->ui->testHead($test),
            'analytics' => $this->ui->testAnalytics($test),
        ]);
    }

    public function settings(Test $test)
    {
        $this->own($test);

        return $this->page('test-settings', $test->title.' · параметры', 'home', $this->ui->teacherBase() + [
            'test' => $this->ui->testHead($test),
            'settings' => $this->ui->testSettings($test),
        ]);
    }

    /** «Глазами студента»: тест как его видит студент, без попытки и без записи в журнал. */
    public function preview(Request $request, AttemptService $attempts, FrontendData $data)
    {
        $test = Test::where('code', $request->query('test'))->firstOrFail();
        $this->ownCourse($test);
        $questions = match (true) {
            $test->isAdaptive() => $test->questions->where('difficulty', 'easy')
                ->whereIn('status', $test->status === 'draft' ? ['pending', 'approved'] : ['approved'])
                ->take($test->adaptiveCount())->values(),
            $test->isIndividual() => $test->questions->whereIn('id', $attempts->variant($test) ?? $test->questions->pluck('id'))->values(),
            default => null,
        };
        $title = $test->title.($test->isAdaptive() ? ' · Лёгкий уровень' : '');

        return view('student.test', [
            'title' => 'Глазами студента: '.$title,
            'script' => 'player',
            'testTitle' => $title,
            'appData' => ['me' => $this->ui->me(CurrentUser::teacher()), 'course' => CurrentUser::course()->title, 'mode' => 'preview',
                'exitUrl' => route('teacher.test', $test)] + $data->attempt($test, null, $questions),
        ]);
    }

    public function journal()
    {
        $this->attempts->finalizeOverdue();

        return $this->page('journal', 'Журнал', 'journal', $this->ui->journal());
    }

    public function groups()
    {
        return $this->page('groups', 'Журнал · группы', 'journal', $this->ui->groupsPage());
    }

    /** Ответы студента в попытке: с ключами, баллами по критериям и ручной проверкой. */
    public function attempt(Attempt $attempt)
    {
        $attempt->load('test', 'user.group');
        abort_unless($attempt->test->course_id === CurrentUser::course()->id && $attempt->isSubmitted(), 404);
        abort_unless($attempt->test->user_id === CurrentUser::teacher()->id, 403);

        return $this->page('attempt', 'Ответы: '.$attempt->user->name, 'journal', $this->ui->teacherBase()
            + $this->ui->studentReview($attempt, true) + ['backUrl' => route('teacher.test.analytics', $attempt->test)]);
    }

    /**
     * Исходный файл материала: PDF, текст и видео открываются во вкладке, DOCX и PPTX скачиваются,
     * материал-ссылка ведёт на свою страницу. Тип отдаём по расширению, а не по содержимому.
     */
    public function materialFile(Material $material)
    {
        abort_unless($material->course_id === CurrentUser::course()->id, 404);
        if ($material->url) {
            abort_unless(preg_match('#^https?://#i', $material->url), 404);

            return redirect()->away($material->url);
        }
        abort_unless($material->file_path && Storage::exists($material->file_path), 404);

        $ext = in_array($material->kind, Material::KINDS, true) ? strtolower($material->kind) : strtolower(pathinfo($material->file_path, PATHINFO_EXTENSION));
        $base = trim((string) preg_replace('~[\p{Cc}\\\\/:*?"<>|]+~u', ' ', (string) $material->title));
        $name = Str::limit($base !== '' ? $base : 'material', 150, '').'.'.$ext;
        $inline = ['pdf' => 'application/pdf', 'txt' => 'text/plain; charset=utf-8', 'mp4' => 'video/mp4'];
        $headers = ['X-Content-Type-Options' => 'nosniff'];

        if (isset($inline[$ext])) {
            return Storage::response($material->file_path, $name, $headers + ['Content-Type' => $inline[$ext]]
                + ($ext === 'txt' ? ['Content-Security-Policy' => 'sandbox'] : []), 'inline');
        }

        return Storage::download($material->file_path, $name, $headers);
    }

    /** Тест своего курса; менять его может только автор. */
    private function own(Test $test): void
    {
        $this->ownCourse($test);
        abort_unless($test->isOwnedBy(CurrentUser::teacher()), 403, 'Это тест другого преподавателя: '.($test->author?->name ?? ''));
    }

    private function page(string $view, string $title, string $active, array $data)
    {
        return view('teacher.'.$view, [
            'title' => $title,
            'active' => $active,
            'appData' => $data,
            'script' => $view,
        ]);
    }
}
