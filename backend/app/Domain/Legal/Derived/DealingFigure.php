<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

/**
 * What an entity's books say about whom it dealt with: sales by country, payments by country and
 * size, and dealings with the owner's other entities.
 *
 * A catalogue beside {@see DerivedFigure} and not more of it. Those four are the two sides of trade:
 * a limit is measured against them, a month at a time, and a projection may be drawn through them.
 * None of that holds here. Which amount is large, and which country matters, is what a rule asks.
 *
 * None of these is a whole answer in the way turnover is. A customer whose country nobody recorded
 * may be in the country asked about, and a payment nobody entered in Odoo is not in Odoo. So a figure
 * says how much of it is certain and how much more there may be, and a rule is answered only where
 * both ends give the same answer.
 */
final class DealingFigure
{
    public const SALES_TO_COUNTRY = 'sales_to_country';

    public const SALES_ABROAD = 'sales_abroad';

    public const PAID_TO_COUNTRY = 'paid_to_country';

    public const PAID_ABROAD = 'paid_abroad';

    public const RECEIVED_FROM_COUNTRY = 'received_from_country';

    public const RECEIVED_FROM_ABROAD = 'received_from_abroad';

    public const LARGEST_PAID = 'largest_payment_made';

    public const LARGEST_PAID_ABROAD = 'largest_payment_made_abroad';

    public const LARGEST_RECEIVED = 'largest_payment_received';

    public const LARGEST_RECEIVED_FROM_ABROAD = 'largest_payment_received_from_abroad';

    public const LARGEST_CASH_RECEIVED = 'largest_cash_payment_received';

    public const SOLD_TO_OWN = 'sold_to_own_entities';

    public const BOUGHT_FROM_OWN = 'bought_from_own_entities';

    public const DEALT_WITH_OWN = 'dealt_with_own_entities';

    public const MOST_WITH_ONE_OWN = 'most_dealt_with_one_own_entity';

    /** Named so that a rule can ask for it, and answered by nothing: see {@see self::isHeldAnywhere()}. */
    public const BANKED_FROM_ABROAD = 'received_from_abroad_on_the_bank_statement';

    public const FROM_SALES = 'sales';

    public const FROM_PAYMENTS = 'payments';

    public const FROM_OWN = 'own_entities';

    public const FROM_BANK_STATEMENT = 'bank_statement';

    /**
     * Every figure: what it is read from, and which part of that.
     *
     * `where` is `any`, `abroad` for a party outside the entity's own country, or `country` for the
     * one the rule names, whose name stands in the label. `takes` is the whole of it or the largest
     * single one.
     *
     * @return array<string, array{reads: string, side: string|null, where: string, takes: string, cash: bool, label: string, label_ar: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::SALES_TO_COUNTRY => self::one(self::FROM_SALES, null, 'country', 'all', 'Sales to customers in :country', 'المبيعات لعملاء في :country'),
            self::SALES_ABROAD => self::one(self::FROM_SALES, null, 'abroad', 'all', 'Sales to customers outside its country', 'المبيعات لعملاء خارج دولته'),
            self::PAID_TO_COUNTRY => self::one(self::FROM_PAYMENTS, 'paid', 'country', 'all', 'Payments made to parties in :country', 'المدفوعات لأطراف في :country'),
            self::PAID_ABROAD => self::one(self::FROM_PAYMENTS, 'paid', 'abroad', 'all', 'Payments made to parties outside its country', 'المدفوعات لأطراف خارج دولته'),
            self::RECEIVED_FROM_COUNTRY => self::one(self::FROM_PAYMENTS, 'received', 'country', 'all', 'Payments received from parties in :country', 'المقبوضات من أطراف في :country'),
            self::RECEIVED_FROM_ABROAD => self::one(self::FROM_PAYMENTS, 'received', 'abroad', 'all', 'Payments received from parties outside its country', 'المقبوضات من أطراف خارج دولته'),
            self::LARGEST_PAID => self::one(self::FROM_PAYMENTS, 'paid', 'any', 'largest', 'Largest single payment made', 'أكبر دفعة مدفوعة'),
            self::LARGEST_PAID_ABROAD => self::one(self::FROM_PAYMENTS, 'paid', 'abroad', 'largest', 'Largest single payment made to a party outside its country', 'أكبر دفعة مدفوعة لطرف خارج دولته'),
            self::LARGEST_RECEIVED => self::one(self::FROM_PAYMENTS, 'received', 'any', 'largest', 'Largest single payment received', 'أكبر دفعة مقبوضة'),
            self::LARGEST_RECEIVED_FROM_ABROAD => self::one(self::FROM_PAYMENTS, 'received', 'abroad', 'largest', 'Largest single payment received from a party outside its country', 'أكبر دفعة مقبوضة من طرف خارج دولته'),
            self::LARGEST_CASH_RECEIVED => self::one(self::FROM_PAYMENTS, 'received', 'any', 'largest', 'Largest single payment received in cash', 'أكبر دفعة مقبوضة نقدًا', cash: true),
            self::SOLD_TO_OWN => self::one(self::FROM_OWN, 'sold', 'any', 'all', 'Sales to the owner\'s other legal entities', 'المبيعات لكيانات المالك الأخرى'),
            self::BOUGHT_FROM_OWN => self::one(self::FROM_OWN, 'bought', 'any', 'all', 'Purchases from the owner\'s other legal entities', 'المشتريات من كيانات المالك الأخرى'),
            self::DEALT_WITH_OWN => self::one(self::FROM_OWN, null, 'any', 'all', 'Sales to and purchases from the owner\'s other legal entities', 'المبيعات لكيانات المالك الأخرى والمشتريات منها'),
            self::MOST_WITH_ONE_OWN => self::one(self::FROM_OWN, null, 'any', 'largest', 'Most sold to and bought from one of the owner\'s other legal entities', 'أكبر تعامل بيعًا وشراءً مع كيان واحد من كيانات المالك الأخرى'),
            self::BANKED_FROM_ABROAD => self::one(self::FROM_BANK_STATEMENT, 'received', 'abroad', 'all', 'Transfers from abroad, as the bank statement shows them', 'التحويلات الواردة من الخارج كما يظهرها كشف البنك'),
        ];
    }

    public static function exists(string $key): bool
    {
        return isset(self::catalogue()[$key]);
    }

    /** Whether it means nothing until a rule says which country. */
    public static function namesACountry(string $key): bool
    {
        return (self::catalogue()[$key]['where'] ?? null) === 'country';
    }

    /** Whether it turns on which country is the entity's own. */
    public static function isAbroad(string $key): bool
    {
        return (self::catalogue()[$key]['where'] ?? null) === 'abroad';
    }

    /**
     * Whether anything on this platform holds it.
     *
     * Odoo's payments say that money moved and for whom. From which bank and country a transfer came
     * stands on the bank's own statement, and the lines of it that Odoo keeps are read here without
     * that. A rule that turns on it is told so, and is not answered from the payments as if they
     * were the same.
     */
    public static function isHeldAnywhere(string $key): bool
    {
        return (self::catalogue()[$key]['reads'] ?? null) !== self::FROM_BANK_STATEMENT;
    }

    /** @return array{reads: string, side: string|null, where: string, takes: string, cash: bool, label: string, label_ar: string} */
    private static function one(string $reads, ?string $side, string $where, string $takes, string $label, string $labelAr, bool $cash = false): array
    {
        return ['reads' => $reads, 'side' => $side, 'where' => $where, 'takes' => $takes, 'cash' => $cash, 'label' => $label, 'label_ar' => $labelAr];
    }
}
