<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Enterprise\Continuity\Web;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What needs what, over any number of steps and round in a circle. */
final class WhatNeedsWhatTest extends TestCase
{
    #[Test]
    public function what_hangs_on_a_thing_is_told_over_all_steps_with_how_far_it_is(): void
    {
        $web = new Web([1, 2, 3, 4], [[1, 2], [2, 3], [4, 3]]);
        self::assertEqualsCanonicalizing([1, 2, 4], array_keys($web->hangsOn(3)));
        self::assertSame([], array_keys($web->hangsOn(1)));
        self::assertContains(3, $web->single());
        self::assertNotContains(1, $web->single(), 'nothing hangs on it');
    }

    #[Test]
    public function what_has_another_way_is_not_single_and_two_ways_over_the_same_are_told(): void
    {
        $web = new Web([1, 2, 3, 4], [[1, 2], [2, 4], [3, 4]], [[2, 3]]);
        self::assertNotContains(2, $web->single());
        self::assertSame([4], $web->shared(2));
    }

    #[Test]
    public function a_circle_ends_and_is_told_once(): void
    {
        $web = new Web([1, 2, 3, 4], [[1, 2], [2, 3], [3, 1], [4, 1]]);
        self::assertCount(1, $web->circles());
        self::assertEqualsCanonicalizing([1, 2, 3], $web->circles()[0]);
        self::assertEqualsCanonicalizing([2, 3, 4], array_keys($web->hangsOn(1)));
        self::assertIsArray($web->chains());
    }

    /** Two hundred things of which each needs the ten after it: as many ways through as nobody can count. */
    #[Test]
    public function many_things_that_need_each_other_are_answered_in_time(): void
    {
        $needs = [];

        foreach (range(1, 200) as $one) {
            foreach (range(1, 10) as $more) {
                $one + $more <= 200 && $needs[] = [$one, $one + $more];
            }
        }

        $started = microtime(true);
        $web = new Web(range(1, 200), $needs);
        $web->chains();
        $web->circles();
        $web->single();
        self::assertCount(199, $web->hangsOn(200));
        self::assertLessThan(5.0, microtime(true) - $started);
    }
}
