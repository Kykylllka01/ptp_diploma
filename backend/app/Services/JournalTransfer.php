<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Test;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class JournalTransfer
{
    /** Отпечаток числовых вкладов, которые преподаватель переносит из каждой группы. */
    public static function snapshots(Test $test, array $groups): array
    {
        if (! $test->isAdaptive() || ! $groups) {
            return [];
        }
        $points = array_fill_keys($groups, []);
        $grades = Attempt::where('test_id', $test->id)->where('attempts.status', 'confirmed')
            ->whereNotNull('adaptive_score')->join('users', 'users.id', '=', 'attempts.user_id')
            ->where('users.role', User::ROLE_STUDENT)->whereIn('users.group_id', $groups)
            ->groupBy('users.group_id', 'attempts.user_id')->orderBy('attempts.user_id')
            ->get(['users.group_id', 'attempts.user_id', DB::raw('max(adaptive_score) as grade')]);
        foreach ($grades as $grade) {
            $value = $test->points((float) $grade->grade) ?? $grade->grade;
            $points[$grade->group_id][$grade->user_id] = $value;
        }

        return array_map(self::hashColumn(...), $points);
    }

    public static function hashColumn(array $points): string
    {
        ksort($points, SORT_NUMERIC);
        $tenths = array_map(fn ($value) => (int) round((float) str_replace(',', '.', (string) $value) * 10), $points);

        return hash('sha256', json_encode($tenths, JSON_THROW_ON_ERROR));
    }

    public static function currentMarks(Test $test, ?array $snapshots = null): array
    {
        $dates = $test->settings['transferred'] ?? [];
        if (! $dates || ! $test->isAdaptive()) {
            return $dates;
        }
        $stored = $test->settings['transfer_snapshots'] ?? [];
        $snapshots ??= self::snapshots($test, array_keys($dates));

        return array_filter($dates, fn ($group) => isset($stored[$group]) && $stored[$group] === ($snapshots[$group] ?? null), ARRAY_FILTER_USE_KEY);
    }
}
