<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Workforce\Academy\Judging\Cases;
use App\Domain\Workforce\Academy\Judging\Field;
use App\Domain\Workforce\Academy\Judging\Judge;
use App\Domain\Workforce\Academy\Judging\Judged;
use PHPUnit\Framework\Attributes\Test;

/** Has every case of one field done by the employee it names, and shows what came where something else had to come. */
trait JudgesEmployees
{
    use ReadyToBeJudged;

    abstract private static function field(): Field;

    #[Test]
    public function every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand(): void
    {
        $cases = Cases::of(self::field());
        $only = (string) getenv('CASE');
        $judged = app(Judge::class)->judge($only === '' ? $cases : array_filter($cases, static fn (string $id): bool => str_contains($id, $only), ARRAY_FILTER_USE_KEY));
        $wrong = array_filter($judged, static fn (Judged $one): bool => $one->state !== Judged::RIGHT);

        $this->assertSame('', implode("\n", array_map(static fn (Judged $one): string => "{$one->case->id} ({$one->source}): {$one->state} {$one->why} | ".implode(' | ', $one->differences()), $wrong)));
        $this->assertGreaterThanOrEqual(count($cases), count($judged));
    }
}
