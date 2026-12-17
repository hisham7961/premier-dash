<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use JsonSerializable;

/**
 * The statement itself: opening cash, what comes in, what goes out, and what is left.
 *
 * V3 §35 asks for *"opening cash; expected inflows; expected outflows; closing cash; minimum
 * expected cash; shortfall dates; liquidity warnings"*. All seven are here, and the arithmetic is
 * the obvious one — each bucket's closing balance is the next bucket's opening balance — with two
 * things that are not obvious at all.
 *
 * **A hole stops the chain.** If one bucket's inflow cannot be converted, that bucket's closing
 * balance is unknown, and so is every balance after it. A statement that skipped the unconvertible
 * figure and carried on would publish a closing balance that is wrong by exactly the amount it could
 * not read, in a figure that looks no different from a right one. So the chain breaks and says
 * where: every bucket from the hole onward is unavailable, with the reason.
 *
 * **A closing balance is only as strong as its weakest input.** Opening cash is a ledger fact; a
 * shifted due date is an estimate; a recurring cost is an assumption. Added together they produce
 * one number, and §35's whole demand is that nobody reads that number as a bank balance. Every
 * bucket therefore carries the weakest stratum that went into it, and the statement carries the
 * weakest of all of them.
 */
final class CashFlowStatement implements JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $buckets
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $inputs
     */
    private function __construct(
        public readonly Horizon $horizon,
        public readonly string $basis,
        public readonly string $scenario,
        public readonly Metric $opening,
        public readonly array $buckets,
        public readonly Metric $closing,
        public readonly Metric $minimum,
        public readonly ?string $minimumOn,
        public readonly array $shortfalls,
        public readonly array $warnings,
        public readonly string $stratum,
        public readonly array $inputs,
    ) {}

    /**
     * Build the statement by walking the buckets forward from the opening balance.
     *
     * @param  array<string, Metric>  $inflows  bucket key → money in
     * @param  array<string, Metric>  $outflows  bucket key → money out
     * @param  list<string>  $strata  which strata the flows were drawn from
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $inputs  what each component contributed, for the payload
     */
    public static function walk(
        Horizon $horizon,
        string $basis,
        string $scenario,
        Metric $opening,
        array $inflows,
        array $outflows,
        array $strata,
        array $warnings,
        array $inputs,
        string $currency,
    ): self {
        $buckets = [];
        $shortfalls = [];
        $running = $opening->money();
        $broken = $opening->isAvailable() ? null : ($opening->reason ?? Unavailable::DATA_NOT_AVAILABLE);
        $minimum = null;
        $minimumOn = null;
        $stratum = Stratum::weakest([Stratum::ACTUAL, ...$strata]);

        foreach ($horizon->buckets() as $key) {
            $in = $inflows[$key] ?? Metric::ok(Money::zero($currency));
            $out = $outflows[$key] ?? Metric::ok(Money::zero($currency));

            // The opening balance is read before this bucket's flows are judged, because it is the
            // previous bucket's closing and that one was sound. Only what comes after the hole is
            // unknown, and reporting a known opening as unavailable would understate the statement
            // by one bucket at exactly the moment a reader is looking hardest.
            $openedAt = $broken === null ? $running : null;

            // Once the chain is broken every balance after it is unknown, but the flows themselves
            // are still worth showing: "we could not value this week's inflow" and "nothing is due
            // this week" are different statements and a reader needs to tell them apart.
            if ($broken === null && (! $in->isAvailable() || ! $out->isAvailable())) {
                $broken = ($in->isAvailable() ? $out->reason : $in->reason) ?? Unavailable::MISSING_EXCHANGE_RATE;
            }

            $closing = null;

            if ($openedAt !== null && $broken === null) {
                $closing = $openedAt
                    ->plus($in->money() ?? Money::zero($currency))
                    ->minus($out->money() ?? Money::zero($currency));
                $running = $closing;

                if ($minimum === null || $closing->compareTo($minimum) < 0) {
                    $minimum = $closing;
                    $minimumOn = $key;
                }

                if ($closing->isNegative()) {
                    $shortfalls[] = [
                        'bucket' => $key,
                        'closing' => $closing->rounded()->toDecimalString(),
                        'currency' => $currency,
                    ];
                }
            }

            $buckets[] = [
                'bucket' => $key,
                'opening' => self::figure($openedAt, $broken),
                'inflow' => $in,
                'outflow' => $out,
                'closing' => self::figure($closing, $broken),
                'stratum' => $stratum,
            ];
        }

        return new self(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $opening,
            buckets: $buckets,
            closing: self::figure($broken === null ? $running : null, $broken),
            minimum: self::figure($broken === null ? $minimum : null, $broken),
            minimumOn: $broken === null ? $minimumOn : null,
            shortfalls: $shortfalls,
            warnings: $warnings,
            stratum: $stratum,
            inputs: $inputs,
        );
    }

    /** A statement that could not be produced at all, with the reason on every part of it. */
    public static function unavailable(
        Horizon $horizon,
        string $basis,
        string $scenario,
        string $reason,
        ?string $detail = null,
    ): self {
        $withheld = Metric::unavailable($reason, $detail);

        return new self(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $withheld,
            buckets: array_map(static fn (string $key): array => [
                'bucket' => $key,
                'opening' => $withheld,
                'inflow' => $withheld,
                'outflow' => $withheld,
                'closing' => $withheld,
                'stratum' => Stratum::ACTUAL,
            ], $horizon->buckets()),
            closing: $withheld,
            minimum: $withheld,
            minimumOn: null,
            shortfalls: [],
            warnings: [],
            stratum: Stratum::ACTUAL,
            inputs: [],
        );
    }

    /** Whether the statement ever goes below nothing. §35's liquidity warning, as a fact. */
    public function hasShortfall(): bool
    {
        return $this->shortfalls !== [];
    }

    /** The first bucket the business runs out of money in, if any. */
    public function firstShortfall(): ?string
    {
        return $this->shortfalls[0]['bucket'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'horizon' => $this->horizon->jsonSerialize(),
            'basis' => $this->basis,
            'scenario' => $this->scenario,
            'opening_cash' => $this->opening,
            'closing_cash' => $this->closing,
            'minimum_cash' => $this->minimum,
            'minimum_on' => $this->minimumOn,
            'shortfalls' => $this->shortfalls,
            'first_shortfall' => $this->firstShortfall(),
            'buckets' => $this->buckets,
            'warnings' => $this->warnings,
            // The weakest claim anything in this statement rests on. §35: never present projected
            // cash as actual cash — so the word travels with the figures rather than beside them.
            'stratum' => $this->stratum,
            'stratum_label' => Stratum::labels()[$this->stratum] ?? null,
            'stratum_definition' => Stratum::definitions()[$this->stratum] ?? null,
            'inputs' => $this->inputs,
        ];
    }

    /** A balance, or the reason the chain could not reach it. */
    private static function figure(?Money $money, ?string $broken): Metric
    {
        if ($money === null) {
            return Metric::unavailable(
                $broken ?? Unavailable::DATA_NOT_AVAILABLE,
                'A figure earlier in this statement could not be valued, so every balance after it '
                    .'is unknown. A balance carried past a hole would be wrong by exactly the '
                    .'amount that could not be read.',
            );
        }

        return Metric::ok($money);
    }
}
