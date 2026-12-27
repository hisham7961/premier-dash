<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Marketing;

use App\Domain\Enterprise\Marketing\ExperimentReading;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExperimentReadingTest extends TestCase
{
    /** 300 of 10,000 against 40 of 2,000: three of a hundred against two, off by 0.70 either way. */
    #[Test]
    public function groups_of_unlike_size_are_compared_by_their_rates(): void
    {
        $told = ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'chance', 17, true);

        $this->assertSame(['randomised', 'more', true], [$told->result, $told->verdict, $told->drawHeld]);
        $this->assertSame(['rate_shown' => '3.00', 'rate_left_out' => '2.00', 'difference' => '1.00', 'from' => '0.30', 'to' => '1.70', 'lift' => '50.00', 'extra' => '100.0'], $told->measured);
        // Five times the results of five times the people is no difference.
        $this->assertSame('no_difference', ExperimentReading::of(self::twoGroups(10000, 200, 2000, 40), 'chance', null, true)->verdict);
    }

    #[Test]
    public function only_a_draw_that_held_is_called_randomised(): void
    {
        $this->assertSame('observed', ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'chosen', null, true)->result);
        $this->assertSame('observed', ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'before', null, true)->result);
        $this->assertSame('observed', ExperimentReading::of([self::twoGroups(10000, 300, 1, 1)[0]], 'none', null, true)->result);

        // A sixth was to be left out, and a sixth was. Half was to be, and a sixth was: something decided besides chance.
        $this->assertSame('randomised', ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'chance', 17, true)->result);
        $off = ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'chance', 50, true);
        $this->assertSame(['observed', false, 'draw'], [$off->result, $off->drawHeld, $off->whyObserved]);

        // Written when the days were known already, or without a share the groups could be held against.
        $late = ExperimentReading::of(self::twoGroups(10000, 300, 2000, 40), 'chance', 17, false);
        $open = ExperimentReading::of(self::twoGroups(10000, 300, 500, 10), 'chance', null, true);
        $this->assertSame([['observed', true, 'written_late'], ['observed', null, 'no_share']], array_map(static fn (ExperimentReading $one): array => [$one->result, $one->drawHeld, $one->whyObserved], [$late, $open]));
    }

    #[Test]
    public function a_few_people_or_results_say_nothing(): void
    {
        foreach ([[99, 20, 5000, 100], [5000, 9, 5000, 100], [5000, 100, 5000, 9], [100, 95, 5000, 100]] as $few) {
            $this->assertSame('too_little', ExperimentReading::of(self::twoGroups(...$few), 'chance', null, true)->verdict, implode('/', $few));
        }

        $this->assertNull(ExperimentReading::of(self::twoGroups(5000, 100, 5000, 0), 'chance', null, true)->measured['lift'] ?? null, 'against nought there is no lift');
        $this->assertNull(ExperimentReading::of(self::twoGroups(0, 0, 5000, 100), 'chance', null, true)->measured);
    }

    /** @return list<array{key: string, name: string, people: int, results: int}> */
    private static function twoGroups(int $shown, int $bought, int $out, int $boughtToo): array
    {
        return [['key' => 'shown', 'name' => 'Saw it', 'people' => $shown, 'results' => $bought], ['key' => 'left_out', 'name' => 'Did not', 'people' => $out, 'results' => $boughtToo]];
    }
}
