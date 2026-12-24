<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * Suppliers who deliver late, who leave a part of the order open, and one supplier most of the buying hangs on.
 *
 * What was ordered in the days asked for may still be on its way, so what is incomplete is looked for among
 * the orders of the days before them.
 */
final class SupplyInTrouble extends MonthByMonth
{
    public const LATE = 'late_supply';

    public const INCOMPLETE = 'incomplete_supply';

    public const ONE_SUPPLIER = 'one_supplier';

    protected const USUAL = ['percent' => '30', 'urgent' => '60', 'least' => '3', 'at_most' => '3'];

    protected const SCALES = ['percent', 'urgent'];

    public function __construct(QueryEngine $engine, Reading $reading, private readonly string $which)
    {
        parent::__construct($engine, $reading);
    }

    public function usual(): array
    {
        return match ($this->which) {
            self::INCOMPLETE => ['percent' => '15', 'urgent' => '40'] + self::USUAL,
            self::ONE_SUPPLIER => ['percent' => '50', 'urgent' => '80', 'least' => '2', 'at_most' => '1'],
            default => self::USUAL,
        };
    }

    public function key(): string
    {
        return $this->which;
    }

    public function permission(): string
    {
        return Permissions::PURCHASES_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        [$metrics, $over] = match ($this->which) {
            self::LATE => [['receipts_due', 'receipts_on_time', 'receipt_on_time_rate', 'average_receipt_delay'], $context],
            self::INCOMPLETE => [['purchase_line_count', 'purchase_receipt_rate'], $context->withRange($context->range->previous())],
            default => [['purchase_cost', 'purchase_order_count'], $context],
        };
        $suppliers = $this->which === self::ONE_SUPPLIER ? $this->costBySupplier($over, $user) : $this->members($metrics, 'supplier', $over, $user, 100)['members'];

        if ($suppliers === []) {
            return Unavailable::tooLittleHistory(1, 0, $this->which === self::LATE ? 'receipts that were due' : 'purchase orders', $this->which === self::LATE ? 'استلامات حان موعدها' : 'أوامر شراء');
        }

        $whole = $this->which === self::ONE_SUPPLIER ? $this->reading->amount($this->reading->total('purchase_cost', $over, $user)) : null;
        $found = [];

        foreach ($suppliers as $key => $one) {
            $weight = $this->weightOf($one['of'], $whole, count($suppliers));

            if ($weight === null && $this->isWorthAsking($one['of'], count($suppliers))) {
                $this->couldNotCompare((string) $key);
            }

            if ($weight !== null && $weight->isGreaterThanOrEqualTo($this->limit('percent'))) {
                $found[] = $this->told((string) $key, $one, $weight, $over);
            }
        }

        usort($found, static fn (Insight $a, Insight $b): int => $b->weight <=> $a->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }

    /** @return array<string, array{label: string, of: array<string, ?BigDecimal>}> */
    private function costBySupplier(MetricContext $context, ?User $user): array
    {
        return $this->members(['purchase_cost'], 'supplier', $context, $user, 100)['members'];
    }

    /**
     * There was enough of it to be judged, or nobody can say whether there was.
     *
     * @param  array<string, ?BigDecimal>  $of
     */
    private function isWorthAsking(array $of, int $suppliers): bool
    {
        $counted = match ($this->which) {
            self::LATE => $of['receipts_due'] ?? null,
            self::INCOMPLETE => $of['purchase_line_count'] ?? null,
            default => BigDecimal::of($suppliers),
        };

        return $counted === null || $counted->isGreaterThanOrEqualTo((int) $this->at('least'));
    }

    /** @param  array<string, ?BigDecimal>  $of */
    private function weightOf(array $of, ?BigDecimal $whole, int $suppliers): ?BigDecimal
    {
        $least = (int) $this->at('least');

        return match ($this->which) {
            self::LATE => ($of['receipts_due'] ?? null)?->isGreaterThanOrEqualTo($least) && $of['receipt_on_time_rate'] !== null ? BigDecimal::of(100)->minus($of['receipt_on_time_rate']) : null,
            self::INCOMPLETE => ($of['purchase_line_count'] ?? null)?->isGreaterThanOrEqualTo($least) && $of['purchase_receipt_rate'] !== null ? BigDecimal::of(100)->minus($of['purchase_receipt_rate']) : null,
            default => $suppliers >= $least ? self::share($of['purchase_cost'], $whole) : null,
        };
    }

    /** @param  array{label: string, of: array<string, ?BigDecimal>}  $one */
    private function told(string $key, array $one, BigDecimal $weight, MetricContext $over): Insight
    {
        $of = $one['of'];
        $told = match ($this->which) {
            self::LATE => ['due' => (string) $of['receipts_due'], 'late' => (string) $of['receipts_due']->minus($of['receipts_on_time'] ?? 0), 'days' => $of['average_receipt_delay'] === null ? '0' : self::plain($of['average_receipt_delay'])],
            self::INCOMPLETE => ['lines' => (string) $of['purchase_line_count']],
            default => ['cost' => (string) Figures::money($of['purchase_cost'], $over->reportingCurrency)],
        };

        return $this->found($over, $weight->isGreaterThanOrEqualTo($this->limit('urgent')) ? Insight::URGENT : Insight::NOTABLE,
            ['percent' => Figures::percent($weight), 'limit' => $this->at('percent').'%', 'least' => $this->at('least')] + $told,
            ['supplier' => $one['label'], 'current_percent' => Figures::percent($weight)] + $told, $weight, $this->which === self::ONE_SUPPLIER ? Insight::FLAT : Insight::DOWN,
            $key, ['name' => $one['label']], [['kind' => 'supplier', 'id' => $key, 'name' => $one['label']]], ['route' => '/purchase-orders', 'query' => ['supplier' => $key]]);
    }
}
