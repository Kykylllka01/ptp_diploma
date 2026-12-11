<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\GenerationRun;
use App\Models\Review;
use App\Models\Test;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Уведомления преподавателя. Не хранятся отдельно, а собираются из событий системы:
 * генерация закончилась, тест скоро закроется, все сдали, баллы готовы к переносу в Модеус,
 * ответ ждёт ручной проверки. Прочитанным считается всё, что старше users.notifications_read_at.
 */
class Notifications
{
    public function forTeacher(User $teacher): array
    {
        $items = [];
        $since = now()->subDays(7);

        // Генерация в тесте закончилась (или не удалась)
        $runs = GenerationRun::where('user_id', $teacher->id)->whereIn('status', ['done', 'failed'])
            ->where('finished_at', '>=', $since)->latest('finished_at')->take(5)->get();
        foreach ($runs as $run) {
            $test = ($id = $run->params['test_id'] ?? null) ? Test::find($id) : null;
            $added = $run->questions()->count();
            $items[] = $run->status === 'done' ? [
                'kind' => 'generated',
                'title' => 'Генерация завершена',
                'text' => $added.' '.$this->plural($added, 'вопрос', 'вопроса', 'вопросов').($test ? ' в «'.$test->title.'»' : ' в банке'),
                'action' => ['Просмотреть', $test ? route('teacher.test', $test) : route('teacher.home')],
                'at' => $run->finished_at,
            ] : [
                'kind' => 'failed',
                'title' => 'Генерация не удалась',
                'text' => mb_substr((string) $run->error, 0, 120) ?: 'Агенты остановились с ошибкой',
                'action' => ['Открыть', $test ? route('teacher.test', $test) : route('teacher.home')],
                'at' => $run->finished_at,
            ];
        }

        // Счётчики по всем идущим тестам — несколькими запросами, а не по запросу на тест
        $tests = Test::where('user_id', $teacher->id)->where('status', 'running')->with('groups')->get();
        $done = $tests->isEmpty() ? collect() : Attempt::whereIn('test_id', $tests->pluck('id'))->whereIn('status', ['submitted', 'confirmed'])
            ->selectRaw('test_id, COUNT(DISTINCT user_id) AS n, MAX(submitted_at) AS last')->groupBy('test_id')->get()->keyBy('test_id');
        $groupIds = $tests->flatMap(fn (Test $t) => $t->groups->pluck('id'))->unique()->values();
        $byGroup = $groupIds->isEmpty() ? collect() : User::where('role', User::ROLE_STUDENT)->whereIn('group_id', $groupIds)
            ->selectRaw('group_id, COUNT(*) AS n')->groupBy('group_id')->pluck('n', 'group_id');
        $everyone = $tests->contains(fn (Test $t) => $t->forAll()) ? User::where('role', User::ROLE_STUDENT)->count() : 0;
        foreach ($tests as $t) {
            $students = $t->forAll() ? $everyone : (int) $t->groups->sum(fn ($g) => (int) ($byGroup[$g->id] ?? 0));
            $submitted = (int) ($done[$t->id]->n ?? 0);
            $deadline = $t->deadline_at;

            if ($deadline && $deadline->isFuture() && $deadline->lte(now()->addDay()) && $submitted < $students) {
                $items[] = [
                    'kind' => 'closing',
                    'title' => 'Тест закрывается '.($deadline->isToday() ? 'сегодня' : 'завтра'),
                    'text' => '«'.$t->title.'» · не сдали '.($students - $submitted),
                    'action' => ['Открыть', route('teacher.test.analytics', $t)],
                    'at' => $deadline->copy()->subDay()->max($t->updated_at ?? now()),
                ];
            }
            if ($students > 0 && $submitted >= $students) {
                $last = $done[$t->id]->last ?? null;
                $items[] = [
                    'kind' => 'all',
                    'title' => 'Все сдали тест',
                    'text' => '«'.$t->title.'» · '.$submitted.' из '.$students,
                    'action' => ['Результаты', route('teacher.test.analytics', $t)],
                    'at' => $last ? Carbon::parse($last) : now(),
                ];
            }
        }

        // Тест закончился, баллы ещё не перенесены в Модеус
        $finished = Test::where('user_id', $teacher->id)->where('graded', true)
            ->where(fn ($q) => $q->where('status', 'closed')->orWhere(fn ($w) => $w->where('status', 'running')->where('deadline_at', '<', now())))
            ->where('updated_at', '>=', now()->subDays(30))->get();
        $withResults = $finished->isEmpty() ? collect() : Attempt::whereIn('test_id', $finished->pluck('id'))
            ->whereIn('status', ['submitted', 'confirmed'])->distinct()->pluck('test_id')->flip();
        foreach ($finished as $t) {
            $dates = $t->settings['transferred'] ?? [];
            if (($dates && count(JournalTransfer::currentMarks($t)) === count($dates)) || ! $withResults->has($t->id)) {
                continue;
            }
            $items[] = [
                'kind' => 'transfer',
                'title' => 'Баллы готовы к переносу',
                'text' => '«'.$t->title.'» → Модеус',
                'action' => ['Перенести', route('teacher.journal', ['export' => $t->code])],
                'at' => $t->deadline_at && $t->deadline_at->isPast() ? $t->deadline_at : $t->updated_at,
                'soft' => true,
            ];
        }

        // Ответы, которые преподаватель решил проверять сам (автооценка выключена) или Оценщик не смог оценить
        $pending = Review::where('status', 'pending')
            ->whereHas('answer.attempt.test', fn ($q) => $q->where('user_id', $teacher->id))
            ->with('answer.attempt')->get();
        if ($pending->isNotEmpty()) {
            $first = $pending->sortBy('created_at')->first();
            $items[] = [
                'kind' => 'review',
                'title' => 'Нужна ваша проверка',
                'text' => $pending->count().' '.$this->plural($pending->count(), 'развёрнутый ответ', 'развёрнутых ответа', 'развёрнутых ответов').' без оценки',
                'action' => ['Проверить', route('teacher.attempt', $first->answer->attempt_id)],
                'at' => $pending->max('created_at'),
            ];
        }

        $read = $teacher->notifications_read_at;
        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);

        return array_map(fn ($n) => $n + [
            'unread' => ! $read || $n['at']->gt($read),
            'ago' => $this->ago($n['at']),
        ], array_slice($items, 0, 12));
    }

    public function unreadCount(User $teacher): int
    {
        return count(array_filter($this->forTeacher($teacher), fn ($n) => $n['unread']));
    }

    private function ago(Carbon $at): string
    {
        $min = (int) $at->diffInMinutes(now());

        return match (true) {
            $at->isFuture() => 'скоро',
            $min < 1 => 'только что',
            $min < 60 => $min.' мин назад',
            $min < 24 * 60 => intdiv($min, 60).' ч назад',
            $min < 48 * 60 => 'вчера',
            default => intdiv($min, 24 * 60).' '.$this->plural(intdiv($min, 24 * 60), 'день', 'дня', 'дней').' назад',
        };
    }

    private function plural(int $n, string $one, string $few, string $many): string
    {
        $n10 = $n % 10;
        $n100 = $n % 100;

        return $n10 === 1 && $n100 !== 11 ? $one : ($n10 >= 2 && $n10 <= 4 && ($n100 < 10 || $n100 >= 20) ? $few : $many);
    }
}
