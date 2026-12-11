<?php

namespace App\Http\Controllers\Api;

use App\Agents\Contracts\MentorAgent;
use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Group;
use App\Models\Question;
use App\Models\Test;
use App\Models\User;
use App\Services\JournalTransfer;
use App\Services\Notifications;
use App\Services\UiData;
use App\Support\CurrentUser;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** API нового интерфейса: уведомления, журнал и Модеус, студенты групп, аналитика вопроса, сводка ИИ. */
class UiController extends Controller
{
    public function __construct(private UiData $ui)
    {
    }

    // ───────────── уведомления ─────────────

    public function notifications(Notifications $n)
    {
        $items = $n->forTeacher(CurrentUser::teacher());

        return ['items' => array_map(fn ($i) => array_diff_key($i, ['at' => 1]), $items), 'unread' => count(array_filter($items, fn ($i) => $i['unread']))];
    }

    public function readNotifications()
    {
        CurrentUser::teacher()->forceFill(['notifications_read_at' => now()])->save();

        return ['unread' => 0];
    }

    // ───────────── журнал и Модеус ─────────────

    /** Баллы для Модеуса файлом: Excel (.xlsx) или CSV, лист на группу. */
    public function export(Request $request)
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(['xlsx', 'csv'])],
            'groups' => 'required|array|min:1',
            'groups.*' => 'integer',
            'tests' => 'required|array|min:1',
            'tests.*' => 'string|max:20',
        ]);
        [$tests, $groups] = $this->journalSelection($data);
        $sheets = [];
        foreach ($groups as $g) {
            $headers = ['ФИО'];
            foreach ($tests as $t) {
                $headers[] = $t['title'].' ('.$t['max'].' б.)';
                if ($t['adaptive']) {
                    $headers[] = $t['title'].' · результат из 100';
                    $headers[] = $t['title'].' · статус';
                }
            }
            $rows = [$headers];
            foreach ($g['students'] as $s) {
                $row = [$s['name']];
                foreach ($tests as $t) {
                    $cell = $s['cells'][$t['id']] ?? null;
                    $row[] = isset($cell['points']) ? (float) str_replace(',', '.', $cell['points']) : '';
                    if ($t['adaptive']) {
                        $row[] = $cell['score'] ?? '';
                        $row[] = $cell ? ($cell['label'] ?? 'Зачтено') : (in_array($g['id'], $t['groups'], true) ? 'Не проходил' : 'Не назначен');
                    }
                }
                $rows[] = $row;
            }
            $sheets[$g['name']] = $rows;
        }
        $name = 'modeus-'.now()->format('Y-m-d');
        if ($data['format'] === 'csv') {
            $out = "\xEF\xBB\xBF";
            foreach ($sheets as $group => $rows) {
                $out .= count($sheets) > 1 ? $this->csvLine([$group]) : '';
                foreach ($rows as $r) {
                    $out .= $this->csvLine($r);
                }
                $out .= "\r\n";
            }

            return response($out, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.csv"']);
        }

        return response(Xlsx::build($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"',
        ]);
    }

    /** Отметка «перенесено в Модеус» для выбранных групп и тестов. */
    public function transferred(Request $request)
    {
        $data = $request->validate(['groups' => 'required|array|min:1', 'groups.*' => 'integer', 'tests' => 'required|array|min:1', 'tests.*' => 'string|max:20',
            'snapshots' => 'sometimes|array', 'snapshots.*' => 'array', 'snapshots.*.*' => 'string|size:64']);
        $transferred = DB::transaction(function () use ($data) {
            $locked = Test::whereIn('code', $data['tests'])->where('user_id', CurrentUser::teacher()->id)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('code');
            [$tests, $groups] = $this->journalSelection($data);
            $transferred = [];
            $date = now()->format('d.m.Y');
            foreach ($tests as $row) {
                $test = $locked->get($row['id']);
                $settings = $test->settings ?? [];
                foreach ($groups as $group) {
                    if ($test->isAdaptive()) {
                        $snapshot = $row['transferSnapshots'][$group['id']];
                        abort_if(isset($data['snapshots']) && ($data['snapshots'][$test->code][$group['id']] ?? null) !== $snapshot,
                            409, 'Баллы изменились. Обновите журнал и повторите перенос.');
                        $settings['transfer_snapshots'][$group['id']] = $snapshot;
                    }
                    $settings['transferred'][(string) $group['id']] = $date;
                }
                $test->update(['settings' => $settings]);
                $transferred[$test->code] = JournalTransfer::currentMarks($test, $row['transferSnapshots']);
            }

            return $transferred;
        });

        return ['ok' => true, 'transferred' => $transferred];
    }

    private function journalSelection(array $data): array
    {
        $journal = $this->ui->journal();
        $tests = collect($journal['tests'])->whereIn('id', $data['tests'])->values();
        $groups = collect($journal['groups'])->whereIn('id', $data['groups'])->values();
        abort_if($tests->isEmpty() || $groups->isEmpty(), 422, 'Выберите группы и тесты из журнала');
        $testsById = $tests->keyBy('id');
        foreach ($groups as $group) {
            foreach ($group['students'] as $student) {
                foreach ($student['cells'] as $testId => $cell) {
                    abort_if($testsById->has($testId) && $cell && ! $cell['final'], 409, 'Дождитесь итоговых баллов по выбранным группам и тестам');
                }
            }
        }

        return [$tests, $groups];
    }

    // ───────────── группы ─────────────

    public function createGroup(Request $request)
    {
        $course = CurrentUser::course();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('student_groups', 'name')->where('course_id', $course->id)],
        ], ['name.unique' => 'Группа с таким названием уже есть', 'name.required' => 'Назовите группу']);
        $g = Group::create(['course_id' => $course->id, 'user_id' => CurrentUser::teacher()->id, 'name' => trim($data['name'])]);

        return ['group' => $this->ui->group($g)];
    }

    public function renameGroup(Request $request, Group $group)
    {
        $this->ownGroup($group);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('student_groups', 'name')->where('course_id', $group->course_id)->ignore($group->id)],
        ], ['name.unique' => 'Группа с таким названием уже есть']);
        $group->update(['name' => trim($data['name'])]);

        return ['group' => $this->ui->group($group)];
    }

    /** Удалить группу: аккаунты студентов и их баллы остаются, студенты просто становятся «без группы». */
    public function deleteGroup(Group $group)
    {
        $this->ownGroup($group);
        DB::transaction(function () use ($group) {
            User::where('group_id', $group->id)->update(['group_id' => null]);
            $group->tests()->detach();
            $group->delete();
        });

        return response()->noContent();
    }

    /** Тесты группы: добавить или убрать свой тест. */
    public function groupTests(Request $request, Group $group)
    {
        $this->ownGroup($group);
        $data = $request->validate(['test' => 'required|string|max:20', 'attach' => 'required|boolean']);
        $test = Test::where('code', $data['test'])->where('user_id', CurrentUser::teacher()->id)->firstOrFail();
        if ($data['attach']) {
            $test->groups()->syncWithoutDetaching([$group->id]);
            $test->update(['audience' => 'groups']);
        } else {
            $test->groups()->detach($group->id);
        }

        return ['group' => $this->ui->group($group->fresh())];
    }

    /**
     * Добавить студента по почте. Есть аккаунт студента — переводится в группу. Нет — создаётся
     * приглашение: студент виден бледным, пока не перейдёт по ссылке и не задаст пароль.
     */
    public function addStudent(Request $request, Group $group)
    {
        $this->ownGroup($group);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => 'required|email:rfc|max:150', 'name' => 'nullable|string|max:120'],
            ['email.required' => 'Укажите почту', 'email.email' => 'Почта указана с ошибкой']);
        $user = User::where('email', $data['email'])->first();
        if ($user && $user->role !== User::ROLE_STUDENT) {
            return response()->json(['message' => 'С этой почтой зарегистрирован преподаватель'], 422);
        }
        $sent = false;
        if ($user) {
            if ($user->group) {
                $this->ownGroup($user->group);
            }
            if ($user->attempts()->where('status', 'in_progress')->exists()) {
                return response()->json(['message' => 'Студент сейчас проходит тест — добавьте его после сдачи'], 409);
            }
            $user->update(['group_id' => $group->id]);
        } else {
            [$name, $full, $initials] = \App\Http\Controllers\RegisterController::names($data['name'] ?: Str::before($data['email'], '@'));
            $user = User::create([
                'name' => $name, 'full_name' => $full, 'initials' => $initials,
                'email' => $data['email'], 'password' => Str::random(40),
                'role' => User::ROLE_STUDENT, 'group_id' => $group->id,
                'invite_token' => Str::random(48),
            ]);
            $sent = $this->mailInvite($user, $group);
        }

        return ['group' => $this->ui->group($group->fresh()), 'sent' => $sent, 'inviteUrl' => $user->invite_token ? route('invite.show', $user->invite_token) : null];
    }

    /** Убрать студента из группы: аккаунт и баллы остаются. */
    public function removeStudent(Group $group, User $user)
    {
        $this->ownGroup($group);
        abort_unless($user->group_id === $group->id, 404);
        if ($user->isPending() && ! $user->attempts()->exists()) {
            $user->delete();
        } else {
            $user->update(['group_id' => null]);
        }

        return ['group' => $this->ui->group($group->fresh())];
    }

    // ───────────── вопрос ─────────────

    public function questionStats(Request $request, Question $question)
    {
        $test = $this->questionTest($request, $question);

        return $this->ui->questionStats($question, $test);
    }

    /** Заметка Аналитика по ответам на вопрос (агент «Наставник»). Пересчитывается, когда появились новые ответы. */
    public function questionInsight(Request $request, Question $question, MentorAgent $mentor)
    {
        $test = $this->questionTest($request, $question);
        $answers = $this->ui->questionAnswers($question, $test);
        $fingerprint = $this->ui->insightFingerprint($question, $answers);
        if (($question->insight['test_id'] ?? null) === $test?->id
            && ($question->insight['fingerprint'] ?? null) === $fingerprint
            && ! empty($question->insight['note'])) {
            return ['insight' => $question->insight['note']];
        }
        try {
            $note = $mentor->insight($question, $answers->map(fn ($a) => [
                'answer' => $this->ui->answerText($question, $a->value),
                'score' => (float) $a->score, 'max' => (float) $a->max_score,
            ])->values()->all());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Аналитик сейчас недоступен — попробуйте позже'], 503);
        }
        $question->forceFill(['insight' => [
            'note' => $note, 'test_id' => $test?->id, 'fingerprint' => $fingerprint,
        ]])->save();

        return ['insight' => $note];
    }

    // ───────────── студент ─────────────

    /** Сводка ИИ по попытке: что получилось и что повторить. Считается один раз и хранится в попытке. */
    public function attemptSummary(Attempt $attempt, MentorAgent $mentor)
    {
        abort_unless($attempt->user_id === CurrentUser::user()->id, 404);
        $test = $attempt->test;
        abort_unless($attempt->isSubmitted() && $test->reviewMode() !== 'none' && $test->reviewOpenFor($attempt->user), 403);
        if ($attempt->status !== 'confirmed') {
            return response()->json(['message' => 'Ответы ещё проверяются'], 409);
        }
        if ($summary = $attempt->cachedMentorSummary()) {
            return ['summary' => $summary];
        }
        $attempt->load('answers.question');
        $items = $attempt->answers->map(fn (Answer $a) => [
            'topic' => $a->question->topic,
            'type' => $a->question->type,
            'text' => $a->question->text,
            'score' => (float) $a->score,
            'max' => (float) $a->max_score,
            'notes' => collect($a->criteria ?? [])->filter(fn ($c) => (float) ($c[0] ?? 0) < (float) ($c[1] ?? 0))->pluck(2)->filter()->values()->all(),
        ])->values()->all();
        try {
            $summary = $mentor->summarize($test->title, $items);
        } catch (Throwable $e) {
            report($e);
            $summary = app(\App\Agents\Fake\FakeMentorAgent::class)->summarize($test->title, $items);

            return ['summary' => $summary];
        }
        $attempt->forceFill(['summary' => ['driver' => config('agents.driver'), ...$summary]])->save();

        return ['summary' => $summary];
    }

    // ─────────────────────────────

    /** Обложка теста (картинка хранится вне public): видна автору и тем, кому тест назначен. */
    public function cover(Test $test)
    {
        abort_unless($test->cover_path && Storage::exists($test->cover_path), 404);
        $mime = str_ends_with($test->cover_path, '.svg') ? 'image/svg+xml' : (Storage::mimeType($test->cover_path) ?: 'image/png');

        return Storage::response($test->cover_path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    private function questionTest(Request $request, Question $question): Test
    {
        $data = $request->validate(['test' => 'required|string|max:20']);
        $this->ownCourse($question);
        $test = Test::where('code', $data['test'])->firstOrFail();
        $this->ownCourse($test);
        abort_unless($test->user_id === CurrentUser::teacher()->id, 403);
        abort_unless($test->questions()->whereKey($question->id)->exists(), 404);

        return $test;
    }

    private function ownGroup(Group $group): void
    {
        abort_unless($group->course_id === CurrentUser::course()->id, 404);
        abort_unless($group->user_id === CurrentUser::teacher()->id, 403, 'Это группа другого преподавателя');
    }

    private function csvLine(array $cells): string
    {
        $escaped = array_map(static function ($value) {
            $cell = is_float($value) ? str_replace('.', ',', (string) $value) : (string) $value;
            if (is_string($value) && preg_match('/^(?:[\t\r\n]|[\p{Z}\s\x{FEFF}]*[=+@\-＝＋＠－])/u', $cell)) {
                $cell = "'".$cell;
            }

            return '"'.str_replace('"', '""', $cell).'"';
        }, $cells);

        return implode(';', $escaped)."\r\n";
    }

    /** Письмо со ссылкой, если почта настроена (MAIL_MAILER не log/array). Иначе ссылку копирует преподаватель. */
    private function mailInvite(User $user, Group $group): bool
    {
        if (in_array(config('mail.default'), ['log', 'array', null], true)) {
            return false;
        }
        try {
            Mail::raw("Здравствуйте!\n\nПреподаватель добавил вас в группу «{$group->name}» на сайте «Банк вопросов».\n"
                ."Чтобы войти, откройте ссылку и придумайте пароль:\n".route('invite.show', $user->invite_token)."\n",
                fn ($m) => $m->to($user->email)->subject('Приглашение в группу «'.$group->name.'»'));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
