<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Metric;
use App\Models\InvoiceItem;
use App\Models\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Companies that invoiced goods in a period in which none of the cost of them is in the books.
 *
 * Their books are short of an expense. Where several companies are read as one, what the others posted
 * would hide that, so it is asked of each company by itself.
 */
final class GoodsWithoutCost
{
    /**
     * A profit, doubted where the books of some of these companies are short of the cost of their goods.
     *
     * @param  list<int>  $uncosted  the companies with no entry known to be the cost of what was sold
     */
    public static function weigh(Metric $profit, array $uncosted, MetricContext $context): Metric
    {
        if ($uncosted === [] || ! $profit->isAvailable()) {
            return $profit;
        }

        $short = self::among($uncosted, $context);
        $isOnlyOne = count($context->companyIds) === 1;

        return $short === [] ? $profit : $profit->doubted(
            $isOnlyOne ? 'Goods were invoiced in this period and no entry is known to be their cost, so the result may be lower than this.'
                : 'Goods were invoiced in this period by a company with no entry known to be their cost, so the result may be lower than this.',
            $isOnlyOne ? 'فُوترت بضائع في هذه الفترة ولا يُعرف قيد لتكلفتها، فقد تكون النتيجة أقل من هذا.'
                : 'فوترت إحدى الشركات بضائع في هذه الفترة ولا يُعرف لها قيد لتكلفتها، فقد تكون النتيجة أقل من هذا.',
            ['companies_without_cost_of_goods' => $short],
        );
    }

    /**
     * Those of them that sold anything but services in the period. A product of unknown type proves nothing.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    private static function among(array $companyIds, MetricContext $context): array
    {
        // One company at a time, so that each search ends at the first line it finds.
        return array_values(array_filter($companyIds, static fn (int $company): bool => InvoiceItem::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company)
            ->posted()
            ->customerDocuments()
            ->commercialLines()
            ->whereBetween('invoice_date', [$context->range->startDate(), $context->range->endDate()])
            ->whereHas('product', static fn (Builder $product): Builder => $product->where('product_type', '<>', 'service'))
            ->exists()));
    }
}
