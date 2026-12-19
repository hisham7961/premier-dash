<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Quantities that cannot be added together, and the units that is true of.
 *
 * A quantity is only a number once you know its unit. Odoo converts between two units when they
 * share a reference — a dozen and a unit, a kilogram and a gram — and refuses when they do not,
 * and this platform mirrors that refusal rather than adding litres to kilograms and calling the
 * result a quantity. `unit_group` on each mirrored unit names the set it converts inside, and a
 * figure asked across two groups answers `units_do_not_convert` instead of a number.
 *
 * Three things make a unit unusable, and all three are the source's shape rather than a mistake
 * this platform can fix:
 *
 * - **No group.** An Odoo 19 unit whose definition tree cannot be placed — no parent path and a
 *   parent of its own — converts to nothing, not even to itself.
 * - **No usable factor.** A unit with no size recorded against its reference, or a size of nought,
 *   cannot be multiplied by anything.
 * - **A unit on a line that was never mirrored.** The quantity is known and what it counts is not.
 *
 * And one that is a genuine inconsistency in the data: a line measured in a unit from a different
 * group than the product's own, which Odoo normally prevents and which a changed product unit can
 * leave behind. Summing those lines adds unlike things.
 *
 * Only units that documents actually use are reported. A catalogue of unused units with odd
 * definitions is not costing the owner a figure, and listing them would bury the ones that are.
 */
final class InvalidUnitConversions extends MirrorCheck
{
    private const EXAMPLES = 10;

    public function key(): string
    {
        return 'invalid_unit_conversions';
    }

    public function dataset(): string
    {
        return 'units of measure';
    }

    public function affectedMetrics(): array
    {
        return ['qty_delivered', 'stock_quantity', 'purchase_qty_received', 'average_selling_price'];
    }

    protected function label(): string
    {
        return 'Invalid unit conversions';
    }

    protected function labelAr(): string
    {
        return 'تحويلات وحدات غير صالحة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the units of measure step first: a unit used on a line but missing from '
                .'the mirror is usually a lane that has not caught up. A unit that is still without '
                .'a group or a factor afterwards is defined that way in Odoo, and only Odoo can '
                .'give it a reference. Until it has one, quantities in it are reported in their own '
                .'unit and never added to quantities in another.',
            'ar' => 'أعد تشغيل خطوة وحدات القياس أولاً: فالوحدة المستعمَلة في سطر والمفقودة من '
                .'المرآة هي عادةً مسارٌ لم يلحق بعد. أما الوحدة التي تبقى بعدها بلا مجموعة أو بلا '
                .'معامل فهي معرَّفة هكذا في أودو، ولا يستطيع إعطاءها مرجعاً إلا أودو. وإلى أن يكون '
                .'لها مرجع، تُعرض الكميات بها في وحدتها ولا تُجمع أبداً إلى كميات بوحدة أخرى.',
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
            $this->unusableUnits($scope, $verifiedAt),
            $this->unitsNotMirrored($scope, $verifiedAt),
            $this->linesAcrossGroups($scope, $verifiedAt),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every unit used on a document is mirrored, convertible inside a group, '
                        .'and in the same group as its product\'s own unit.',
                    'ar' => 'كل وحدة مستعمَلة في مستند منسوخةٌ وقابلةٌ للتحويل داخل مجموعة، وفي '
                        .'المجموعة نفسها لوحدة منتجها.',
                ],
                [],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /**
     * Units with no group or no usable factor, counted by how much of the owner's data uses them.
     *
     * @return list<Finding>
     */
    private function unusableUnits(QualityScope $scope, ?string $verifiedAt): array
    {
        $connections = $scope->connectionIds();

        $rows = DB::table('units_of_measure as u')
            ->whereIn('u.odoo_connection_id', $connections)
            ->whereNull('u.removed_at')
            ->where('u.active', true)
            ->where(function ($query): void {
                $query->whereNull('u.unit_group')
                    ->orWhereNull('u.factor_inv')
                    ->orWhere('u.factor_inv', '<=', 0);
            })
            ->whereExists(function ($query) use ($scope): void {
                $query->selectRaw('1')
                    ->from('sales_order_items as l')
                    ->whereColumn('l.uom_id', 'u.id')
                    ->whereIn('l.company_id', $scope->companyIds)
                    ->whereNull('l.removed_at');
            })
            ->select('u.id', 'u.odoo_connection_id', 'u.name', 'u.unit_group', 'u.factor_inv')
            ->orderBy('u.name')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $byConnection = [];

        foreach ($rows as $row) {
            $byConnection[(int) $row->odoo_connection_id][] = $row;
        }

        $findings = [];

        foreach ($byConnection as $connectionId => $units) {
            $examples = [];

            foreach (array_slice($units, 0, self::EXAMPLES) as $row) {
                $examples[] = [
                    'unit' => (string) $row->name,
                    'group' => $row->unit_group === null ? null : (string) $row->unit_group,
                    'reference_units_per_unit' => $row->factor_inv === null ? null : (string) $row->factor_inv,
                    'why' => $row->unit_group === null ? 'no_group' : 'no_factor',
                ];
            }

            $findings[] = $this->confirmed(
                Finding::MEDIUM,
                [
                    'en' => count($units).' unit'.(count($units) === 1 ? '' : 's')
                        .' in use cannot be converted',
                    'ar' => count($units).' وحدة قيد الاستعمال لا يمكن تحويلها',
                ],
                [
                    'en' => 'Documents are measured in them and nothing says what they are measured '
                        .'against, so a quantity in one of these units is reported on its own and '
                        .'never added to a quantity in another unit. Odoo defines them this way; '
                        .'this platform does not invent a reference for them.',
                    'ar' => 'تُقاس بها مستندات ولا شيء يقول إلامَ تُقاس، فتُعرض الكمية بإحدى هذه '
                        .'الوحدات وحدها ولا تُجمع أبداً إلى كمية بوحدة أخرى. هكذا يعرّفها أودو؛ ولا '
                        .'تخترع هذه المنصّة مرجعاً لها.',
                ],
                ['units' => count($units), 'examples' => $examples],
                $connectionId, $scope->connectionName($connectionId), null, null, $verifiedAt,
            );
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function unitsNotMirrored(QualityScope $scope, ?string $verifiedAt): array
    {
        $findings = [];

        foreach (['sales_order_items' => 'sales order', 'purchase_order_items' => 'purchase order',
            'inventory_movements' => 'stock move'] as $table => $noun) {
            $rows = $scope->table($table)
                ->whereNull('t.removed_at')
                ->whereNotNull('t.uom_odoo_id')
                ->whereNull('t.uom_id')
                ->selectRaw('t.company_id, count(*) as lines, count(distinct t.uom_odoo_id) as units')
                ->groupBy('t.company_id')
                ->get();

            foreach ($rows as $row) {
                $companyId = (int) $row->company_id;
                $connectionId = $scope->connectionOf($companyId);

                $findings[] = $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $row->units.' unit'.((int) $row->units === 1 ? '' : 's')
                            .' used on '.$noun.' lines are not mirrored',
                        'ar' => $row->units.' وحدة مستعمَلة في سطور '.($noun === 'sales order'
                            ? 'طلبات البيع' : ($noun === 'purchase order' ? 'طلبات الشراء' : 'حركات المخزون'))
                            .' غير منسوخة',
                    ],
                    [
                        'en' => 'The quantity on '.$row->lines.' line'.((int) $row->lines === 1 ? '' : 's')
                            .' is known and what it counts is not, so those quantities are left out '
                            .'of any total that would have to convert them.',
                        'ar' => 'الكمية في '.$row->lines.' سطر معروفة وما تعدّه ليس كذلك، فتُستبعَد '
                            .'تلك الكميات من أي إجمالي يستلزم تحويلها.',
                    ],
                    ['table' => $table, 'lines' => (int) $row->lines, 'units' => (int) $row->units],
                    $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                    $companyId, $scope->companyName($companyId), $verifiedAt,
                );
            }
        }

        return $findings;
    }

    /**
     * Lines measured in a unit from a different group than the product's own.
     *
     * @return list<Finding>
     */
    private function linesAcrossGroups(QualityScope $scope, ?string $verifiedAt): array
    {
        $rows = $scope->table('sales_order_items')
            ->join('units_of_measure as lu', 'lu.id', '=', 't.uom_id')
            ->join('products as p', 'p.id', '=', 't.product_id')
            ->join('units_of_measure as pu', 'pu.id', '=', 'p.uom_id')
            ->whereNull('t.removed_at')
            ->whereNotNull('lu.unit_group')
            ->whereNotNull('pu.unit_group')
            ->whereColumn('lu.unit_group', '!=', 'pu.unit_group')
            ->selectRaw('t.company_id, count(*) as lines, count(distinct t.product_id) as products,
                min(lu.name) as line_unit, min(pu.name) as product_unit')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->confirmed(
                Finding::HIGH,
                [
                    'en' => $row->lines.' order line'.((int) $row->lines === 1 ? '' : 's')
                        .' are measured in a unit their product cannot convert to',
                    'ar' => $row->lines.' سطر طلب مقاسٌ بوحدة لا يستطيع منتجه التحويل إليها',
                ],
                [
                    'en' => 'The line and its product belong to different conversion groups, so a '
                        .'quantity summed over them adds unlike things. Odoo normally prevents this; '
                        .'a product whose unit was changed after the line was written can leave it '
                        .'behind. The quantity figure refuses rather than adding them.',
                    'ar' => 'ينتمي السطر ومنتجه إلى مجموعتَي تحويل مختلفتين، فالكمية المجموعة عليهما '
                        .'تضمّ أشياء غير متجانسة. ويمنع أودو هذا عادةً؛ وقد يخلّفه منتجٌ غُيّرت وحدته '
                        .'بعد كتابة السطر. ويرفض رقم الكمية بدل أن يجمعها.',
                ],
                [
                    'lines' => (int) $row->lines,
                    'products' => (int) $row->products,
                    'example_line_unit' => (string) $row->line_unit,
                    'example_product_unit' => (string) $row->product_unit,
                ],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId), $verifiedAt,
            );
        }

        return $findings;
    }
}
