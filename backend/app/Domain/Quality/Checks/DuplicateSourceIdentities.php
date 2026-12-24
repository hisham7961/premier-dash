<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * The same business identity carried by more than one Odoo record.
 *
 * Note what this check is *not* about. Two mirror rows for one Odoo record cannot exist: every
 * mirrored table is unique on `(odoo_connection_id, odoo_id)`, so the database refuses the second
 * one. And a record on one connection is never the same record as the one with the same number on
 * another — V3 §58 forbids merging on overlapping Odoo IDs, and the mirror keys both so it cannot.
 *
 * What remains is the duplication Odoo itself holds: one catalogue with the same part number on two
 * products, one address book with the same customer entered twice, two warehouses sharing a code.
 * The platform will not merge them, because merging two records that only *look* alike is how a
 * figure silently becomes someone else's. So it reports them instead, and names what reading them
 * as two costs:
 *
 * - **Two products, one part number.** Sales, stock and margin by product split across both rows;
 *   a reorder point computed from half the demand reorders half the stock.
 * - **Two customers, one name.** Customer counts, retention, cohorts and receivables ageing read
 *   two accounts where the owner sees one relationship. Only top-level accounts are compared: two
 *   contacts of the same name under different companies are two different people, and reporting
 *   those would bury the duplicates that matter.
 * - **Two warehouses, one code.** Stock by location answers twice for the same shelf.
 *
 * Only Odoo can resolve these, and only by merging at the source. The check offers no retry,
 * because no re-import changes the answer.
 */
final class DuplicateSourceIdentities extends MirrorCheck implements KeptForItsAccount
{
    /** Report at most this many examples of each kind; the rest are counted. */
    private const EXAMPLES = 5;

    public function key(): string
    {
        return 'duplicate_source_identities';
    }

    public function dataset(): string
    {
        return 'products, customers and warehouses';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'customer_count', 'revenue_per_customer', 'stock_quantity'];
    }

    protected function label(): string
    {
        return 'Duplicate source identities';
    }

    protected function labelAr(): string
    {
        return 'هويات مصدرية مكرَّرة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Merge the duplicates in Odoo, where the history of both records can be kept. '
                .'This platform will not merge them for you: two records that only look alike are '
                .'not evidence that they are one, and combining them here would move figures '
                .'between accounts the source still keeps apart.',
            'ar' => 'ادمج المكرَّرات في أودو، حيث يمكن الاحتفاظ بتاريخ السجلّين معاً. ولن تدمجها هذه '
                .'المنصّة نيابةً عنك: فسجلّان متشابهان في الظاهر ليسا دليلاً على أنهما واحد، ودمجهما '
                .'هنا ينقل أرقاماً بين حسابات ما زال المصدر يفصل بينها.',
        ];
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $findings = array_merge(
            $this->duplicates(
                $scope, $connections, 'products', 'default_code', Finding::MEDIUM,
                ['en' => 'products share a part number', 'ar' => 'منتجات تتشارك رقم صنف'],
                [
                    'en' => 'Sales, stock and margin by product split across both rows, and a '
                        .'reorder point computed from half the demand reorders half the stock.',
                    'ar' => 'تنقسم المبيعات والمخزون والهامش حسب المنتج بين الصفّين، ونقطة إعادة '
                        .'الطلب المحسوبة من نصف الطلب تعيد طلب نصف المخزون.',
                ],
            ),
            $this->duplicates(
                $scope, $connections, 'partners', 'name', Finding::LOW,
                ['en' => 'customers share a name', 'ar' => 'عملاء يتشاركون الاسم'],
                [
                    'en' => 'Customer counts, retention, cohorts and receivables ageing read two '
                        .'accounts where the owner sees one relationship. Shared names are also '
                        .'ordinary — two branches of one chain, a father and a son — so this is '
                        .'reported as something to look at, not as a defect.',
                    'ar' => 'تقرأ أعداد العملاء والاحتفاظ والأفواج وأعمار الذمم حسابين حيث يرى '
                        .'المالك علاقة واحدة. وتشارُك الأسماء أمر اعتيادي أيضاً — فرعان لسلسلة '
                        .'واحدة، أبٌ وابنه — ولذا يُعرض هذا للنظر فيه لا بوصفه خللاً.',
                ],
            ),
            $this->duplicates(
                $scope, $connections, 'warehouses', 'code', Finding::LOW,
                ['en' => 'warehouses share a code', 'ar' => 'مستودعات تتشارك الرمز'],
                [
                    'en' => 'Stock by location answers twice for what reads as one shelf.',
                    'ar' => 'يجيب المخزون حسب الموقع مرتين عمّا يُقرأ رفّاً واحداً.',
                ],
            ),
        );

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'No part number, customer name or warehouse code is carried by more '
                        .'than one record on any connection in scope.',
                    'ar' => 'لا يحمل أكثرُ من سجل رقمَ صنف أو اسمَ عميل أو رمزَ مستودع على أي اتصال '
                        .'ضمن النطاق.',
                ],
                ['tables_checked' => 3],
                $this->mirrorWrittenAt($connections),
            );
        }

        return $findings;
    }

    /**
     * @param  list<int>  $connections
     * @param  array{en: string, ar: string}  $what
     * @param  array{en: string, ar: string}  $costs
     * @return list<Finding>
     */
    private function duplicates(
        QualityScope $scope,
        array $connections,
        string $table,
        string $column,
        string $severity,
        array $what,
        array $costs,
    ): array {
        $groups = DB::table($table.' as t')
            ->whereIn('t.odoo_connection_id', $connections)
            ->whereNotNull('t.'.$column)
            ->where('t.'.$column, '!=', '')
            ->where('t.active', true)
            ->when($table !== 'warehouses', fn ($query) => $query->whereNull('t.removed_at'))
            ->when($table === 'partners', fn ($query) => $query->whereNull('t.parent_odoo_id'))
            ->selectRaw('t.odoo_connection_id, lower(trim(t.'.$column.')) as identity,
                count(*) as records, min(t.odoo_id) as first_odoo_id, max(t.odoo_id) as last_odoo_id')
            ->groupBy('t.odoo_connection_id')
            ->groupByRaw('lower(trim(t.'.$column.'))')
            ->havingRaw('count(*) > 1')
            ->orderByRaw('count(*) desc')
            ->get();

        if ($groups->isEmpty()) {
            return [];
        }

        $byConnection = [];

        foreach ($groups as $row) {
            $byConnection[(int) $row->odoo_connection_id][] = $row;
        }

        $findings = [];

        foreach ($byConnection as $connectionId => $rows) {
            $extra = 0;

            foreach ($rows as $row) {
                $extra += (int) $row->records - 1;
            }

            $examples = [];

            foreach (array_slice($rows, 0, self::EXAMPLES) as $row) {
                $examples[] = [
                    'identity' => (string) $row->identity,
                    'records' => (int) $row->records,
                    'odoo_ids' => [(int) $row->first_odoo_id, (int) $row->last_odoo_id],
                ];
            }

            $findings[] = $this->warning(
                $severity,
                [
                    'en' => count($rows).' '.$what['en'].' with '.($extra === 1 ? 'another record'
                        : $extra.' other records'),
                    'ar' => count($rows).' '.$what['ar'].' مع '.$extra.' سجلاً آخر',
                ],
                [
                    'en' => $costs['en'].' This platform keeps them apart, because two records that '
                        .'look alike are not evidence that they are one.',
                    'ar' => $costs['ar'].' وتبقيها هذه المنصّة منفصلة، فسجلّان متشابهان في الظاهر '
                        .'ليسا دليلاً على أنهما واحد.',
                ],
                [
                    'table' => $table,
                    'identified_by' => $column,
                    'duplicated_identities' => count($rows),
                    'extra_records' => $extra,
                    'examples' => $examples,
                ],
                $connectionId, $scope->connectionName($connectionId), null, null,
                $this->mirrorWrittenAt($connections),
            )->naming($column !== 'name' ? [] : array_map(
                // Two records under one name: the name is all there is to know them by.
                static fn (array $one): array => ['kind' => 'customer', 'id' => $one['identity'], 'name' => $one['identity']],
                $examples,
            ));
        }

        return $findings;
    }
}
