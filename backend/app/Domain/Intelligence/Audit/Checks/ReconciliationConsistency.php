<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\AccountingEntryLine;
use Illuminate\Database\Query\Builder;

/**
 * Lines whose settlement flag and whose remaining balance tell different stories.
 *
 * Two contradictions, both of which make a receivables figure wrong without making it look
 * wrong:
 *
 * - **Settled, yet something is left.** A line marked reconciled with a residual still on it
 *   is counted as collected by anything reading the flag and as outstanding by anything
 *   reading the amount. Ageing reads the amount; a payment state reads the flag.
 * - **Matched, yet not marked.** A line carrying a full-reconcile identifier that is not
 *   flagged reconciled is the same disagreement the other way round.
 *
 * Neither can be produced by Odoo's own posting. Both are produced by a mirror that received
 * the payment and not the match, or the match and not the payment — which is to say, by a
 * sync that stopped halfway. The amount at issue is the residual, because that is the figure
 * a receivables total would be wrong by.
 */
final class ReconciliationConsistency extends CompanyCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'reconciliation_consistency';
    }

    public function title(): array
    {
        return self::said('Settlement flags agree with balances', 'اتساق التسوية مع الأرصدة');
    }

    public function method(): array
    {
        return self::said(
            'Posted receivable and payable lines in the period are read for two '
                .'contradictions: marked reconciled while a residual above 0.0005 remains, and '
                .'carrying a full-reconcile reference while not marked reconciled.',
            'تُقرأ سطور الذمم المدينة والدائنة المُرحَّلة في المدة بحثاً عن تناقضين: سطر '
                .'موسوم بالتسوية ولا يزال عليه متبقٍ يتجاوز 0.0005، وسطر يحمل مرجع تسوية كاملة '
                .'وهو غير موسوم بالتسوية.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the document in Odoo and compare its payment status with its amount due. If Odoo is consistent, run a full synchronisation of the journal lines and the reconciliations. If it is not, undo the reconciliation in Odoo and make it again.',
            'افتح المستند في أودو وقارن حالة السداد بالمبلغ المستحق. فإن كان أودو متسقاً فشغّل مزامنة كاملة لسطور القيود والتسويات. وإن لم يكن كذلك فألغِ التسوية في أودو ثم أعد إجراءها.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('reconciliations')) {
            return CheckResult::notChecked(self::said(
                'Reconciliations have never been synchronised, so settlement cannot be checked.',
                'لم تُزامَن التسويات قط، فلا يمكن فحص حالة السداد.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $lines = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->whereIn('l.account_type', [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE]);

        $examined = (clone $lines)->count();

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No receivable or payable line was posted in this period.',
                'لم يُرحَّل أي سطر ذمم مدينة أو دائنة في هذه الفترة.',
            ));
        }

        $settled = (clone $lines)
            ->where('l.reconciled', true)
            ->whereRaw('abs(l.amount_residual::numeric) > ?', [self::TOLERANCE]);
        $matched = (clone $lines)
            ->whereNotNull('l.full_reconcile_odoo_id')
            ->where('l.reconciled', false);

        $affected = (clone $settled)->count() + (clone $matched)->count();

        return (new Suspects($books))
            ->add('settled_with_a_balance', 'ledger_line', self::said(
                'This line is marked settled and still has a balance.',
                'هذا السطر موسوم بالتسوية ولا يزال عليه رصيد.',
            ), self::rows($settled), self::describe('marked settled with a residual'))
            ->add('matched_and_not_settled', 'ledger_line', self::said(
                'This line is fully matched and is not marked settled.',
                'هذا السطر مطابَق بالكامل وغير موسوم بالتسوية.',
            ), self::rows($matched), self::describe('matched but not marked settled'))
            ->result($examined, ['contradictory_lines' => $affected, 'lines_examined' => $examined]);
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('l.id as record_id, l.odoo_id, l.move_name as reference, l.date as on_date')
            ->selectRaw('l.amount_residual as amount, l.company_currency_code as currency')
            ->selectRaw('l.balance, l.invoice_id');
    }

    private static function describe(string $contradiction): \Closure
    {
        return static fn (object $row): array => [
            'residual' => (string) $row->amount,
            'contradiction' => $contradiction,
            'values' => [
                Fact::money('Amount of the line', 'مبلغ السطر', $row->balance, (string) $row->currency),
                Fact::money('Balance left on it', 'الرصيد المتبقي عليه', $row->amount, (string) $row->currency),
            ],
            'link' => Link::invoice($row->invoice_id),
        ];
    }
}
