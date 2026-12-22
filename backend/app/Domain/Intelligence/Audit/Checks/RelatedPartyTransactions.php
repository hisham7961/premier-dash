<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\RelatedParties;
use App\Domain\Intelligence\Audit\RelatedParty;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Query\Builder;

/**
 * Business done with people and companies recorded as related.
 *
 * A transaction is listed because somebody recorded the relationship, and the relationship they
 * recorded is shown beside it. Whether the price was fair, or a disclosure was due, is not a
 * question the ledger can answer.
 */
final class RelatedPartyTransactions extends CompanyCheck
{
    public function __construct(private readonly RelatedParties $register) {}

    public function key(): string
    {
        return 'related_party_transactions';
    }

    public function title(): array
    {
        return self::said('Transactions with related parties', 'المعاملات مع الأطراف ذات العلاقة');
    }

    public function method(): array
    {
        return self::said(
            'Posted sales, purchases and payments of the period are listed where the customer or supplier is on the company\'s record of related parties on that date, matched through the contact chosen there or by registration number. The relationship shown is the one recorded. Nobody is taken to be related because of a name, an address or a shared account.',
            'تُسرَد المبيعات والمشتريات والمدفوعات المُرحَّلة في الفترة حيث يكون العميل أو المورّد مسجَّلاً طرفاً ذا علاقة بالشركة في ذلك التاريخ، والمطابقة بجهة الاتصال المختارة في السجل أو برقم التسجيل. والعلاقة المعروضة هي المسجَّلة. ولا يُعَدّ أحد ذا علاقة بسبب اسم أو عنوان أو حساب مشترك.',
        );
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Keep with each transaction the contract and how its price was set. If somebody is missing from this list or should not be on it, correct the record of related parties.',
            'احفظ مع كل معاملة عقدها وكيف حُدِّد سعرها. وإن غاب أحد عن هذه القائمة أو ورد فيها خطأً فصحّح سجل الأطراف ذات العلاقة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW_SENSITIVE_PARTIES;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices', 'payments', 'partners')) {
            return self::unread(
                'Documents, payments, customers and suppliers are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المستندات والمدفوعات والعملاء والمورّدين معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $register = $this->register->of($books->companyId, $books->from(), $books->to());

        if ($register === null || $register === []) {
            return CheckResult::notChecked(self::said(
                'No related party is on record for this company, so none of its transactions can be recognised as one.',
                'لا طرف ذا علاقة مسجَّلاً لهذه الشركة، فلا يمكن التعرف على أي من معاملاتها على أنها معه.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        $matched = array_values(array_filter($register, static fn (RelatedParty $party): bool => $party->partnerOdooIds !== []));
        $unmatched = self::unjudged(
            count($register) - count($matched),
            'Related parties on record that name no contact in this company\'s Odoo and no registration number found there.',
            'أطراف ذات علاقة مسجَّلة لم تُختَر لها جهة اتصال في أودو هذه الشركة، ولم يُعثَر فيه على رقم تسجيلها.',
        );

        if ($matched === []) {
            return CheckResult::notChecked(self::said(
                'None of the related parties on record names a contact in this company\'s Odoo, or a registration number found there.',
                'لم تُختَر لأي من الأطراف ذات العلاقة المسجَّلة جهة اتصال في أودو هذه الشركة، ولم يُعثَر فيه على رقم تسجيل أي منها.',
            ), CheckResult::NOT_CLASSIFIED, ['related_parties_not_matched' => count($register)]);
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')->where('i.state', 'posted');
        $payments = $books->during($books->table('payments', 'm'), 'm.date')->whereIn('m.state', Payment::SETTLED_STATES);
        $examined = (clone $documents)->count() + (clone $payments)->count();

        if ($examined === 0) {
            return self::nothing(
                'No document was posted and no payment made in this period.',
                'لم يُرحَّل مستند ولم تُجرَ دفعة في هذه الفترة.',
            );
        }

        return (new Suspects($books))
            ->add('sold_to_a_related_party', 'invoice', self::said(
                'This sale is to a party recorded as related.', 'هذا البيع لطرف مسجَّل على أنه ذو علاقة.',
            ), self::sales($documents, $matched), self::describe($matched, 'invoice'))
            ->add('bought_from_a_related_party', 'invoice', self::said(
                'This purchase is from a party recorded as related.', 'هذا الشراء من طرف مسجَّل على أنه ذو علاقة.',
            ), self::purchases($documents, $matched), self::describe($matched, 'invoice'))
            ->add('paid_or_received', 'payment', self::said(
                'This payment is with a party recorded as related.', 'هذه الدفعة مع طرف مسجَّل على أنه ذو علاقة.',
            ), self::with(clone $payments, ['m.partner_odoo_id'], 'm.date', $matched)
                ->selectRaw('m.id as record_id, m.odoo_id, coalesce(m.name, m.memo) as reference, m.date as on_date, m.amount::numeric as amount')
                ->selectRaw('m.currency_code as currency, m.partner_odoo_id as party_odoo_id, null as business_odoo_id, m.payment_type as direction'),
                self::describe($matched, 'payment'))
            ->result($examined, ['related_parties_matched' => count($matched)], [$unmatched]);
    }

    /** @param  list<RelatedParty>  $parties */
    private static function sales(Builder $documents, array $parties): Builder
    {
        return self::documents((clone $documents)->whereIn('i.move_type', Invoice::CUSTOMER_TYPES), $parties);
    }

    /** @param  list<RelatedParty>  $parties */
    private static function purchases(Builder $documents, array $parties): Builder
    {
        return self::documents((clone $documents)->whereIn('i.move_type', Invoice::SUPPLIER_TYPES), $parties);
    }

    /** @param  list<RelatedParty>  $parties */
    private static function documents(Builder $documents, array $parties): Builder
    {
        return self::with($documents, ['i.partner_odoo_id', 'i.commercial_partner_odoo_id'], 'i.invoice_date', $parties)
            ->selectRaw('i.id as record_id, i.odoo_id, coalesce(i.name, i.ref) as reference, i.invoice_date as on_date, i.amount_total::numeric as amount')
            ->selectRaw('i.currency_code as currency, i.partner_odoo_id as party_odoo_id, i.commercial_partner_odoo_id as business_odoo_id, null as direction');
    }

    /**
     * Only where the relationship was on record on the day of the transaction.
     *
     * @param  list<string>  $columns  the columns that name the other party
     * @param  list<RelatedParty>  $parties
     */
    private static function with(Builder $rows, array $columns, string $date, array $parties): Builder
    {
        return $rows->where(static function (Builder $any) use ($columns, $date, $parties): void {
            foreach ($parties as $party) {
                $any->orWhere(static function (Builder $one) use ($columns, $date, $party): void {
                    $one->where(static function (Builder $who) use ($columns, $party): void {
                        foreach ($columns as $column) {
                            $who->orWhereIn($column, $party->partnerOdooIds);
                        }
                    })->where($date, '>=', $party->from);

                    if ($party->until !== null) {
                        $one->where($date, '<=', $party->until);
                    }
                });
            }
        });
    }

    /**
     * What was on record for the other side on the day itself: one contact may have been related in one
     * way until March and in another way since.
     *
     * @param  list<RelatedParty>  $parties
     */
    private static function standing(array $parties, object $row): ?RelatedParty
    {
        $contacts = [(int) $row->party_odoo_id, (int) $row->business_odoo_id];
        $day = substr((string) $row->on_date, 0, 10);

        foreach ($parties as $party) {
            if ($party->from <= $day && $day <= ($party->until ?? $day) && array_intersect($contacts, $party->partnerOdooIds) !== []) {
                return $party;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function relationship(?RelatedParty $party): array
    {
        $label = ['Relationship recorded', 'العلاقة المسجَّلة'];

        return match (true) {
            $party?->basis === null => Fact::words(...$label, value: 'Not stated', valueAr: 'غير مبيَّنة'),
            $party->basisAr === null => Fact::text(...$label, value: $party->basis),
            default => Fact::words(...$label, value: $party->basis, valueAr: $party->basisAr),
        };
    }

    /** @param  list<RelatedParty>  $parties */
    private static function describe(array $parties, string $kind): \Closure
    {
        return static fn (object $row): array => [
            'values' => array_values(array_filter([
                self::relationship(self::standing($parties, $row)),
                match ($row->direction) {
                    'inbound' => Fact::words('Direction', 'الاتجاه', 'Received', 'مستلَمة'),
                    'outbound' => Fact::words('Direction', 'الاتجاه', 'Paid', 'مدفوعة'),
                    default => null,
                },
            ])),
            'link' => $kind === 'payment' ? Link::payment($row->record_id) : Link::invoice($row->record_id),
        ];
    }
}
