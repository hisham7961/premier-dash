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
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Documents in another currency: were they booked at the rate of their day, and once they are
 * settled, is anything still hanging in the books?
 *
 * Whether a rate exists at all is `ExchangeRatesPresent`'s question. This one starts where a rate
 * does exist and asks whether it was the one used.
 */
final class ForeignExchange extends CompanyCheck
{
    /**
     * A rate typed to two decimals, or taken from the bank the same morning, is well inside one
     * percent of the table's. A rate from another month or another currency is not.
     */
    private const TOLERANCE_PERCENT = 1;

    public function __construct(private readonly CurrencyConverter $converter) {}

    public function key(): string
    {
        return 'foreign_exchange';
    }

    public function title(): array
    {
        return self::said('Foreign currency in the books', 'العملات الأجنبية في الدفاتر');
    }

    public function method(): array
    {
        return self::said(
            'For each posted document in another currency, the amount in the books is compared with the same document converted at the rate table\'s rate for its date, and for its accounting date where that differs. A gap of more than '.self::TOLERANCE_PERCENT.' percent from both is reported. An item that is fully settled in its own currency and still open in the books is reported as an exchange difference nobody posted.',
            'يُقارَن لكل مستند مُرحَّل بعملة أخرى مبلغه في الدفاتر بالمستند نفسه محوَّلاً بسعر جدول الأسعار لتاريخه، ولتاريخه المحاسبي إن اختلف. ويُذكَر كل فارق يزيد على '.self::TOLERANCE_PERCENT.' بالمئة عن كليهما. ويُذكَر البند الذي سُوّي كاملاً بعملته وبقي مفتوحاً في الدفاتر على أنه فرق صرف لم يرحّله أحد.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Compare the rate on the document with the rate table in Odoo for that date and correct whichever is wrong. For an item settled in its own currency, post the exchange difference in Odoo so that it closes.',
            'قارن سعر المستند بجدول الأسعار في أودو لذلك التاريخ وصحّح الخاطئ منهما. وفي البند المسوّى بعملته رحِّل فرق الصرف في أودو ليُقفَل.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices', 'ledger_lines', 'currency_rates')) {
            return self::unread(
                'Documents, the ledger and exchange rates are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى المستندات ودفتر الأستاذ وأسعار الصرف معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->where('i.currency_code', '<>', $books->currency)
            ->whereRaw('i.amount_total::numeric <> 0 and i.amount_total_signed is not null')
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->select('i.id', 'i.odoo_id', 'i.name', 'i.ref', 'i.invoice_date', 'i.date', 'i.currency_code', 'i.amount_total', 'i.amount_total_signed', 'i.partner_odoo_id');
        $open = $books->during($books->table('accounting_entry_lines', 'l'), 'l.date')
            ->where('l.move_state', 'posted')
            ->where('l.currency_code', '<>', $books->currency)
            ->whereIn('l.account_type', ['asset_receivable', 'liability_payable']);

        $examined = $rateless = 0;
        $apart = [];

        foreach ($documents->cursor() as $document) {
            $examined++;
            $booked = BigDecimal::of((string) $document->amount_total_signed)->abs();
            $worth = $this->nearestWorth($books, $document, $booked);

            if ($worth === null) {
                $rateless++;

                continue;
            }

            if ($this->isFar($books, $booked, $worth)) {
                $apart[] = self::row($books, $document, $booked, $worth);
            }
        }

        $lines = (clone $open)->count();

        if ($examined + $lines === 0) {
            return self::nothing(
                'No document or balance of this period is in another currency.',
                'لا يوجد في هذه الفترة مستند ولا رصيد بعملة أخرى.',
            );
        }

        return (new Suspects($books))
            ->addListed('rate_far_from_the_table', 'invoice', self::said(
                'This document was booked at a rate more than '.self::TOLERANCE_PERCENT.' percent away from the rate table\'s for its date.',
                'سُجِّل هذا المستند بسعر يبعد أكثر من '.self::TOLERANCE_PERCENT.' بالمئة عن سعر الجدول لتاريخه.',
            ), $apart, static fn (object $row): array => $row->described)
            ->add('exchange_difference_not_posted', 'ledger_line', self::said(
                'This item is settled in its own currency and still open in the books by the exchange difference.',
                'سُوّي هذا البند بعملته وما زال مفتوحاً في الدفاتر بمقدار فرق الصرف.',
            ), $open->whereRaw('l.amount_residual_currency::numeric = 0 and l.amount_residual::numeric <> 0')
                ->whereExists($books->table('accounting_reconciliations', 'r')->selectRaw('1')->where(static fn ($match) => $match
                    ->whereColumn('r.debit_move_line_odoo_id', 'l.odoo_id')->orWhereColumn('r.credit_move_line_odoo_id', 'l.odoo_id')))
                ->selectRaw("l.odoo_id, l.invoice_id, coalesce(l.move_name, '') as reference, l.date as on_date, l.amount_residual::numeric as amount")
                ->selectRaw('l.company_currency_code as currency, l.partner_odoo_id as party_odoo_id, l.currency_code as own_currency'),
                static fn (object $row): array => [
                    'values' => [Fact::text('Settled in', 'سُوّي بعملة', $row->own_currency)],
                    'link' => Link::invoice($row->invoice_id),
                ])
            ->result($examined + $lines, ['documents_examined' => $examined, 'open_items_examined' => $lines], [self::unjudged(
                $rateless,
                'Documents on a day the rate table does not cover.',
                'مستندات في يوم لا يغطيه جدول الأسعار.',
            )]);
    }

    /** The document at the table's rate, from whichever of its two dates comes closer to what was booked. */
    private function nearestWorth(CompanyBooks $books, object $document, BigDecimal $booked): ?BigDecimal
    {
        $nearest = null;

        foreach (array_unique(array_filter([(string) $document->invoice_date, (string) $document->date])) as $date) {
            try {
                $worth = $this->converter->convert(
                    Money::of((string) $document->amount_total, (string) $document->currency_code),
                    $books->currency, CarbonImmutable::parse($date), $books->companyId, $books->currency, $books->connectionId,
                )->amount->abs();
            } catch (MissingExchangeRateException) {
                continue;
            }

            if ($nearest === null || $worth->minus($booked)->abs()->isLessThan($nearest->minus($booked)->abs())) {
                $nearest = $worth;
            }
        }

        return $nearest;
    }

    private function isFar(CompanyBooks $books, BigDecimal $booked, BigDecimal $worth): bool
    {
        $gap = $booked->minus($worth)->abs();

        return $gap->isGreaterThan($books->smallestUnit())
            && $gap->multipliedBy(100)->isGreaterThan($worth->multipliedBy(self::TOLERANCE_PERCENT));
    }

    private static function row(CompanyBooks $books, object $document, BigDecimal $booked, BigDecimal $worth): object
    {
        $total = BigDecimal::of((string) $document->amount_total)->abs();
        $rate = static fn (BigDecimal $amount): string => (string) $amount->dividedBy($total, 6, RoundingMode::HalfUp);
        $pair = $books->currency.' / '.$document->currency_code;

        return (object) [
            'record_id' => (int) $document->id,
            'odoo_id' => (int) $document->odoo_id,
            'reference' => (string) ($document->name ?? $document->ref ?? ''),
            'on_date' => (string) $document->invoice_date,
            'amount' => (string) $booked->minus($worth),
            'currency' => $books->currency,
            'party_odoo_id' => $document->partner_odoo_id,
            'described' => [
                'values' => [
                    Fact::money('Document total', 'إجمالي المستند', (string) $total, (string) $document->currency_code),
                    Fact::text('Rate used', 'السعر المستعمل', $rate($booked).' '.$pair),
                    Fact::text('Rate in the table', 'سعر الجدول', $rate($worth).' '.$pair),
                ],
                'link' => Link::invoice((int) $document->id),
            ],
        ];
    }
}
