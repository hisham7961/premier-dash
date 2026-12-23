<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * A figure of a report as every other figure of this platform is sent: with its currency, or without a
 * value and with why.
 *
 * A report is worked out to the last place and shown to the places of its currency. What it was before
 * it was rounded goes with it, so whoever adds the parts up by hand arrives where the report did.
 */
final readonly class Figures
{
    /** The reasons that clients group figures by, where one of ours is the same. */
    private const GROUPED_AS = [
        'rate_missing' => Unavailable::MISSING_EXCHANGE_RATE,
        'account_without_a_type' => Unavailable::ACCOUNTS_NOT_CLASSIFIED,
        'books_never_read' => Unavailable::NEVER_SYNCED,
        'books_begin_late' => Unavailable::BEFORE_COVERAGE,
        'year_end_not_known' => Unavailable::FINANCIAL_YEAR_NOT_RECORDED,
    ];

    public function __construct(private ReasonsInWords $reasons) {}

    /** @param  list<array{code: string, with: array<string, scalar|null>}>  $missing */
    public function of(?string $amount, ?string $currency, array $missing = []): Metric
    {
        if ($amount !== null && $currency !== null) {
            return Metric::ok(Money::of($amount, $currency), ['exact' => (string) BigDecimal::of($amount)->strippedOfTrailingZeros()]);
        }

        $said = $this->reasons->of($missing);

        return Metric::missing(
            self::GROUPED_AS[$missing[0]['code'] ?? ''] ?? Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
            implode(' ', array_column($said, 'en')),
            implode(' ', array_column($said, 'ar')),
        );
    }

    /** @param  array{amount: string|null, missing: list<array{code: string, with: array<string, scalar|null>}>}  $kept  as a report keeps a total */
    public function kept(array $kept, ?string $currency): Metric
    {
        return $this->of($kept['amount'], $currency, $kept['missing'] ?? []);
    }
}
