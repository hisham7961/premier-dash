<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;

/**
 * Products that were sold without a cost, which is why a margin reads `no_cost_basis`.
 *
 * Margin needs two numbers and Odoo always supplies the first. The second — what the goods cost —
 * lives on `product.product.standard_price`, which is a *company-dependent* field: the same product
 * carries a different cost in each company, and a company that has never set one carries nothing.
 * This platform mirrors those per-company costs into `product_company_costs` and refuses to compute
 * a margin without one, rather than quietly treating the missing cost as nought and reporting the
 * whole sale as profit.
 *
 * That refusal is correct and it is also invisible: the owner sees a margin that will not answer and
 * no reason why. This check is that reason, and it is deliberately narrow — it counts only products
 * **that were actually sold in the last year**, because a catalogue entry nobody sells costing
 * nothing is not a data quality problem, and reporting every unsold product would bury the handful
 * that are costing the owner a margin figure.
 */
final class MissingProductCosts extends MirrorCheck implements KeptForItsAccount
{
    /** How far back a sale counts as recent enough for a missing cost to matter. */
    private const DAYS = 365;

    /** Name at most this many of the products; the rest are counted. */
    private const EXAMPLES = 10;

    public function key(): string
    {
        return 'missing_product_costs';
    }

    public function dataset(): string
    {
        return 'product costs';
    }

    public function affectedMetrics(): array
    {
        return ['gross_profit', 'margin_percent', 'cost_of_sales', 'inventory_value'];
    }

    protected function label(): string
    {
        return 'Missing product costs';
    }

    protected function labelAr(): string
    {
        return 'تكاليف منتجات مفقودة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Set a cost on these products in Odoo, in the company that sells them: the '
                .'field is company-dependent, so a cost entered in one company does not reach '
                .'another. Then re-run the products step. Until then every margin that includes '
                .'these products will say it has no cost basis rather than report the sale as '
                .'pure profit.',
            'ar' => 'حدِّد تكلفة لهذه المنتجات في أودو، داخل الشركة التي تبيعها: فالحقل يتبع الشركة، '
                .'والتكلفة المُدخَلة في شركة لا تصل إلى أخرى. ثم أعد تشغيل خطوة المنتجات. وإلى ذلك '
                .'الحين سيقول كل هامش يشمل هذه المنتجات إنه بلا أساس تكلفة بدل أن يعرض البيع ربحاً '
                .'خالصاً.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $since = now()->subDays(self::DAYS)->toDateString();
        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());

        // Sold, and with no cost recorded for the company that sold it. The cost is looked up by
        // (product, company) rather than (product) alone, because that is how Odoo holds it.
        $rows = $scope->table('sales_order_items')
            ->join('sales_orders as o', 'o.id', '=', 't.sales_order_id')
            ->leftJoin('product_company_costs as c', function ($join): void {
                $join->on('c.product_id', '=', 't.product_id')
                    ->on('c.company_id', '=', 't.company_id');
            })
            ->leftJoin('products as p', 'p.id', '=', 't.product_id')
            ->whereNotNull('t.product_id')
            ->whereNull('t.removed_at')
            ->whereNull('o.removed_at')
            ->where('t.order_date', '>=', $since)
            ->whereNull('c.standard_price')
            ->selectRaw('t.company_id, t.product_id, max(p.name) as product_name,
                max(p.default_code) as part_number, count(*) as lines')
            ->groupBy('t.company_id', 't.product_id')
            ->orderByRaw('count(*) desc')
            ->get();

        if ($rows->isEmpty()) {
            return [$this->clean(
                [
                    'en' => 'Every product sold in the last '.self::DAYS.' days carries a cost in '
                        .'the company that sold it, so no margin is refused for want of one.',
                    'ar' => 'كل منتج بِيع في الأيام الـ'.self::DAYS.' الماضية يحمل تكلفة في الشركة '
                        .'التي باعته، فلا يُرفض هامشٌ لانعدامها.',
                ],
                ['window_days' => self::DAYS],
                $verifiedAt,
            )];
        }

        $byCompany = [];

        foreach ($rows as $row) {
            $byCompany[(int) $row->company_id][] = $row;
        }

        $findings = [];

        foreach ($byCompany as $companyId => $products) {
            $lines = 0;

            foreach ($products as $row) {
                $lines += (int) $row->lines;
            }

            $examples = [];

            foreach (array_slice($products, 0, self::EXAMPLES) as $row) {
                $examples[] = [
                    'product_id' => (int) $row->product_id,
                    'product' => (string) ($row->product_name ?? ''),
                    'part_number' => $row->part_number === null ? null : (string) $row->part_number,
                    'sold_on_lines' => (int) $row->lines,
                ];
            }

            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->confirmed(
                count($products) > 20 ? Finding::HIGH : Finding::MEDIUM,
                [
                    'en' => count($products).' sold product'.(count($products) === 1 ? '' : 's')
                        .' have no cost in this company',
                    'ar' => count($products).' منتجاً مبيعاً بلا تكلفة في هذه الشركة',
                ],
                [
                    'en' => 'They appear on '.$lines.' order line'.($lines === 1 ? '' : 's')
                        .' in the last '.self::DAYS.' days. Margin over any period that includes '
                        .'them will report that it has no cost basis — it will not treat the '
                        .'missing cost as nought and call the sale pure profit.',
                    'ar' => 'تظهر في '.$lines.' سطر طلب خلال الأيام الـ'.self::DAYS.' الماضية. '
                        .'وسيُبلّغ الهامش عن أي فترة تشملها بأنه بلا أساس تكلفة — ولن يعامل التكلفة '
                        .'المفقودة صفراً فيَعُدّ البيع ربحاً خالصاً.',
                ],
                [
                    'products' => count($products),
                    'order_lines' => $lines,
                    'window_days' => self::DAYS,
                    'examples' => $examples,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            )->naming(array_map(
                static fn (array $one): array => ['kind' => 'product', 'id' => $one['product_id'], 'name' => $one['product']],
                $examples,
            ));
        }

        return $findings;
    }
}
