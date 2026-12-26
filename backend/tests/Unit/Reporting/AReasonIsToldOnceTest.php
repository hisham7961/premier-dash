<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Reporting\FigureStates;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What is said above figures nobody measured: every figure by its name, and a reason they share told in full once. */
final class AReasonIsToldOnceTest extends TestCase
{
    #[Test]
    public function figures_that_share_a_reason_are_each_named_and_the_reason_stands_with_the_first(): void
    {
        $shared = static fn (int $value): Metric => Metric::estimated($value, 'The kind of 8 entries is not known.', [], 'نوع 8 قيود غير معروف.');
        $result = new QueryResult([], [
            'operating_expenses' => $shared(110),
            'expense_entry_count' => $shared(13),
            'expense_to_revenue' => Metric::estimated(7, 'One month is still open.', [], 'شهر واحد ما زال مفتوحاً.'),
        ], ['operating_expenses', 'expense_entry_count', 'expense_to_revenue'], 0);

        foreach ([false => ['The kind of 8 entries is not known.', 'The reason is the same.', 'One month is still open.'], true => ['نوع 8 قيود غير معروف.', 'والسبب هو نفسه.', 'شهر واحد ما زال مفتوحاً.']] as $arabic => $words) {
            $states = FigureStates::of($result, false, (bool) $arabic);
            $notes = $states->notes();

            self::assertCount(3, $notes);
            array_map(self::assertStringEndsWith(...), $words, $notes);
            self::assertSame(1, substr_count(implode(' ', $notes), $words[0]));
            self::assertSame(['operating_expenses', 'expense_entry_count', 'expense_to_revenue'], $states->doubted());
        }
    }
}
