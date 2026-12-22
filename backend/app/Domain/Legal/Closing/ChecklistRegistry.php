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
 * data Premier does not hold are deliberately absent rather than present-and-unverifiable: there is
 * no bank-statement item that claims to compare a statement balance, because `account.bank.statement`
 * is not a synced Odoo model and no statement data exists in the mirror at all — what the monthly
 * item asks for instead is that a person has done the reconciliation *in the accounting source*,
 * which is the honest thing a close can record. The §12 matrix records the same constraint as an
 * external prerequisite.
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
                label: 'Bank and cash accounts reconciled in the accounting source',
                labelAr: 'تسوية حسابات البنك والنقد في مصدر المحاسبة',
                evidence: 'The reconciliation as the accounting source records it. Premier mirrors no bank '
                    .'statement, so it cannot confirm a statement balance and does not claim to.',
                evidenceAr: 'التسوية كما يسجّلها مصدر المحاسبة. لا تنسخ بريمير أي كشف بنكي، فهي لا تستطيع '
                    .'تأكيد رصيد الكشف ولا تدّعي ذلك.',
                responsibility: Permissions::FINANCE_VIEW_BANK_BALANCES,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'supplier_documents_entered',
                label: 'Supplier invoices and credit notes for the period are entered',
                labelAr: 'إدخال فواتير المورّدين وإشعارات الدائن للفترة',
                evidence: 'The supplier documents dated in the period, posted rather than draft.',
                evidenceAr: 'مستندات المورّدين المؤرَّخة داخل الفترة، مُرحَّلة لا مسوّدة.',
                responsibility: Permissions::FINANCE_VIEW_PAYABLES,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'customer_documents_issued',
                label: 'Customer invoices and credit notes for the period are issued',
                labelAr: 'إصدار فواتير العملاء وإشعارات الدائن للفترة',
                evidence: 'The customer documents dated in the period, posted rather than draft.',
                evidenceAr: 'مستندات العملاء المؤرَّخة داخل الفترة، مُرحَّلة لا مسوّدة.',
                responsibility: Permissions::FINANCE_VIEW_RECEIVABLES,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'tax_lines_reviewed',
                label: 'Tax recorded on the period\'s documents has been reviewed',
                labelAr: 'مراجعة الضريبة المسجَّلة على مستندات الفترة',
                evidence: 'The recorded tax lines, read against the documents that carry them. This is the '
                    .'recorded side only; the modelled statutory figure is a separate reading and the two '
                    .'are never netted.',
                evidenceAr: 'بنود الضريبة المسجَّلة مقروءةً مقابل المستندات الحاملة لها. هذا الجانب المسجَّل '
                    .'وحده؛ أما الرقم النظامي المُنمذَج فقراءة منفصلة ولا يُقاصّ أحدهما بالآخر.',
                responsibility: Permissions::FINANCE_VIEW_TAX,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'exchange_rates_recorded',
                label: 'Exchange rates covering the period are recorded',
                labelAr: 'تسجيل أسعار الصرف المغطّية للفترة',
                evidence: 'A rate for every currency the period\'s documents are denominated in. A missing '
                    .'rate makes a converted figure unavailable rather than wrong.',
                evidenceAr: 'سعر لكل عملة حُرِّرت بها مستندات الفترة. غياب السعر يجعل الرقم المحوَّل غير '
                    .'متاح بدل أن يكون خاطئاً.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $monthly,
            ),
            new ChecklistItem(
                key: 'unposted_documents_cleared',
                label: 'No document dated in the period is still unposted',
                labelAr: 'لا مستند مؤرَّخ داخل الفترة ما زال غير مُرحَّل',
                evidence: 'The draft documents dated in the period, each posted or deliberately carried '
                    .'forward with a reason.',
                evidenceAr: 'المستندات المسوّدة المؤرَّخة داخل الفترة، كلٌّ منها مُرحَّل أو مُرحَّل إلى '
                    .'الفترة التالية بقرار مُعلَّل.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $monthly,
            ),

            new ChecklistItem(
                key: 'tax_working_paper_prepared',
                label: 'The period\'s tax working paper is prepared',
                labelAr: 'إعداد ورقة العمل الضريبية للفترة',
                evidence: 'The working paper naming, per line, the records behind it, the rate recorded, the '
                    .'currency basis and the conversion rate used.',
                evidenceAr: 'ورقة العمل التي تسمّي لكل بند السجلات الواقعة خلفه والنسبة المسجَّلة وأساس '
                    .'العملة وسعر التحويل المستخدَم.',
                responsibility: Permissions::FINANCE_VIEW_TAX,
                blocking: true,
                scopes: $quarterly,
            ),
            new ChecklistItem(
                key: 'intercompany_balances_agreed',
                label: 'Balances with companies under the same ownership are agreed',
                labelAr: 'مطابقة الأرصدة مع الشركات تحت الملكية نفسها',
                evidence: 'Each counterparty balance agreed with that company\'s own books. Premier does not '
                    .'consolidate across independent Odoo connections and this item does not ask it to.',
                evidenceAr: 'مطابقة كل رصيد طرف مقابل مع دفاتر تلك الشركة. لا تُوحِّد بريمير الأرقام عبر '
                    .'اتصالات أودو المستقلة، وهذا البند لا يطلب ذلك.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: false,
                scopes: $quarterly,
            ),

            new ChecklistItem(
                key: 'stock_count_recorded',
                label: 'A physical stock count for the year end is recorded',
                labelAr: 'تسجيل الجرد الفعلي للمخزون في نهاية السنة',
                evidence: 'The count sheets and the adjustments posted from them.',
                evidenceAr: 'كشوف الجرد والتسويات المُرحَّلة عنها.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $annual,
            ),
            new ChecklistItem(
                key: 'fixed_assets_agreed',
                label: 'The fixed asset register agrees with the ledger',
                labelAr: 'مطابقة سجل الأصول الثابتة مع الأستاذ',
                evidence: 'The register, the additions and disposals in the year, and the depreciation '
                    .'posted. Premier mirrors no asset register and states no figure for one.',
                evidenceAr: 'السجل والإضافات والاستبعادات خلال السنة والإهلاك المُرحَّل. لا تنسخ بريمير سجل '
                    .'أصول ولا تذكر رقماً عنه.',
                responsibility: Permissions::FINANCE_VIEW,
                blocking: true,
                scopes: $annual,
            ),
            new ChecklistItem(
                key: 'accruals_and_prepayments_reviewed',
                label: 'Accruals and prepayments are reviewed',
                labelAr: 'مراجعة المستحقات والمدفوعات المقدَّمة',
                evidence: 'The schedule behind each accrual and prepayment carried at the year end.',
                evidenceAr: 'الجدول الواقع خلف كل مستحق ومدفوع مقدَّم مُرحَّل في نهاية السنة.',
                responsibility: Permissions::FINANCE_VIEW_EXPENSES,
                blocking: true,
                scopes: $annual,
            ),
            new ChecklistItem(
                key: 'related_parties_declared',
                label: 'Related parties and transactions with them are declared',
                labelAr: 'الإفصاح عن الأطراف ذات العلاقة والمعاملات معها',
                evidence: 'The declared relationship records. A relationship is never inferred from a '
                    .'similar name or a matching identifier.',
                evidenceAr: 'سجلات العلاقة المُعلَنة. ولا تُستنتج العلاقة أبداً من تشابه اسم أو تطابق مُعرِّف.',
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
        return $actor->is_owner || $actor->hasPermission($item->responsibility);
    }
}
