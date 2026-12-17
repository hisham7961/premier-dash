<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Stock that is somewhere, but not in a warehouse this platform can name.
 *
 * Odoo holds stock at *locations*, and a warehouse is a tree of them. Every figure an owner reads by
 * warehouse — stock on hand per branch, value per branch, the reorder suggestions that have to know
 * which shelf is empty — walks from a balance up its location chain to the warehouse at the top. A
 * balance whose chain does not reach one is still counted in the company's total stock, and is
 * absent from every per-warehouse figure, which is the quiet kind of wrong: both screens look
 * finished and they disagree.
 *
 * Two causes, told apart because the fix differs:
 *
 * - **The location was mirrored and its warehouse was not.** A lane that has not caught up, or a
 *   warehouse outside the imported set. Re-running the step resolves it.
 * - **The location genuinely belongs to no warehouse.** An internal location created outside any
 *   warehouse tree — scrap, an inspection bench, a van. Odoo is right and the stock is real; it
 *   simply has no branch to be counted under, and only Odoo can give it one.
 *
 * Supplier, customer and transit locations are not checked: stock *at* a supplier is not the
 * owner's shelf stock and is not meant to belong to a warehouse.
 */
final class MissingWarehouseMappings extends MirrorCheck
{
    private const EXAMPLES = 10;

    public function key(): string
    {
        return 'missing_warehouse_mappings';
    }

    public function dataset(): string
    {
        return 'warehouses and locations';
    }

    public function affectedMetrics(): array
    {
        return ['stock_quantity', 'inventory_value', 'stock_by_warehouse'];
    }

    protected function label(): string
    {
        return 'Missing warehouse mappings';
    }

    protected function labelAr(): string
    {
        return 'ربط مستودعات مفقود';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the warehouses and locations steps. A location still without a '
                .'warehouse afterwards is outside every warehouse tree in Odoo — scrap, a bench, a '
                .'van — and placing it under one is a decision only the owner can make, in Odoo. '
                .'Its stock stays in the company total meanwhile and stays out of the per-warehouse '
                .'figures; neither number is adjusted to hide the difference.',
            'ar' => 'أعد تشغيل خطوتَي المستودعات والمواقع. والموقع الذي يبقى بعدها بلا مستودع هو '
                .'خارج كل شجرة مستودعات في أودو — إتلاف أو منضدة فحص أو مركبة — ووضعه تحت مستودع '
                .'قرارٌ لا يتخذه إلا المالك، في أودو. ويبقى مخزونه في إجمالي الشركة في الأثناء '
                .'ويبقى خارج أرقام كل مستودع؛ ولا يُعدَّل أيٌّ من الرقمين لإخفاء الفرق.',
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

        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());

        $findings = array_merge(
            $this->balancesWithoutWarehouse($scope, $verifiedAt),
            $this->warehousesWithoutStockLocation($scope, $verifiedAt),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every internal stock balance resolves to a warehouse, and every '
                        .'warehouse names a stock location this platform holds.',
                    'ar' => 'كل رصيد مخزون داخلي يُحلّ إلى مستودع، وكل مستودع يسمّي موقع مخزون '
                        .'تحويه هذه المنصّة.',
                ],
                [],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function balancesWithoutWarehouse(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('inventory_balances')
            ->leftJoin('inventory_locations as l', 'l.id', '=', 't.inventory_location_id')
            ->whereNull('t.removed_at')
            ->where('t.location_usage', 'internal')
            ->whereNull('t.warehouse_id')
            ->selectRaw('t.company_id,
                count(*) as balances,
                count(distinct t.location_odoo_id) as locations,
                sum(case when l.id is null then 1 else 0 end) as location_not_mirrored,
                sum(t.quantity) as quantity')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);
            $unmirrored = (int) $row->location_not_mirrored;

            $examples = DB::table('inventory_balances as t')
                ->leftJoin('inventory_locations as l', 'l.id', '=', 't.inventory_location_id')
                ->where('t.company_id', $companyId)
                ->whereNull('t.removed_at')
                ->where('t.location_usage', 'internal')
                ->whereNull('t.warehouse_id')
                ->selectRaw('t.location_odoo_id, max(l.name) as location_name, count(*) as balances')
                ->groupBy('t.location_odoo_id')
                ->orderByRaw('count(*) desc')
                ->limit(self::EXAMPLES)
                ->get()
                ->map(fn ($example) => [
                    'location_odoo_id' => (int) $example->location_odoo_id,
                    'location' => $example->location_name === null ? null : (string) $example->location_name,
                    'balances' => (int) $example->balances,
                ])
                ->all();

            $findings[] = $this->confirmed(
                Finding::MEDIUM,
                [
                    'en' => 'Stock at '.$row->locations.' internal location'
                        .((int) $row->locations === 1 ? '' : 's').' belongs to no warehouse',
                    'ar' => 'مخزونٌ في '.$row->locations.' موقعاً داخلياً لا ينتمي إلى أي مستودع',
                ],
                [
                    'en' => 'It is counted in this company\'s total stock and left out of every '
                        .'figure by warehouse, so the two screens disagree by exactly this much. '
                        .($unmirrored > 0
                            ? $unmirrored.' of the balances point at a location that is not mirrored '
                                .'at all, which a re-run normally fixes; the rest are at locations '
                                .'Odoo places outside every warehouse tree.'
                            : 'The locations are mirrored and Odoo places them outside every '
                                .'warehouse tree, so only Odoo can give them one.'),
                    'ar' => 'يُحسب في إجمالي مخزون هذه الشركة ويُستبعَد من كل رقم حسب المستودع، '
                        .'فتختلف الشاشتان بهذا المقدار بالضبط. '
                        .($unmirrored > 0
                            ? 'ويشير '.$unmirrored.' من الأرصدة إلى موقع غير منسوخ إطلاقاً، وهو ما '
                                .'تصلحه إعادة التشغيل عادةً؛ أما البقية فعند مواقع يضعها أودو خارج '
                                .'كل شجرة مستودعات.'
                            : 'والمواقع منسوخة ويضعها أودو خارج كل شجرة مستودعات، فلا يستطيع '
                                .'إعطاءها مستودعاً إلا أودو.'),
                ],
                [
                    'balances' => (int) $row->balances,
                    'locations' => (int) $row->locations,
                    'balances_at_unmirrored_locations' => $unmirrored,
                    'quantity' => (string) $row->quantity,
                    'examples' => $examples,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function warehousesWithoutStockLocation(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('warehouses')
            ->leftJoin('inventory_locations as l', function ($join): void {
                $join->on('l.odoo_id', '=', 't.lot_stock_odoo_id')
                    ->on('l.odoo_connection_id', '=', 't.odoo_connection_id');
            })
            ->where('t.active', true)
            ->whereNull('l.id')
            ->selectRaw('t.company_id, count(*) as warehouses, min(t.name) as example')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->warning(
                Finding::LOW,
                [
                    'en' => $row->warehouses.' warehouse'.((int) $row->warehouses === 1 ? '' : 's')
                        .' name a stock location this platform does not hold',
                    'ar' => $row->warehouses.' مستودعاً يسمّي موقع مخزون لا تحويه هذه المنصّة',
                ],
                [
                    'en' => 'The warehouse is mirrored and the location at the top of its tree is '
                        .'not, so stock under it is reached through the balances\' own location '
                        .'chain instead. Nothing is lost while that chain holds; this is reported '
                        .'because it is the step before stock stops being placed at all.',
                    'ar' => 'المستودع منسوخ وموقع رأس شجرته ليس كذلك، فيُبلَغ المخزون تحته عبر سلسلة '
                        .'مواقع الأرصدة نفسها بدلاً منه. ولا يُفقد شيء ما دامت تلك السلسلة قائمة؛ '
                        .'ويُعرض هذا لأنه الخطوة السابقة لتوقّف وضع المخزون أصلاً.',
                ],
                [
                    'warehouses' => (int) $row->warehouses,
                    'example' => (string) $row->example,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }
}
