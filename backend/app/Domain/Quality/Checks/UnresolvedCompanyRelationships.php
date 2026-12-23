<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Records whose company this platform cannot place — the isolation boundary, checked from the data.
 *
 * Company isolation is this platform's highest architectural priority (V3 §4–§8) and it rests on one
 * column: `company_id` on every mirrored row. The schema already does most of the work — on the
 * thirteen transactional tables that column is `NOT NULL`, so a document with no company cannot be
 * stored at all — which leaves this check two questions the schema cannot answer.
 *
 * ## Stock that belongs to nobody
 *
 * Four tables allow a null company, and for two of them that is the *correct* value: in Odoo a
 * product or a partner with no company is shared by every company, and the mirror keeps that. Stock
 * is different. A balance or a location with no company is in no company's scope, so its quantity
 * and value are in no total — the safe direction, since a row with no company cannot leak into
 * another company's figures, but a silent one. That is what this reports.
 *
 * ## A company that belongs to another connection
 *
 * This should be impossible. The mirror keys every row to a connection and every company to a
 * connection, and nothing writes a row across them. It is checked anyway, from the data rather than
 * from the constraints, because it is the single shape that could carry a figure across the
 * isolation boundary — and a boundary worth having is worth checking without being asked. Found, it
 * is critical and nothing less.
 */
final class UnresolvedCompanyRelationships extends MirrorCheck
{
    /**
     * Tables where a null company is a defect rather than Odoo's own "shared by every company".
     *
     * @var array<string, array{en: string, ar: string}>
     */
    private const MUST_HAVE_A_COMPANY = [
        'inventory_balances' => [
            'en' => 'stock on hand',
            'ar' => 'المخزون المتاح',
        ],
        'inventory_locations' => [
            'en' => 'stock locations',
            'ar' => 'مواقع المخزون',
        ],
    ];

    /**
     * Every table keyed to both a connection and a company, for the cross-connection check, with what
     * the pages call its records.
     */
    private const SCOPED = [
        'sales_orders' => ['en' => 'sales orders', 'ar' => 'طلبات البيع'],
        'sales_order_items' => ['en' => 'sales order lines', 'ar' => 'بنود طلبات البيع'],
        'invoices' => ['en' => 'invoices and bills', 'ar' => 'الفواتير وفواتير الموردين'],
        'invoice_items' => ['en' => 'invoice lines', 'ar' => 'بنود الفواتير'],
        'invoice_taxes' => ['en' => 'taxes of invoices', 'ar' => 'ضرائب الفواتير'],
        'payments' => ['en' => 'payments', 'ar' => 'المدفوعات'],
        'purchase_orders' => ['en' => 'purchase orders', 'ar' => 'أوامر الشراء'],
        'purchase_order_items' => ['en' => 'purchase order lines', 'ar' => 'بنود أوامر الشراء'],
        'inventory_balances' => ['en' => 'stock balances', 'ar' => 'أرصدة المخزون'],
        'inventory_movements' => ['en' => 'stock moves', 'ar' => 'حركات المخزون'],
        'accounting_entries' => ['en' => 'journal entries', 'ar' => 'قيود اليومية'],
        'accounting_entry_lines' => ['en' => 'lines of journal entries', 'ar' => 'بنود قيود اليومية'],
        'taxes' => ['en' => 'taxes', 'ar' => 'الضرائب'],
        'warehouses' => ['en' => 'warehouses', 'ar' => 'المستودعات'],
        'inventory_locations' => ['en' => 'stock locations', 'ar' => 'مواقع المخزون'],
        'partners' => ['en' => 'contacts', 'ar' => 'جهات الاتصال'],
        'products' => ['en' => 'products', 'ar' => 'المنتجات'],
    ];

    public function key(): string
    {
        return 'unresolved_company_relationships';
    }

    public function dataset(): string
    {
        return 'company isolation';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'stock_quantity', 'inventory_value'];
    }

    protected function label(): string
    {
        return 'Unresolved company relationships';
    }

    protected function labelAr(): string
    {
        return 'علاقات شركات غير محلولة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Run the companies step first, then re-import the records named: a row read '
                .'before its company was mirrored has nowhere to point. A row carrying another '
                .'connection\'s company is not a synchronisation problem and should be reported to '
                .'the maintainers — the mirror is not meant to be able to produce one, and no '
                .'re-import will clear it.',
            'ar' => 'شغّل خطوة الشركات أولاً، ثم أعد استيراد السجلات المذكورة: فالصفّ المقروء قبل '
                .'نسخ شركته لا موضع له ليشير إليه. أما الصفّ الذي يحمل شركة اتصال آخر فليس مشكلة '
                .'مزامنة وينبغي إبلاغ المشرفين به — فالمرآة ليست مصمَّمة لتنتج واحداً، ولن يزيله '
                .'أي استيراد.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $verifiedAt = $this->mirrorWrittenAt($connections);
        $findings = array_merge(
            $this->withoutACompany($scope, $connections, $verifiedAt),
            $this->acrossConnections($scope, $connections, $verifiedAt),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every record in the '.count(self::SCOPED).' company-keyed tables '
                        .'resolves to a company of its own connection, and no stock is held outside '
                        .'a company.',
                    'ar' => 'كل سجل في الجداول الـ'.count(self::SCOPED).' المفهرسة بالشركة يُحلّ إلى '
                        .'شركة من اتصاله نفسه، ولا مخزون محفوظ خارج شركة.',
                ],
                ['tables_checked' => count(self::SCOPED)],
                $verifiedAt,
            );
        }

        return $findings;
    }

    /**
     * @param  list<int>  $connections
     * @return list<Finding>
     */
    private function withoutACompany(QualityScope $scope, array $connections, ?string $verifiedAt): array
    {
        $findings = [];

        foreach (self::MUST_HAVE_A_COMPANY as $table => $what) {
            // Asked of the connection, not of the company scope: a row with no company is in no
            // company scope by definition, so a scoped query could never find one.
            $rows = DB::table($table.' as t')
                ->whereIn('t.odoo_connection_id', $connections)
                ->whereNull('t.company_id')
                ->selectRaw('t.odoo_connection_id, count(*) as records')
                ->groupBy('t.odoo_connection_id')
                ->get();

            foreach ($rows as $row) {
                $connectionId = (int) $row->odoo_connection_id;

                $findings[] = $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $row->records.' '.$what['en'].' record'
                            .((int) $row->records === 1 ? '' : 's').' have no company',
                        'ar' => $row->records.' سجلاً من '.$what['ar'].' بلا شركة',
                    ],
                    [
                        'en' => 'They are in the mirror and in nobody\'s scope, so every figure over '
                            .'this table is short by them. That is the safe direction — a row with '
                            .'no company cannot leak into another company\'s total — but it is '
                            .'silent, which is why it is reported here.',
                        'ar' => 'هي في المرآة وليست ضمن نطاق أحد، فكل رقم على هذا الجدول ناقص بها. '
                            .'وذلك الاتجاه الآمن — فالصفّ بلا شركة لا يمكن أن يتسرّب إلى إجمالي شركة '
                            .'أخرى — لكنه صامت، ولهذا يُعرض هنا.',
                    ],
                    ['table' => $table, 'records' => (int) $row->records, 'shape' => 'no_company'],
                    $connectionId, $scope->connectionName($connectionId), null, null, $verifiedAt,
                );
            }
        }

        return $findings;
    }

    /**
     * @param  list<int>  $connections
     * @return list<Finding>
     */
    private function acrossConnections(QualityScope $scope, array $connections, ?string $verifiedAt): array
    {
        $findings = [];

        foreach (self::SCOPED as $table => $what) {
            $rows = DB::table($table.' as t')
                ->join('companies as c', 'c.id', '=', 't.company_id')
                ->whereIn('t.odoo_connection_id', $connections)
                ->whereColumn('c.odoo_connection_id', '!=', 't.odoo_connection_id')
                ->selectRaw('t.odoo_connection_id, count(*) as records')
                ->groupBy('t.odoo_connection_id')
                ->get();

            foreach ($rows as $row) {
                $connectionId = (int) $row->odoo_connection_id;

                $findings[] = $this->confirmed(
                    Finding::CRITICAL,
                    [
                        'en' => 'Records that point at another connection\'s company, in '.$what['en'].': '.$row->records,
                        'ar' => 'سجلات تشير إلى شركة اتصال آخر، في '.$what['ar'].': '.$row->records,
                    ],
                    [
                        'en' => 'This should not be possible: the row is keyed to one connection and '
                            .'its company belongs to a different one. It is checked from the data '
                            .'rather than assumed from the constraints precisely because it is the '
                            .'one shape that could carry a figure across the isolation boundary.',
                        'ar' => 'لا ينبغي أن يكون هذا ممكناً: فالصفّ مفهرَس إلى اتصال وشركته تعود إلى '
                            .'آخر. ويُفحص من البيانات لا يُفترَض من القيود تحديداً لأنه الشكل الوحيد '
                            .'الذي قد يحمل رقماً عبر حدّ العزل.',
                    ],
                    ['table' => $table, 'records' => (int) $row->records, 'shape' => 'cross_connection'],
                    $connectionId, $scope->connectionName($connectionId), null, null, $verifiedAt,
                );
            }
        }

        return $findings;
    }
}
