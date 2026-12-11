<?php

namespace App\Services;

use App\Models\Attempt;
use Illuminate\Support\Collection;

/** Одна оценка студента по адаптивному тесту. История попыток остаётся доступной отдельно. */
final class AdaptiveGrade
{
    public static function minutesSpent(Collection $attempts): ?float
    {
        $submitted = $attempts->filter(fn ($a) => $a->isSubmitted() && $a->started_at && $a->submitted_at);
        if ($submitted->isEmpty()) {
            return null;
        }

        return $submitted->sum(fn ($a) => max(0, $a->submitted_at->timestamp - $a->started_at->timestamp)) / 60;
    }

    public static function best(Collection $attempts): ?Attempt
    {
        return $attempts->where('status', 'confirmed')->whereNotNull('adaptive_score')
            ->sortByDesc('adaptive_score')->first();
    }

    public static function cell(Collection $attempts): ?array
    {
        $latest = $attempts->whereIn('status', ['grading', 'submitted', 'confirmed'])->sortByDesc('id')->first();
        if (! $latest) {
            return null;
        }

        $best = self::best($attempts);
        $final = $latest->status === 'confirmed';
        $percent = round($latest->exactPercent(), 2);

        return [
            'attempt' => $latest,
            'score' => $best?->adaptive_score,
            'percent' => $percent,
            'status' => ! $final ? 'pending' : ($best ? 'final' : 'failed'),
            'label' => ! $final ? 'Уровень на проверке' : ($best ? null : 'Не зачтено · '.str_replace('.', ',', (string) $percent).'%'),
            'final' => $final,
        ];
    }
}
