<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;

/**
 * One running balance, walked bucket by bucket, with a memory of where it stopped being knowable.
 *
 * `CashFlowStatement` keeps two of these: one over the records alone and one with V3 §35's assumed
 * money added — the recurring costs this platform inferred and the planning assumptions somebody
 * entered and approved. They were a single loop with a second set of variables threaded through it, which is
 * how a statement ends up reporting the record chain's minimum under the assumed chain's date. A
 * chain that holds its own state cannot make that mistake, and the two are demonstrably the same
 * arithmetic because they are the same class.
 *
 * ## The hole
 *
 * Once any flow in the chain cannot be valued, every balance after it is unknown. A chain that
 * skipped the unreadable figure and carried on would publish a balance wrong by exactly the amount
 * it could not read, in a figure indistinguishable from a right one. So `step()` records the reason
 * and every balance from there on is unavailable.
 *
 * The opening balance of the breaking bucket is still published: it is the previous bucket's
 * closing and that one was sound. Reporting it as unknown would understate the statement by one
 * bucket at exactly the moment a reader is looking hardest.
 */
final class BalanceChain
{
    private ?Money $running;

    private ?string $broken;

    private ?Money $minimum = null;

    private ?string $minimumOn = null;

    /** @var list<array<string, mixed>> */
    private array $shortfalls = [];

    /** @var array<string, Metric> what the running balance rests on that is not certain, by what it rests on */
    private array $doubts = [];

    /** @var array<string, Metric> the same of the lowest balance, which a later estimate does not touch */
    private array $doubtsAtMinimum = [];

    public function __construct(Metric $opening, private readonly string $currency)
    {
        $this->rememberDoubt($opening);
        $this->running = $opening->money();
        $this->broken = $opening->isAvailable()
            ? null
            : ($opening->reason ?? Unavailable::DATA_NOT_AVAILABLE);
    }

    /**
     * Take one bucket's flows and return its opening and closing balances.
     *
     * @param  list<Metric>  $extraOut  further outflows, for the chain that counts assumptions: an
     *                                  inferred recurring cost, an approved planned payment
     * @param  list<Metric>  $extraIn  further inflows, likewise: an approved planned receipt
     * @param  string|null  $inherited  a hole another chain has already fallen into, which this one
     *                                  inherits: a balance that could not be computed without an
     *                                  assumption cannot be computed with it either
     * @return array{opening: Metric, closing: Metric, broken: ?string}
     */
    public function step(
        string $bucket,
        Metric $in,
        Metric $out,
        array $extraOut = [],
        array $extraIn = [],
        ?string $inherited = null,
    ): array {
        $openedAt = $this->broken === null ? $this->running : null;
        $openedOn = $this->doubts;

        $this->broken ??= $inherited;

        // The flows themselves are still shown past a hole: "we could not value this week's inflow"
        // and "nothing is due this week" are different statements and a reader needs both.
        foreach ([$in, $out, ...$extraOut, ...$extraIn] as $flow) {
            if ($this->broken === null && ! $flow->isAvailable()) {
                $this->broken = $flow->reason ?? Unavailable::MISSING_EXCHANGE_RATE;
            }
        }

        $closing = null;

        if ($openedAt !== null && $this->broken === null) {
            foreach ([$in, $out] as $flow) {
                $this->rememberDoubt($flow);
            }

            // An assumption that came to nothing moved no balance: a week in which no recurring cost
            // falls is as sure as the records are.
            foreach ([...$extraOut, ...$extraIn] as $flow) {
                if ($flow->money()?->isZero() !== true) {
                    $this->rememberDoubt($flow);
                }
            }

            $closing = $openedAt
                ->plus($in->money() ?? Money::zero($this->currency))
                ->minus($out->money() ?? Money::zero($this->currency));

            foreach ($extraIn as $flow) {
                $closing = $closing->plus($flow->money() ?? Money::zero($this->currency));
            }

            foreach ($extraOut as $flow) {
                $closing = $closing->minus($flow->money() ?? Money::zero($this->currency));
            }

            $this->running = $closing;

            if ($this->minimum === null || $closing->compareTo($this->minimum) < 0) {
                $this->minimum = $closing;
                $this->minimumOn = $bucket;
                $this->doubtsAtMinimum = $this->doubts;
            }

            // Below nothing, not merely at it. A business with nothing left has run level rather
            // than short, and crying wolf on that figure costs the statement its credibility on the
            // figure that matters.
            if ($closing->isNegative()) {
                $this->shortfalls[] = [
                    'bucket' => $bucket,
                    'closing' => $closing->rounded()->toDecimalString(),
                    'currency' => $this->currency,
                    'is_estimate' => $this->doubts !== [],
                ];
            }
        }

        return [
            'opening' => $this->figure($openedAt, $openedOn),
            'closing' => $this->figure($closing, $this->doubts),
            'broken' => $this->broken,
        ];
    }

    public function closing(): Metric
    {
        return $this->figure($this->broken === null ? $this->running : null, $this->doubts);
    }

    public function minimum(): Metric
    {
        return $this->figure($this->broken === null ? $this->minimum : null, $this->doubtsAtMinimum);
    }

    public function minimumOn(): ?string
    {
        return $this->broken === null ? $this->minimumOn : null;
    }

    /** @return list<array<string, mixed>> */
    public function shortfalls(): array
    {
        return $this->shortfalls;
    }

    private function rememberDoubt(Metric $part): void
    {
        if ($part->isEstimated()) {
            $this->doubts[(string) $part->basis] ??= $part;
        }
    }

    /**
     * A balance, no surer than all it was added up from, or the reason it could not be reached.
     *
     * @param  array<string, Metric>  $restsOn
     */
    private function figure(?Money $money, array $restsOn): Metric
    {
        if ($money === null) {
            return Metric::unavailable(
                $this->broken ?? Unavailable::DATA_NOT_AVAILABLE,
                'A figure earlier in this statement could not be valued, so every balance after it '
                    .'is unknown. A balance carried past a hole would be wrong by exactly the '
                    .'amount that could not be read.',
                detailAr: 'تعذّر تحديد مبلغ سابق في هذا البيان، فكل رصيد بعده غير معروف. ولو احتُسب الرصيد رغم ذلك لأخطأ '
                    .'بمقدار المبلغ الذي تعذّرت قراءته.',
            );
        }

        return Metric::ok($money)->asSureAs(...array_values($restsOn));
    }
}
