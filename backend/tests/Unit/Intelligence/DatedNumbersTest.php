<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\DatedOutlook;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Grain;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Numbers with a day become a series, and what was not used is told. */
class DatedNumbersTest extends TestCase
{
    #[Test]
    public function a_price_that_never_moved_is_projected_as_it_is(): void
    {
        $outlook = $this->months([['2026-01-05', '20'], ['2026-02-09', '20'], ['2026-03-30', '20'], ['2026-04-01', '20'], ['2026-05-20', '20']]);

        $this->assertTrue($outlook->isAvailable());
        $this->assertSame(['2026-06-01', '2026-07-01'], array_column($outlook->projection->points, 'bucket'));
        $this->assertTrue($outlook->projection->points[1]['value']->isEqualTo(20));
        $this->assertSame([], $outlook->leftOut);
        $this->assertSame(0, $outlook->periodsSinceTheLast);
    }

    #[Test]
    public function the_last_number_of_a_month_stands_for_it_or_they_add_up_or_their_mean_does(): void
    {
        $twice = [['2026-05-20', '30'], ['2026-05-02', '10']];

        $this->assertSame('30', (string) $this->months($twice)->history->values()[0]);
        $this->assertSame('40', (string) $this->months($twice, DatedNumbers::SUM)->history->values()[0]);
        $this->assertTrue($this->months($twice, DatedNumbers::MEAN)->history->values()[0]->isEqualTo(20));
    }

    #[Test]
    public function what_was_left_out_is_named_and_counted(): void
    {
        $outlook = $this->months([
            ['2026-05-02', '10'], ['2026-06-03', '90'], ['2026-06-20', '91'], ['2026-04-01', null], [null, '5'], ['2026-03-01', 'on request'],
        ]);
        $told = array_column($outlook->jsonSerialize()['left_out'], null, 'why');

        // Today is 15 June: June is still running, and the 20th has not come.
        $this->assertSame(['2026-06-03'], $told['period_still_running']['days']);
        $this->assertSame(['2026-06-20'], $told['day_to_come']['days']);
        $this->assertSame(2, $told['no_value']['count']);
        $this->assertSame(1, $told['no_day']['count']);
        $this->assertNotSame($told['no_day']['text'], $told['no_day']['text_ar']);
        $this->assertSame(['2026-05-01'], $outlook->history->buckets());
    }

    #[Test]
    public function a_day_no_calendar_has_and_a_number_nobody_writes_out_are_left_out_and_counted(): void
    {
        $outlook = $this->months([
            ['2026-01-31', '1'], ['2026-02-31', '2'], ['2026-04-31', '3'], ['2026-04-301', '4'], ['2026-04-02', '1e1000000000'], ['2026-04-03', '7/2'],
            ['2026-05-04T10:00:00Z', ' 5.50 '],
        ]);
        $told = array_column($outlook->jsonSerialize()['left_out'], null, 'why');

        // Neither March nor May takes the number of a day February and April do not have.
        $this->assertSame(['2026-01-01', '2026-05-01'], $outlook->history->buckets());
        $this->assertSame('5.50', (string) $outlook->history->values()[1]);
        $this->assertSame(3, $told['no_day']['count']);
        $this->assertSame(['2026-04-02', '2026-04-03'], $told['no_value']['days']);
    }

    #[Test]
    public function under_four_periods_there_is_no_projection_and_it_says_so(): void
    {
        $outlook = $this->months([['2026-03-01', '1'], ['2026-04-01', '2'], ['2026-05-01', '3']]);

        $this->assertFalse($outlook->isAvailable());
        $this->assertSame(4, $outlook->projection->needs);
        $this->assertSame(3, $outlook->projection->has);
    }

    #[Test]
    public function a_month_nobody_read_is_a_gap_and_not_the_price_before_it(): void
    {
        // January to March and May: the run that ends the history is one month long.
        $outlook = $this->months([['2026-01-05', '1'], ['2026-02-05', '2'], ['2026-03-05', '3'], ['2026-05-05', '5']]);

        $this->assertFalse($outlook->isAvailable());
        $this->assertCount(4, $outlook->history->points);
        $this->assertStringContainsString('April 2026', (string) $outlook->projection->reason);
    }

    #[Test]
    public function a_history_that_ended_long_ago_says_how_long(): void
    {
        $outlook = $this->months([['2025-11-01', '4'], ['2025-12-01', '4'], ['2026-01-01', '4'], ['2026-02-01', '4']]);

        // March, April and May are over and hold nothing.
        $this->assertSame(3, $outlook->periodsSinceTheLast);
    }

    /** @param  list<array{0: ?string, 1: ?string}>  $numbers */
    private function months(array $numbers, string $within = DatedNumbers::LAST): DatedOutlook
    {
        return (new DatedNumbers(new ForecastEngine))->project(
            array_map(static fn (array $one) => ['on' => $one[0], 'value' => $one[1]], $numbers),
            Grain::MONTH, 2, '2026-06-15', $within,
        );
    }
}
