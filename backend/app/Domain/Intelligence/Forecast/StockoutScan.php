<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * Which buckets of a forecast's history had nothing on the shelf, and why that is not nothing.
 *
 * V3 §33: *"Do not confuse historical sales with unconstrained demand. Flag stock-out periods
 * where they may suppress observed sales."* A month in which a line sold four units because four
 * is all anyone wanted and a month in which it sold four because the fifth customer was turned
 * away record the same figure, and every method in `ForecastMethod` reads the second as the
 * first. The forecast is then low, the reorder built on it is low, and the next month looks the
 * same for the same reason — the one failure in this engine that feeds itself.
 *
 * Nothing here corrects a figure. An adjusted history would put a number on the screen that no
 * record in Odoo supports, which §58 forbids and which would be worse than the understatement it
 * fixed: unconstrained demand during a stock-out is not knowable from sales that did not happen.
 * What this does is name the buckets, so that a reader and a reorder can both be told the history
 * is a floor there rather than a measurement.
 */
final class StockoutScan implements JsonSerializable
{
    /**
     * @param  list<array{bucket: string, days: int, days_in_bucket: int, lowest: BigDecimal}>  $buckets
     */
    private function __construct(
        public readonly bool $scanned,
        public readonly array $buckets = [],
        public readonly ?string $reason = null,
        public readonly ?string $reasonAr = null,
        public readonly ?BigDecimal $opening = null,
        public readonly ?BigDecimal $closing = null,
        public readonly ?string $unit = null,
        public readonly bool $wentNegative = false,
    ) {}

    /**
     * @param  list<array{bucket: string, days: int, days_in_bucket: int, lowest: BigDecimal}>  $buckets
     */
    public static function of(
        array $buckets,
        BigDecimal $opening,
        BigDecimal $closing,
        ?string $unit,
        bool $wentNegative,
    ): self {
        return new self(
            scanned: true,
            buckets: $buckets,
            opening: $opening,
            closing: $closing,
            unit: $unit,
            wentNegative: $wentNegative,
        );
    }

    public static function notScanned(string $reason, string $reasonAr): self
    {
        return new self(scanned: false, reason: $reason, reasonAr: $reasonAr);
    }

    /** The buckets a method should be told are a floor and not a measurement. */
    public function flagged(): array
    {
        return array_values(array_filter(
            $this->buckets,
            static fn (array $bucket): bool => $bucket['days'] > 0,
        ));
    }

    public function jsonSerialize(): array
    {
        if (! $this->scanned) {
            return [
                'scanned' => false,
                'reason' => $this->reason,
                'reason_ar' => $this->reasonAr,
                'buckets' => [],
            ];
        }

        $flagged = $this->flagged();

        return [
            'scanned' => true,
            'buckets' => array_map(static fn (array $bucket): array => [
                'bucket' => $bucket['bucket'],
                'days_at_nought' => $bucket['days'],
                'days_in_bucket' => $bucket['days_in_bucket'],
                'lowest' => (string) $bucket['lowest']->toScale(3, RoundingMode::HalfUp),
            ], $flagged),
            'buckets_flagged' => count($flagged),
            'days_at_nought' => array_sum(array_column($flagged, 'days')),
            'opening' => (string) $this->opening?->toScale(3, RoundingMode::HalfUp),
            'closing' => (string) $this->closing?->toScale(3, RoundingMode::HalfUp),
            'unit' => $this->unit,
            'went_negative' => $this->wentNegative,
            ...$this->sentence($flagged),
        ];
    }

    /**
     * @param  list<array{bucket: string, days: int, days_in_bucket: int, lowest: BigDecimal}>  $flagged
     * @return array{basis: string, basis_ar: string}
     */
    private function sentence(array $flagged): array
    {
        /*
         * Said on every scan, including a clean one, because "no stock-outs were found" and "no
         * stock-out check was made" are the same empty list to a reader and opposite statements
         * about the forecast.
         *
         * The reconstruction is named for what it is. Odoo stores today's quantity and the
         * movements that led to it; it does not store what was on the shelf in March, so March is
         * today's balance walked back through every movement since. A movement the mirror has not
         * synced, or a quantity Odoo changed without writing one, puts the whole walk out — which
         * is why the walk refuses to start where the backfill does not reach the window.
         */
        $how = 'Recorded stock is reconstructed by walking every goods movement back from '
            .'today\'s balance, because Odoo stores what is on the shelf now and not what was on '
            .'it then.';
        $howAr = 'يُعاد بناء المخزون المسجَّل بالسير عكسياً عبر كل حركة بضاعة ابتداءً من رصيد '
            .'اليوم، لأن أودو يحفظ ما على الرف الآن لا ما كان عليه حينها.';

        if ($flagged === []) {
            return [
                'basis' => 'Stock was on hand throughout every bucket of this history, so no '
                    .'bucket is a floor for want of stock. '.$how,
                'basis_ar' => 'كان المخزون متوفراً طوال كل فترة من هذا التاريخ، فلا فترة منها '
                    .'حدٌّ أدنى بسبب نفاد المخزون. '.$howAr,
            ];
        }

        $days = array_sum(array_column($flagged, 'days'));
        $count = count($flagged);

        return [
            'basis' => 'This line had nothing on the shelf on '.$days.' '
                .($days === 1 ? 'day' : 'days').' across '.$count.' '
                .($count === 1 ? 'bucket' : 'buckets').' of this history. What those buckets '
                .'record is what could be sold, which is at most what was wanted, so the history '
                .'is a floor there and a method fitted through it projects the shortage forward. '
                .$how,
            'basis_ar' => 'لم يكن لدى هذا الصنف أي مخزون على الرف في '.$days.' يوماً عبر '
                .Figures::periods($count).' من هذا التاريخ. وما تسجّله تلك الفترات هو ما أمكن بيعه، وهو على '
                .'الأكثر ما كان مطلوباً، فالتاريخ هناك حدٌّ أدنى، والطريقة المركَّبة عبره تُسقط '
                .'النقص إلى الأمام. '.$howAr,
        ];
    }
}
