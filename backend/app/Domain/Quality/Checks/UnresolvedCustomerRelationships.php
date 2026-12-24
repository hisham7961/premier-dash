<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;

/**
 * Documents whose customer this platform cannot name.
 *
 * Every order and invoice carries the Odoo id of its partner, and the partner itself is mirrored by
 * a different sync step. When the orders step has run and the partners step has not — or has run
 * and skipped one — the document is held with a customer id that resolves to nothing.
 *
 * The figures do not break: revenue is revenue whoever bought. What breaks is every figure *about
 * customers*, and in a specific way worth naming. A distinct count over an unresolvable id still
 * counts one customer, so `customer_count` is right while the name beside it is blank; grouping
 * revenue by customer produces a row headed with a number; and `new_vs_returning` cannot tell
 * whether two unresolvable ids are one business trading under two partners or two businesses.
 *
 * **The commercial partner is checked separately from the partner**, because they are different
 * questions: the partner is who the document was addressed to, and the commercial partner is the
 * company behind it. A branch resolving while its parent does not is how a customer total splits
 * into several, which is worse than one name being blank.
 */
final class UnresolvedCustomerRelationships extends MirrorCheck implements KeptForItsAccount
{
    public function key(): string
    {
        return 'unresolved_customer_relationships';
    }

    public function dataset(): string
    {
        return 'customers';
    }

    public function affectedMetrics(): array
    {
        return ['customer_count', 'revenue_per_customer', 'outstanding_balance'];
    }

    protected function label(): string
    {
        return 'Unresolved customer relationships';
    }

    protected function labelAr(): string
    {
        return 'علاقات عملاء غير محلولة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Run the partners step. The documents already hold the id, so the names appear '
                .'as soon as the partner is mirrored — nothing needs re-importing on the document '
                .'side.',
            'ar' => 'شغّل خطوة الشركاء. فالمستندات تحمل المعرّف أصلاً، وتظهر الأسماء فور نسخ الشريك — '
                .'ولا شيء يحتاج إعادة استيراد من جهة المستندات.',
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

        $findings = [];
        $clean = true;

        foreach ([
            ['sales_orders', 'partner_odoo_id', 'orders', 'الطلبات'],
            ['sales_orders', 'commercial_partner_odoo_id', 'orders', 'الطلبات'],
            ['invoices', 'partner_odoo_id', 'invoices', 'الفواتير'],
            ['invoices', 'commercial_partner_odoo_id', 'invoices', 'الفواتير'],
        ] as [$table, $column, $what, $whatAr]) {
            $rows = $scope->table($table)
                ->leftJoin('partners as p', function ($join) use ($column): void {
                    $join->on('p.odoo_id', '=', 't.'.$column)
                        ->on('p.odoo_connection_id', '=', 't.odoo_connection_id');
                })
                ->whereNotNull('t.'.$column)
                ->whereNull('t.removed_at')
                ->whereNull('p.id')
                ->selectRaw('t.company_id, count(*) as documents, count(distinct t.'.$column.') as customers')
                ->groupBy('t.company_id')
                ->get();

            foreach ($rows as $row) {
                $clean = false;
                $company = (int) $row->company_id;
                $connectionId = $scope->connectionOf($company);
                $commercial = $column === 'commercial_partner_odoo_id';

                $findings[] = $this->confirmed(
                    $commercial ? Finding::MEDIUM : Finding::LOW,
                    [
                        'en' => $row->documents.' '.$what.' point at '.$row->customers
                            .($commercial ? ' commercial partner' : ' customer')
                            .((int) $row->customers === 1 ? '' : 's').' the mirror does not hold',
                        'ar' => $row->documents.' من '.$whatAr.' تشير إلى '.$row->customers
                            .($commercial ? ' شريكاً تجارياً' : ' عميلاً').' لا تحويه المرآة',
                    ],
                    [
                        'en' => $commercial
                            ? 'The commercial partner is the company behind the document. Without '
                                .'it, a branch and its parent count as separate customers, which '
                                .'splits one customer\'s revenue across several rows.'
                            : 'The amounts are unaffected — revenue is revenue whoever bought — but '
                                .'these documents show a number where a customer name belongs, and '
                                .'a breakdown by customer has a row headed with an id.',
                        'ar' => $commercial
                            ? 'الشريك التجاري هو الشركة التي وراء المستند. وبدونه يُحتسب الفرع وأصله '
                                .'عميلين منفصلين، فينقسم إيراد عميل واحد على عدة صفوف.'
                            : 'المبالغ غير متأثرة — فالإيراد إيراد أيّاً كان المشتري — لكن هذه '
                                .'المستندات تعرض رقماً حيث ينبغي اسم عميل، وتفصيلٌ حسب العميل فيه صفّ '
                                .'معنون بمعرّف.',
                    ],
                    [
                        'table' => $table,
                        'column' => $column,
                        'documents' => (int) $row->documents,
                        'distinct_ids' => (int) $row->customers,
                    ],
                    $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $this->mirrorWrittenAt($scope->connectionIds()),
                );
            }
        }

        if ($clean) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every order and invoice in scope resolves to a mirrored customer, and '
                        .'to a mirrored commercial partner where it names one.',
                    'ar' => 'كل طلب وفاتورة ضمن النطاق يُحلّ إلى عميل منسوخ، وإلى شريك تجاري منسوخ '
                        .'حيث يسمّي واحداً.',
                ],
                [],
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        return $findings;
    }
}
