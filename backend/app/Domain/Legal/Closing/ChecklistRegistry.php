<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * Every declared step of a close, per scope — V4 §12 R12.3.
 *
 * `ids()` and `get()`, following the registry shape `MetricRegistry` (in `Domain\Intelligence`)
 * established and `QualityRegistry` (in `Domain\Quality`) repeated: a closed, code-declared set that
 * a screen can enumerate and a test can hold against the database.
 *
 * ## What is and is not on this list
 *
 * Each item is something a person can *do and evidence* before a period closes. Nothing here is a
 * figure this platform computes — a check that the ledger balances is a `LedgerCheck`, not a
 * checklist item, and conflating the two would let a green computation stand in for a person having
 * looked at a bank statement. R12.4's reconciliation outcomes arrive beside the checklist in
 * {@see ClosingReadiness}, as their own section, for exactly that reason.
 *
 * ## The annual list is the quarterly list plus four, and the quarterly is the monthly plus two
 *
 * Declared by listing the scopes on each item rather than by three separate arrays, because three
 * arrays drift: an item corrected in the monthly list and not in the annual one is the failure mode,
 * and it shows up as a close that asks for different evidence in December than in November.
 *
 * ## Why so few, and why they are the ones they are
 *
 * This list is what the mirror and the owner's §12 together support today. Items that would need
 * data Premier does not hold are deliberately absent rather than present-and-unverifiable. The
 * monthly item on the bank asks that a person has done the reconciliation *in the accounting source*.
 * Whether the books then agree with the statements entered there is a figure, so a check of the
 * financial audit answers it, and only for an Odoo account that keeps statements at all. The item names
 * that check, and cannot be recorded while something it found stands open.
 */
final class ChecklistRegistry
{
    /**
     * The declared set.
     *
     * Built per call rather than held in a static, matching `MetricRegistry`: the strings are
     * literals and the cost is a few array writes, while a cached static would survive a locale
     * change in a long-running worker.
     *
     * @return array<string, ChecklistItem>
     */
    public static function all(): array
    {
        $monthly = ClosingScope::ALL;
        $quarterly = [ClosingScope::QUARTER, ClosingScope::YEAR];
        $annual = [ClosingScope::YEAR];

        $items = [
            new ChecklistItem(
                key: 'bank_and_cash_reconciled',
                label: 'Bank and cash accounts are reconciled',
                labelAr: 'تسوية حسابات البنك والنقد',
                evidence: 'Each account reconciled in Odoo, and its closing balance checked against the statement the bank issued.',
                evidenceAr: 'كل حساب تمت تسويته في أودو، وقُورن رصيد إقفاله بالكشف الذي أصدره البنك.',
                responsibility: Permissions::FINANCE_VIEW_BANK_BALANCES,
                blocking: true,
                scopes: $monthly,
                check: 'bank_statement_agreement',
                evidenceOfOwnBooks: 'The balance of each account in these entries, checked against the statement the bank issued.',
                evidenceOfOwnBooksAr: 'رصيد كل حساب في هذه القيود، مقارَناً بالكشف الذي أصدره البنك.',
            ),
            new ChecklistItem(
                key: 'supplier_documents_entered',
                label: 'Supplier bills and credit notes are entered',
                labelAr: 'إدخال فواتير المورّدين وإشعاراتهم الدائنة',
                evidence: 'Every one dated in the period, posted and not left in draft.',
                evidenceAr: 'كل ما يحمل تاريخاً داخل الفترة، مُرحَّلاً وليس مسوّدة.',
                responsibility: Permissions::FINANCE_VIEW_PAYABLES,
                blocking: true,
                scopes: $monthly,
                evidenceOfOwnBooks: 'Every one dated in the period, booked in these entries.',
                evidenceOfOwnBooksAr: 'كل ما يحمل تاريخاً داخل الفترة، مُثبَتاً في هذه القيود.',
            ),
            new ChecklistItem(
                key: 'customer_documents_issued',
                label: 'Customer invoices and credit notes are issued',
                labelAr: 'إصدار فواتير العملاء وإشعاراتهم الدائنة',
                evidence: 'Every one dated in the period, posted and not left in draft.',
                evidenceAr: 'كل ما يحمل تاريخاً داخل الفترة، مُرحَّلاً وليس مسوّدة.',
                responsibility: Permissions::FINANCE_VIEW_RECEIVABLES,
                blocking: true,
                scopes: $monthly,
                evidenceOfOwnBooks: 'Every one dated in the period, booked in these entries.',
                evidenceOfOwnBooksAr: 'كل ما يحمل تاريخاً داخل الفترة، مُثبَتاً في هذه القيود.',
            ),
            new ChecklistItem(
                key: 'tax_lines_reviewed',
                label: 'The tax on the period\'s documents is reviewed',
                labelAr: 'مراجعة الضريبة على مستندات الفترة',
                evidence: 'The tax recorded on each document, read against the document that carries it.',
                evidenceAr: 'الضريبة المسجَّلة على كل مستند، مقروءة مع المستند الذي يحملها.',
                responsibility: Permissions::FINANCE_VIEW_TAX,
                blocking: true,
                scopes: $monthly,
                evidenceOfOwnBooks: 'The tax on each document, read on the document itself. An entry here does not carry it.',
                evidenceOfOwnBooksAr: 'الضريبة على كل مستند، مقروءة من المستند نفسه. فالقيد هنا لا يحملها.',
            ),
            new ChecklistItem(
                key: 'exchange_rates_recorded',
                label: 'Exchange rates for the period are recorded',
                labelAr: 'تسجيل أسعار صرف الفترة',
                evidence: 'One for every currency the period\'s documents use. Without it, an amount in that currency has no figure here.',
                evidenceAr: 'سعر لكل عملة وردت في مستندات الفترة. وبدونه لا يظهر هنا رقم لأي مبلغ بتلك العملة.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'unposted_documents_cleared',
                label: 'Nothing dated in the period is still unposted',
                labelAr: 'لا مستند بتاريخ الفترة بقي غير مُرحَّل',
                evidence: 'Each draft posted, or carried forward with a reason.',
                evidenceAr: 'كل مسوّدة رُحِّلت، أو نُقلت إلى الفترة التالية مع ذكر السبب.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $monthly,
                evidenceOfOwnBooks: 'Every file of entries accepted or set aside, and nothing left to be booked.',
                evidenceOfOwnBooksAr: 'كل ملف قيود قُبل أو استُبعد، ولم يبقَ ما لم يُقيَّد.',
            ),

            new ChecklistItem(
                key: 'tax_working_paper_prepared',
                label: 'The tax working paper is prepared',
                labelAr: 'إعداد ورقة العمل الضريبية',
                evidence: 'For each line: the records behind it, the rate recorded, the currency it is in and the exchange rate used.',
                evidenceAr: 'لكل بند: السجلات التي بُني عليها، والنسبة المسجَّلة، وعملته، وسعر الصرف المستخدم.',
                responsibility: Permissions::FINANCE_VIEW_TAX,
                blocking: true,
                scopes: $quarterly,
            ),
            new ChecklistItem(
                key: 'intercompany_balances_agreed',
                label: 'Balances with sister companies are agreed',
                labelAr: 'مطابقة الأرصدة مع الشركات الشقيقة',
                evidence: 'Each balance agreed with that company\'s own books. Books in separate Odoo accounts are not combined here.',
                evidenceAr: 'كل رصيد تمت مطابقته مع دفاتر تلك الشركة. ولا تُجمع هنا دفاتر حسابات أودو المستقلة.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: false,
                scopes: $quarterly,
                evidenceOfOwnBooks: 'Each balance agreed with that company\'s own books.',
                evidenceOfOwnBooksAr: 'كل رصيد تمت مطابقته مع دفاتر تلك الشركة.',
            ),

            new ChecklistItem(
                key: 'stock_count_recorded',
                label: 'The year-end stock count is recorded',
                labelAr: 'تسجيل جرد المخزون في نهاية السنة',
                evidence: 'The count sheets, and the adjustments posted from them.',
                evidenceAr: 'كشوف الجرد، والتسويات التي رُحِّلت بناءً عليها.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $annual,
            ),
            new ChecklistItem(
                key: 'fixed_assets_agreed',
                label: 'The asset register agrees with the ledger',
                labelAr: 'مطابقة سجل الأصول مع دفتر الأستاذ',
                evidence: 'The register, what was bought and disposed of in the year, and the depreciation posted. The register is not read from Odoo.',
                evidenceAr: 'السجل، وما اشتُري واستُبعد خلال السنة، والإهلاك المُرحَّل. لا يُقرأ هذا السجل من أودو.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $annual,
                evidenceOfOwnBooks: 'The register, what was bought and disposed of in the year, and the depreciation booked. The register is not kept here.',
                evidenceOfOwnBooksAr: 'السجل، وما اشتُري واستُبعد خلال السنة، والإهلاك المُقيَّد. لا يُحفظ هذا السجل هنا.',
            ),
            new ChecklistItem(
                key: 'accruals_and_prepayments_reviewed',
                label: 'Accruals and prepayments are reviewed',
                labelAr: 'مراجعة المستحقات والمصروفات المدفوعة مقدماً',
                evidence: 'The schedule behind each one carried at the year end.',
                evidenceAr: 'الجدول الذي يفسّر كل رصيد منها في نهاية السنة.',
                responsibility: Permissions::FINANCE_VIEW_EXPENSES,
                blocking: true,
                scopes: $annual,
            ),
            new ChecklistItem(
                key: 'related_parties_declared',
                label: 'Related parties are declared',
                labelAr: 'الإفصاح عن الأطراف ذات العلاقة',
                evidence: 'Each relationship somebody has recorded, with the transactions in the year. A similar name is not a relationship.',
                evidenceAr: 'كل علاقة سجّلها أحد المسؤولين، مع معاملات السنة. تشابه الأسماء ليس علاقة.',
                responsibility: Permissions::LEGAL_MANAGE_ENTITIES,
                blocking: false,
                scopes: $annual,
            ),
        ];

        $keyed = [];

        foreach ($items as $item) {
            $keyed[$item->key] = $item;
        }

        return $keyed;
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $key): ?ChecklistItem
    {
        return self::all()[$key] ?? null;
    }

    /**
     * The items a close of this scope asks for, in declaration order.
     *
     * Order is the registry's, not alphabetical: a close is worked through roughly in this
     * sequence, and a list sorted by key would put the stock count before the invoices.
     *
     * @return array<string, ChecklistItem>
     */
    public static function forScope(string $scope): array
    {
        return array_filter(self::all(), static fn (ChecklistItem $i): bool => $i->appliesTo($scope));
    }

    /**
     * May this person record that item complete?
     *
     * The item's own permission, which is the figure's permission wherever the item is about a
     * figure — the bank item costs what a bank balance costs elsewhere, the tax item what tax costs.
     * A close must not be a cheaper address for a disclosure that is gated on another screen, which
     * is §2's rule against a parallel system applied to a checklist.
     */
    public static function mayComplete(User $actor, ChecklistItem $item): bool
    {
        // Whoever may not see the amounts of a step cannot say it was done, and an amount of tax takes
        // a permission more than the part of finance it is in.
        return $actor->actsAsOwner() || $actor->mayReadFiguresOf($item->responsibility);
    }

    /**
     * May this person read what that ledger check found?
     *
     * All of it takes the permission to see financial figures. A check that asks about the same thing
     * as a step takes what the step takes as well, for the same reason: what a bank account holds costs
     * no less in a finding than on the page of bank balances.
     */
    public static function mayReadCheck(User $reader, string $check): bool
    {
        $about = array_filter(self::all(), static fn (ChecklistItem $item): bool => $item->check === $check);

        return $reader->hasPermission(Permissions::FINANCE_VIEW)
            && array_filter($about, static fn (ChecklistItem $item): bool => ! self::mayComplete($reader, $item)) === [];
    }
}
