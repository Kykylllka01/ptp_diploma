<?php

namespace App\Agents\Fake;

use App\Agents\Contracts\MentorAgent;
use App\Models\Question;

/**
 * Заготовка Наставника без нейросети: сводка и заметка собираются по баллам и темам вопросов.
 * Так экран разбора работает и без ключа LLM_API_KEY.
 */
class FakeMentorAgent implements MentorAgent
{
    public function summarize(string $testTitle, array $items): array
    {
        $byTopic = [];
        foreach ($items as $it) {
            $topic = trim((string) ($it['topic'] ?? '')) ?: 'Общие вопросы';
            $byTopic[$topic] ??= ['score' => 0.0, 'max' => 0.0, 'wrong' => 0];
            $byTopic[$topic]['score'] += (float) $it['score'];
            $byTopic[$topic]['max'] += (float) $it['max'];
            if ((float) $it['score'] < (float) $it['max']) {
                $byTopic[$topic]['wrong']++;
            }
        }
        $score = array_sum(array_column($items, 'score'));
        $max = array_sum(array_column($items, 'max')) ?: 1;
        $percent = (int) round($score / $max * 100);

        $good = [];
        $work = [];
        foreach ($byTopic as $topic => $t) {
            $p = $t['max'] > 0 ? $t['score'] / $t['max'] : 0;
            if ($p >= 0.8) {
                $good[] = 'Уверенно отвечаете по теме «'.$topic.'»';
            } elseif ($t['wrong'] > 0) {
                $work[] = ['title' => $topic, 'text' => 'Ошибок: '.$t['wrong'].'. Повторите материалы занятия по этой теме и разберите примеры.'];
            }
        }
        $summary = match (true) {
            $percent >= 85 => 'Отличная работа: почти все ответы верные.',
            $percent >= 60 => 'Хорошая работа. Основное вы знаете, баллы потеряны в отдельных темах.',
            default => 'Есть над чем поработать: повторите темы ниже и попробуйте тренировку по ошибкам.',
        };

        return ['summary' => $summary, 'good' => array_slice($good, 0, 4), 'work' => array_slice($work, 0, 3)];
    }

    public function insight(Question $question, array $answers): string
    {
        if (! $answers) {
            return 'Ответов пока нет — заметка появится после первых попыток.';
        }
        $full = count(array_filter($answers, fn ($a) => (float) $a['score'] >= (float) $a['max']));
        $share = (int) round($full / count($answers) * 100);

        return match (true) {
            $share >= 80 => 'Вопрос даётся легко: '.$share.'% ответили полностью верно. Можно сделать его сложнее.',
            $share >= 40 => 'Половина студентов отвечает полностью верно ('.$share.'%). Стоит разобрать типичные ошибки на занятии.',
            default => 'Трудный вопрос: полностью верно ответили только '.$share.'%. Проверьте формулировку и разберите тему ещё раз.',
        };
    }
}
