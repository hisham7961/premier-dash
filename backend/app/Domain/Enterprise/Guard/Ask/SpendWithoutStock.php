<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\LastCounted;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Advertising goes on while articles that made much of the sales are out of stock. No platform says which article an
 * advertisement is for, so it is told of the company and not of a campaign.
 */
final class SpendWithoutStock extends OverACompany
{
    protected const USUAL = ['percent' => '20', 'urgent' => '40', 'orders' => '20'];

    protected const SCALES = ['percent'];

    public function __construct(string $key, string $right, array $also, private readonly FigureNow $figures)
    {
        parent::__construct($key, $right, $also);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $id = (int) $company->id;
        // Each store stands with its own last count, and a store its source names no more has been empty since.
        $holds = LastCounted::holds([$id], Telling::of(ToldSources::STOCK, $context->withEntities([$id]))->wholeOn());
        $counted = DB::table('fabric_stock as f')->where('f.legal_entity_id', $id)->whereNull('f.gone_at')->where('f.on_day', '>=', $days->startDate())->whereRaw($holds)->max('f.on_day');

        if ($counted === null) {
            return self::cannot('no_stock');
        }

        $sold = DB::select(<<<SQL
            with sold as (
                select lower(btrim(l.sku)) as sku, min(l.name) as name, sum(l.quantity) as pieces, count(distinct o.id) as orders from fabric_order_lines l join fabric_orders o on o.id = l.parent_id and o.legal_entity_id = l.legal_entity_id
                where o.legal_entity_id = ? and o.on_day between ? and ? and o.gone_at is null and o.is_test is not true and l.sku is not null group by 1
            ), counted as (
                select lower(btrim(f.sku)) as sku, sum(coalesce(f.free, f.on_hand)) as free from fabric_stock f where f.legal_entity_id = ? and {$holds} and f.gone_at is null and f.sku is not null group by 1
            )
            select s.sku, s.name, s.pieces, s.orders, c.free from sold s left join counted c using (sku) order by s.pieces desc
            SQL, [$id, $days->previous()->startDate(), $days->endDate(), $id]);
        $all = array_reduce($sold, static fn (BigDecimal $sum, object $one): BigDecimal => $sum->plus($one->pieces), BigDecimal::zero());

        if (! $all->isPositive() || array_sum(array_column($sold, 'orders')) < (int) $this->at('orders')) {
            return self::cannot('too_few', ['n' => $this->at('orders')]);
        }

        // One the count does not name is not known to be gone.
        $gone = array_values(array_filter($sold, static fn (object $one): bool => $one->free !== null && bccomp((string) $one->free, '0', 6) <= 0));
        $share = array_reduce($gone, static fn (BigDecimal $sum, object $one): BigDecimal => $sum->plus($one->pieces), BigDecimal::zero())->multipliedBy(100)->dividedBy($all, 1, RoundingMode::HalfUp);
        $spent = $this->figures->of($id, ['ad_spend'], min($counted, $days->endDate()), $days->endDate(), FigureNow::currencyOf($company))['ad_spend'];

        if (self::number($spent)?->isPositive() !== true || $share->isLessThan($this->at('percent'))) {
            return $spent->isAvailable() ? [] : self::cannot('no_spend');
        }

        return [$this->found('no_stock', ['n' => count($gone), 'share' => self::short($share), 'first' => $gone[0]->name ?? $gone[0]->sku, 'day' => $counted, 'spent' => self::words($spent)], $this->isGrave($share),
            ['share_percent' => (string) $share, 'articles' => count($gone), 'counted_on' => $counted, 'spent' => self::words($spent)], $share, ['/enterprise/supply', ['view' => 'supply.stores']], null, Insight::UP)];
    }
}
