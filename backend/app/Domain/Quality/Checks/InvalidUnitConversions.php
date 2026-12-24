<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\InvoiceItem;
use Illuminate\Database\Query\Builder;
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
 *
 * ## Which lines count as a document
 *
 * Every mirrored line table that carries a unit and is summed as a quantity: sales order lines,
 * **invoice lines**, purchase order lines and stock moves. {@see self::LINE_TABLES} is that list and
 * all three legs read it, which is the whole reason it exists.
 *
 * Two of the three legs used to read `sales_order_items` alone. So a unit with no convertible
 * reference used only on invoices was not reported as in use, and a line measured outside its
 * product's group was reported on a sales order and not on the invoice raised from it — while
 * `invoiced_qty` and `returned_qty` sum `invoice_items.quantity` and ask `UnitBasis` the same
 * question about it. The condition was expressible there and nothing watched it; the owner reported
 * the gap against §13's P1 and this is its closure.
 */
final class InvalidUnitConversions extends MirrorCheck implements KeptForItsAccount
{
    private const EXAMPLES = 10;

    /**
     * The mirrored line tables that carry a unit and are summed as a quantity.
     *
     * In the order an owner meets them: a sale is quoted, invoiced, bought in and moved. Every leg
     * of this check reads this list rather than naming tables of its own, so a table added to the
     * mirror is watched by all three or by none, and never by one.
     */
    private const LINE_TABLES = [
        'sales_order_items',
        'invoice_items',
        'purchase_order_items',
        'inventory_movements',
    ];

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
        return [
            'qty_delivered', 'stock_quantity', 'purchase_qty_received', 'average_selling_price',
            // The invoice-line quantities, which ask `UnitBasis` the same question and were not
            // named here while this check did not look at `invoice_items`.
            'invoiced_qty', 'returned_qty',
        ];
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
            ->where(function ($outer) use ($scope): void {
                // In use on any of them. One `whereExists` per table rather than a union, because
                // the question is "is this unit used at all" and the first table that answers yes
                // ends it — PostgreSQL stops at the first matching row of each subquery.
                foreach (self::LINE_TABLES as $table) {
                    $outer->orWhereExists(function ($query) use ($scope, $table): void {
                        $query->selectRaw('1')
                            ->from($table.' as l')
                            ->whereColumn('l.uom_id', 'u.id')
                            ->whereIn('l.company_id', $scope->companyIds)
                            ->whereNull('l.removed_at');

                        self::narrowToLinesOfTheDocument($query, $table, 'l');
                    });
                }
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

        foreach (self::LINE_TABLES as $table) {
            [$noun, , $nounAr] = self::nouns($table);

            $query = $scope->table($table)
                ->whereNull('t.removed_at')
                ->whereNotNull('t.uom_odoo_id')
                ->whereNull('t.uom_id');

            self::narrowToLinesOfTheDocument($query, $table);

            $rows = $query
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
                        'ar' => $row->units.' وحدة مستعمَلة في سطور '.$nounAr.' غير منسوخة',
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
        $findings = [];

        foreach (self::LINE_TABLES as $table) {
            [, $lineNoun, , $lineNounAr] = self::nouns($table);

            $query = $scope->table($table)
                ->join('units_of_measure as lu', 'lu.id', '=', 't.uom_id')
                ->join('products as p', 'p.id', '=', 't.product_id')
                ->join('units_of_measure as pu', 'pu.id', '=', 'p.uom_id')
                ->whereNull('t.removed_at')
                ->whereNotNull('lu.unit_group')
                ->whereNotNull('pu.unit_group')
                ->whereColumn('lu.unit_group', '!=', 'pu.unit_group');

            self::narrowToLinesOfTheDocument($query, $table);

            $rows = $query
                ->selectRaw('t.company_id, count(*) as lines, count(distinct t.product_id) as products,
                    min(lu.name) as line_unit, min(pu.name) as product_unit')
                ->groupBy('t.company_id')
                ->get();

            foreach ($rows as $row) {
                $companyId = (int) $row->company_id;
                $connectionId = $scope->connectionOf($companyId);

                $findings[] = $this->confirmed(
                    Finding::HIGH,
                    [
                        'en' => $row->lines.' '.$lineNoun.((int) $row->lines === 1 ? '' : 's')
                            .' are measured in a unit their product cannot convert to',
                        'ar' => $row->lines.' '.$lineNounAr.' مقاسٌ بوحدة لا يستطيع منتجه التحويل إليها',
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
                        'table' => $table,
                        'lines' => (int) $row->lines,
                        'products' => (int) $row->products,
                        'example_line_unit' => (string) $row->line_unit,
                        'example_product_unit' => (string) $row->product_unit,
                    ],
                    $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                    $companyId, $scope->companyName($companyId), $verifiedAt,
                );
            }
        }

        return $findings;
    }

    /**
     * Rows of `invoice_items` that Odoo does not count as lines of the document, left out.
     *
     * `invoice_items` is built from `account.move.line` and an installation that has not had a full
     * synchronisation since the correction still holds the ledger's own rows in it. A cost posting
     * reported here as "a line measured in a unit its product cannot convert to" would be a second
     * finding about a row {@see NonCommercialInvoiceLines} already reports, with the same remedy,
     * and the one an owner acted on would be the wrong one. The other three tables hold only lines
     * of their document, so there is nothing to narrow.
     */
    private static function narrowToLinesOfTheDocument(Builder $query, string $table, string $alias = 't'): void
    {
        if ($table === 'invoice_items') {
            InvoiceItem::commercialLineCondition($query, $alias.'.display_type');
        }
    }

    /**
     * What to call a table's lines, in both languages: the document's name, then one line of it.
     *
     * A list and not a keyed array, deliberately. `mobile/test/data_quality_test.dart` reads every
     * quoted array key out of this directory and demands a name for it in both of the handset's
     * language tables, because a key that reaches an Arabic row with no Arabic name is the defect
     * that guard exists for. Keying these by table name would put four table names into a
     * reader-facing dictionary for something no reader can ever see, which is its own small
     * untruth. Four positions with a docblock cost less than that.
     *
     * The guard reads the source as text, so it cannot tell a key in the code from one written
     * inside a comment — the first draft of this very paragraph quoted the pattern it describes and
     * was caught by it. Say "quoted array key" here and not the thing itself.
     *
     * @return array{0: string, 1: string, 2: string, 3: string} the document in English, one line of
     *                                                           it in English, then both in Arabic
     */
    private static function nouns(string $table): array
    {
        if ($table === 'sales_order_items') {
            return ['sales order', 'order line', 'طلبات البيع', 'سطر طلب'];
        }

        if ($table === 'invoice_items') {
            return ['invoice', 'invoice line', 'الفواتير', 'سطر فاتورة'];
        }

        if ($table === 'purchase_order_items') {
            return ['purchase order', 'purchase line', 'طلبات الشراء', 'سطر طلب شراء'];
        }

        return ['stock move', 'stock move', 'حركات المخزون', 'حركة مخزون'];
    }
}
