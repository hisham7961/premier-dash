<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;

/**
 * The books against the bank's own record, which this platform does not hold.
 *
 * The check exists so that the gap is on the list every time. Leaving it out would let a reader take
 * a run without findings for a run in which the bank was compared.
 */
final class BankStatementAgreement extends CompanyCheck
{
    public function key(): string
    {
        return 'bank_statement_agreement';
    }

    public function title(): array
    {
        return self::said('Books agree with the bank statement', 'اتفاق الدفاتر مع كشف البنك');
    }

    public function method(): array
    {
        return self::said(
            'The movement on each bank account in the ledger would be compared with the lines of the bank\'s own statement. Statements are not copied from Odoo, so this comparison cannot be made here.',
            'تُقارَن حركة كل حساب بنكي في دفتر الأستاذ بسطور كشف الحساب الصادر عن البنك. ولا تُنسَخ كشوف الحساب من أودو، فلا يمكن إجراء هذه المقارنة هنا.',
        );
    }

    public function severity(): string
    {
        return Insight::URGENT;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Compare the closing balance of each bank account in Odoo with the bank\'s statement for the same day, and keep the signed comparison with the period.',
            'قارن الرصيد الختامي لكل حساب بنكي في أودو بكشف البنك لليوم نفسه، واحفظ المقارنة الموقَّعة مع مستندات الفترة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW_BANK_BALANCES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        return CheckResult::notChecked(self::said(
            'Bank statements are not copied from Odoo, so the books were not compared with what the bank recorded.',
            'لا تُنسَخ كشوف البنك من أودو، فلم تُقارَن الدفاتر بما سجّله البنك.',
        ), CheckResult::SOURCE_NOT_HELD);
    }
}
