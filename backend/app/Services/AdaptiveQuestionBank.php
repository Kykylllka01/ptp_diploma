<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Test;
use Illuminate\Support\Facades\DB;

class AdaptiveQuestionBank
{
    public static function shortage(Test $test, array $settings, bool $approvedOnly = false): ?array
    {
        if (empty($settings['adaptive'])) {
            return null;
        }
        $required = (int) ($settings['adaptive_count'] ?? 15);
        $statuses = $approvedOnly ? ['approved'] : ['pending', 'approved'];
        $available = $test->questions()->whereIn('status', $statuses)->pluck('difficulty')->countBy();
        $shortages = [];
        $smallest = $required;
        foreach (Question::DIFFICULTIES as $key => $label) {
            $count = $available->get($key, 0);
            $smallest = min($smallest, $count);
            if ($count < $required) {
                $shortages[] = $label.' — добавить '.($required - $count).' (есть '.$count.' из '.$required.')';
            }
        }

        return $shortages ? ['level' => 'red', 'code' => 'adaptive_bank', 'title' => 'Недостаточно вопросов для уровня',
            'text' => implode('. ', $shortages), 'availablePerLevel' => $smallest] : null;
    }

    /** При регенерации проверяем до обращения к агенту и повторно при сохранении под блокировкой. */
    public static function ensureKeyEditable(Question $question): void
    {
        $issued = Attempt::whereNotNull('adaptive_level')->whereJsonContains('question_ids', (int) $question->id)->exists();
        abort_if($issued, 409, 'Вопрос уже выдан студенту в адаптивном уровне. Чтобы изменить ключ или баллы, добавьте новый вопрос.');
    }

    public static function saveQuestion(Question $question, bool $changesKey = false): void
    {
        DB::transaction(function () use ($question, $changesKey) {
            $tests = Test::whereHas('questions', fn ($query) => $query->where('questions.id', $question->id))
                ->orderBy('id')->lockForUpdate()->get();
            if ($changesKey) {
                self::ensureKeyEditable($question);
            }
            $changesBank = $question->isDirty(['difficulty', 'status']);
            $question->save();
            foreach ($tests as $test) {
                if ($changesBank && $test->status === 'running' && ($problem = self::shortage($test, $test->settings ?? [], true))) {
                    abort(422, 'Тест «'.$test->title.'». '.$problem['text']);
                }
            }
        });
    }
}
