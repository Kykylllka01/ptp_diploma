<?php

namespace App\Agents\Contracts;

use App\Models\Question;

/**
 * Агент «Наставник»: короткие пояснения по уже выставленным баллам. Баллы он не меняет.
 *  - сводка для студента после попытки: что получилось и что повторить;
 *  - заметка Аналитика для преподавателя: типичные ошибки по ответам на вопрос.
 */
interface MentorAgent
{
    /**
     * @param  array<int, array{topic: ?string, type: string, text: string, score: float, max: float, notes: string[]}>  $items
     * @return array{summary: string, good: string[], work: array<int, array{title: string, text: string}>}
     */
    public function summarize(string $testTitle, array $items): array;

    /**
     * @param  array<int, array{answer: string, score: float, max: float}>  $answers
     */
    public function insight(Question $question, array $answers): string;
}
