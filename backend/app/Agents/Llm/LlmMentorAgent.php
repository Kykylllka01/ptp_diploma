<?php

namespace App\Agents\Llm;

use App\Agents\Contracts\MentorAgent;
use App\Models\Question;
use App\Support\CurrentUser;

/**
 * Наставник на языковой модели. Получает только тексты вопросов, баллы и обезличенные ответы —
 * без ФИО и группы. Баллы не меняет: пишет пояснения к уже выставленным.
 */
class LlmMentorAgent implements MentorAgent
{
    public function __construct(private AgentLlm $llm)
    {
    }

    public function summarize(string $testTitle, array $items): array
    {
        $lines = [];
        foreach ($items as $i => $it) {
            $lines[] = ($i + 1).'. ['.($it['topic'] ?: 'без темы').'] '.mb_substr($it['text'], 0, 300)
                .' — '.$it['score'].' из '.$it['max'].' б.'
                .($it['notes'] ? ' Замечания: '.mb_substr(implode('; ', $it['notes']), 0, 400) : '');
        }
        $user = '<тест>'.$testTitle."</тест>\n<результаты>\n".implode("\n", $lines)."\n</результаты>";

        $json = $this->llm->json('mentor', $user, ['course' => CurrentUser::course()->title], function (array $j) {
            return is_string($j['summary'] ?? null) && is_array($j['good'] ?? null) && is_array($j['work'] ?? null)
                ? null : 'нужны поля summary (строка), good (массив строк), work (массив объектов title, text)';
        });

        return [
            'summary' => mb_substr(trim((string) $json['summary']), 0, 600),
            'good' => array_values(array_slice(array_filter(array_map(fn ($g) => mb_substr(trim((string) $g), 0, 160), $json['good'])), 0, 4)),
            'work' => array_values(array_slice(array_filter(array_map(fn ($w) => is_array($w) && ! empty($w['title'])
                ? ['title' => mb_substr((string) $w['title'], 0, 80), 'text' => mb_substr((string) ($w['text'] ?? ''), 0, 300)] : null, $json['work'])), 0, 3)),
        ];
    }

    public function insight(Question $question, array $answers): string
    {
        $lines = [];
        foreach (array_slice($answers, 0, 30) as $i => $a) {
            $lines[] = ($i + 1).'. '.$a['score'].' из '.$a['max'].' б.: '.mb_substr($a['answer'], 0, 400);
        }
        $user = '<вопрос>'.$question->text."</вопрос>\n"
            .($question->criteria ? '<критерии>'.collect($question->criteria)->map(fn ($c) => $c[0].' — '.$c[1].' б.')->implode('; ')."</критерии>\n" : '')
            ."<ответы>\n".implode("\n", $lines)."\n</ответы>";

        $json = $this->llm->json('mentor', $user, ['course' => CurrentUser::course()->title],
            fn (array $j) => is_string($j['note'] ?? null) && trim($j['note']) !== '' ? null : 'нужно поле note (строка)',
            ['prompt' => config('agents.agents.mentor.insight_prompt', 'mentor-insight.v1')]);

        return mb_substr(trim($json['note']), 0, 500);
    }
}
