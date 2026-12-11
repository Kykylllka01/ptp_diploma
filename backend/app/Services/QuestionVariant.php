<?php

namespace App\Services;

/** Подбор заданий с заданными квотами по истории уже выданных вариантов. */
final class QuestionVariant
{
    /**
     * @param  list<array{ids: list<int>, count: int}>  $buckets
     * @param  iterable<list<int>|null>  $issued
     * @return list<int>
     */
    public static function select(array $buckets, iterable $issued): array
    {
        $pool = [];
        $quota = [];
        $bucketFor = [];
        foreach ($buckets as $index => $bucket) {
            $quota[$index] = $bucket['count'];
            foreach ($bucket['ids'] as $id) {
                $pool[] = $id;
                $bucketFor[$id] = $index;
            }
        }
        $count = array_sum($quota);
        shuffle($pool);
        if (count($pool) === $count) {
            return $pool;
        }

        $poolIds = array_fill_keys($pool, true);
        $seenIn = [];
        $overlap = [];
        $seenSets = [];
        foreach ($issued as $ids) {
            $ids = array_intersect_key(array_fill_keys($ids ?? [], true), $poolIds);
            $index = count($overlap);
            $overlap[] = 0;
            foreach (array_keys($ids) as $id) {
                $seenIn[$id][] = $index;
            }
            if (count($ids) === $count) {
                $seenSets[self::signature(array_keys($ids))] = true;
            }
        }

        $remaining = $poolIds;
        $chosen = [];
        $worst = 0;
        while (count($chosen) < $count) {
            $best = null;
            $question = null;
            foreach (array_keys($remaining) as $id) {
                if ($quota[$bucketFor[$id]] === 0) {
                    continue;
                }
                $nextWorst = $worst;
                $cost = 0;
                foreach ($seenIn[$id] ?? [] as $attempt) {
                    $nextWorst = max($nextWorst, $overlap[$attempt] + 1);
                    $cost += 2 * $overlap[$attempt] + 1;
                }
                // Сначала уменьшаем самое большое совпадение, затем сумму квадратов совпадений.
                $rank = [$nextWorst, $cost];
                if ($best === null || $rank < $best) {
                    $best = $rank;
                    $question = $id;
                }
            }
            foreach ($seenIn[$question] ?? [] as $attempt) {
                $overlap[$attempt]++;
            }
            $worst = $best[0];
            $chosen[] = $question;
            $quota[$bucketFor[$question]]--;
            unset($remaining[$question]);
        }

        if (! isset($seenSets[self::signature($chosen)])) {
            return $chosen;
        }

        // Если подбор повторился, ищем ещё не выданный состав с теми же квотами.
        // Каждая отклонённая комбинация уже была выдана, поэтому число проверок ограничено историей.
        $ordered = array_merge($chosen, array_keys($remaining));
        $orderedByBucket = [];
        foreach ($ordered as $id) {
            $orderedByBucket[$bucketFor[$id]][] = $id;
        }
        foreach ($buckets as $index => &$bucket) {
            $bucket['ids'] = $orderedByBucket[$index];
        }
        unset($bucket);
        foreach (self::variantSets($buckets) as $candidate) {
            if (! isset($seenSets[self::signature($candidate)])) {
                return $candidate;
            }
        }

        return $chosen;
    }

    private static function variantSets(array $buckets, int $index = 0, array $prefix = []): iterable
    {
        if (! isset($buckets[$index])) {
            yield $prefix;

            return;
        }
        foreach (self::subsets($buckets[$index]['ids'], $buckets[$index]['count']) as $set) {
            yield from self::variantSets($buckets, $index + 1, array_merge($prefix, $set));
        }
    }

    private static function subsets(array $ids, int $count): iterable
    {
        if ($count === 0) {
            yield [];

            return;
        }
        $indexes = range(0, $count - 1);
        $offset = count($ids) - $count;
        while (true) {
            yield array_map(fn (int $index) => $ids[$index], $indexes);
            $i = $count - 1;
            while ($i >= 0 && $indexes[$i] === $offset + $i) {
                $i--;
            }
            if ($i < 0) {
                return;
            }
            $indexes[$i]++;
            for ($next = $i + 1; $next < $count; $next++) {
                $indexes[$next] = $indexes[$next - 1] + 1;
            }
        }
    }

    private static function signature(array $ids): string
    {
        sort($ids, SORT_NUMERIC);

        return implode(',', $ids);
    }
}
