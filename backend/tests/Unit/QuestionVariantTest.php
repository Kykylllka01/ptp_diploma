<?php

namespace Tests\Unit;

use App\Services\QuestionVariant;
use PHPUnit\Framework\TestCase;

class QuestionVariantTest extends TestCase
{
    public function test_it_uses_the_smallest_possible_overlap_for_the_next_student(): void
    {
        $first = range(1, 15);
        $next = QuestionVariant::select([['ids' => range(1, 20), 'count' => 15]], [$first]);

        $this->assertCount(15, $next);
        $this->assertCount(10, array_intersect($first, $next));
    }

    public function test_it_uses_each_possible_set_before_repeating_when_the_bank_is_small(): void
    {
        $pool = [['ids' => [1, 2, 3, 4], 'count' => 2]];
        $issued = [[1, 2], [1, 3], [1, 4], [2, 3], [2, 4]];

        $next = QuestionVariant::select($pool, $issued);
        sort($next);
        $this->assertSame([3, 4], $next);

        $reused = QuestionVariant::select($pool, [...$issued, $next]);
        sort($reused);
        $this->assertContains($reused, [...$issued, $next]);
    }

    public function test_it_uses_the_last_available_set_across_multiple_difficulties(): void
    {
        $buckets = [['ids' => [1, 2], 'count' => 1], ['ids' => [3, 4, 5], 'count' => 2]];
        $issued = [[1, 3, 4], [1, 3, 5], [1, 4, 5], [2, 3, 4], [2, 3, 5]];

        $next = QuestionVariant::select($buckets, $issued);
        sort($next);

        $this->assertSame([2, 4, 5], $next);
    }
}
