<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\EntityBooks;

/**
 * What an entity's books say about whom it dealt with and in what: how much was sold and how often, by
 * country, by state and by whether the customer is a business, what was bought abroad, brought in and
 * taxed by the buyer, subscriptions, expenses, payments by country and size, and dealings with the
 * owner's other entities.
 *
 * A catalogue beside {@see DerivedFigure} and not more of it. Those four are the two sides of trade as
 * a whole. Which country matters, which customers and which amount is large is what a rule asks here.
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

    public const SALES_TO_STATE = 'sales_to_state';

    public const NUMBER_OF_SALES = 'number_of_sales';

    public const NUMBER_OF_SALES_TO_COUNTRY = 'number_of_sales_to_country';

    public const NUMBER_OF_SALES_TO_STATE = 'number_of_sales_to_state';

    public const NUMBER_OF_SALES_ABROAD = 'number_of_sales_abroad';

    public const SALES_TO_BUSINESSES = 'sales_to_businesses';

    public const SALES_TO_BUSINESSES_IN_COUNTRY = 'sales_to_businesses_in_country';

    public const SALES_TO_BUSINESSES_ABROAD = 'sales_to_businesses_abroad';

    public const SALES_TO_INDIVIDUALS = 'sales_to_individuals';

    public const SALES_TO_INDIVIDUALS_IN_COUNTRY = 'sales_to_individuals_in_country';

    public const SALES_TO_INDIVIDUALS_ABROAD = 'sales_to_individuals_abroad';

    public const PURCHASES_FROM_COUNTRY = 'purchases_from_country';

    public const PURCHASES_FROM_ABROAD = 'purchases_from_abroad';

    /** Goods bought that came into the entity's own country, wherever the supplier is. */
    public const GOODS_BROUGHT_IN = 'goods_brought_in';

    public const UNDER_REVERSE_CHARGE = 'purchases_under_reverse_charge';

    public const PURCHASES_ORDERED = 'purchases_ordered';

    public const OPERATING_EXPENSES = 'operating_expenses';

    public const LIVE_SUBSCRIPTIONS = 'live_subscriptions';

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

    /** The lines of suppliers' documents, with what each was for. */
    public const FROM_PURCHASES = 'purchases';

    /** The tax Odoo posted on suppliers' documents. */
    public const FROM_TAXES = 'taxes';

    public const FROM_SUBSCRIPTIONS = 'subscriptions';

    /** What the rest of the platform publishes under the same name, taken from there: {@see self::PUBLISHED}. */
    public const FROM_PUBLISHED = 'published';

    public const FROM_PAYMENTS = 'payments';

    public const FROM_OWN = 'own_entities';

    public const FROM_BANK_STATEMENT = 'bank_statement';

    /** Who was sold to, as Odoo marks its contacts. Of some it says too little to tell. */
    public const A_BUSINESS = 'business';

    public const AN_INDIVIDUAL = 'individual';

    public const NOT_KNOWN = 'not_known';

    /** @var list<string> */
    public const CUSTOMERS = [self::A_BUSINESS, self::AN_INDIVIDUAL, self::NOT_KNOWN];

    /** Under which name the platform publishes each figure taken from there. */
    public const PUBLISHED = [
        self::OPERATING_EXPENSES => 'operating_expenses',
        self::PURCHASES_ORDERED => 'purchase_cost',
    ];

    /**
     * Every figure: what it is read from, and which part of that.
     *
     * `where` is `any`, `abroad` for a party outside the entity's own country, or `country` or `state`
     * for the one the rule names, whose name stands in the label. `takes` is the whole of it, the
     * largest single one, or how many there were. `who` keeps it to businesses or to individuals.
     *
     * @return array<string, array{reads: string, side: string|null, where: string, takes: string, cash: bool, who: string|null, label: string, label_ar: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::SALES_TO_COUNTRY => self::one(self::FROM_SALES, null, 'country', 'all', 'Sales to customers in :country', 'المبيعات لعملاء في :country'),
            self::SALES_ABROAD => self::one(self::FROM_SALES, null, 'abroad', 'all', 'Sales to customers outside its country', 'المبيعات لعملاء خارج دولته'),
            self::SALES_TO_STATE => self::one(self::FROM_SALES, null, 'state', 'all', 'Sales to customers in :state', 'المبيعات لعملاء في :state'),
            self::NUMBER_OF_SALES => self::one(self::FROM_SALES, null, 'any', 'number', 'Number of sales', 'عدد المبيعات'),
            self::NUMBER_OF_SALES_TO_COUNTRY => self::one(self::FROM_SALES, null, 'country', 'number', 'Number of sales to customers in :country', 'عدد المبيعات لعملاء في :country'),
            self::NUMBER_OF_SALES_TO_STATE => self::one(self::FROM_SALES, null, 'state', 'number', 'Number of sales to customers in :state', 'عدد المبيعات لعملاء في :state'),
            self::NUMBER_OF_SALES_ABROAD => self::one(self::FROM_SALES, null, 'abroad', 'number', 'Number of sales to customers outside its country', 'عدد المبيعات لعملاء خارج دولته'),
            self::SALES_TO_BUSINESSES => self::one(self::FROM_SALES, null, 'any', 'all', 'Sales to businesses', 'المبيعات لمنشآت', who: self::A_BUSINESS),
            self::SALES_TO_BUSINESSES_IN_COUNTRY => self::one(self::FROM_SALES, null, 'country', 'all', 'Sales to businesses in :country', 'المبيعات لمنشآت في :country', who: self::A_BUSINESS),
            self::SALES_TO_BUSINESSES_ABROAD => self::one(self::FROM_SALES, null, 'abroad', 'all', 'Sales to businesses outside its country', 'المبيعات لمنشآت خارج دولته', who: self::A_BUSINESS),
            self::SALES_TO_INDIVIDUALS => self::one(self::FROM_SALES, null, 'any', 'all', 'Sales to individuals', 'المبيعات لأفراد', who: self::AN_INDIVIDUAL),
            self::SALES_TO_INDIVIDUALS_IN_COUNTRY => self::one(self::FROM_SALES, null, 'country', 'all', 'Sales to individuals in :country', 'المبيعات لأفراد في :country', who: self::AN_INDIVIDUAL),
            self::SALES_TO_INDIVIDUALS_ABROAD => self::one(self::FROM_SALES, null, 'abroad', 'all', 'Sales to individuals outside its country', 'المبيعات لأفراد خارج دولته', who: self::AN_INDIVIDUAL),
            self::PURCHASES_FROM_COUNTRY => self::one(self::FROM_PURCHASES, null, 'country', 'all', 'Purchases from suppliers in :country', 'المشتريات من موردين في :country'),
            self::PURCHASES_FROM_ABROAD => self::one(self::FROM_PURCHASES, null, 'abroad', 'all', 'Purchases from suppliers outside its country', 'المشتريات من موردين خارج دولته'),
            self::GOODS_BROUGHT_IN => self::one(self::FROM_PURCHASES, null, 'abroad', 'all', 'Goods imported into its country', 'السلع المستوردة إلى دولته'),
            self::UNDER_REVERSE_CHARGE => self::one(self::FROM_TAXES, null, 'abroad', 'all', 'Purchases whose tax the buyer owes (reverse charge)', 'المشتريات التي يستحق ضريبتَها المشتري (الاحتساب العكسي)'),
            self::PURCHASES_ORDERED => self::one(self::FROM_PUBLISHED, null, 'any', 'all', 'Purchases ordered from suppliers', 'المشتريات المطلوبة من الموردين'),
            self::OPERATING_EXPENSES => self::one(self::FROM_PUBLISHED, null, 'any', 'all', 'Operating expenses', 'المصروفات التشغيلية'),
            self::LIVE_SUBSCRIPTIONS => self::one(self::FROM_SUBSCRIPTIONS, null, 'any', 'number', 'Number of live customer subscriptions', 'عدد اشتراكات العملاء القائمة'),
            self::PAID_TO_COUNTRY => self::one(self::FROM_PAYMENTS, 'paid', 'country', 'all', 'Payments made to parties in :country', 'المدفوعات لأطراف في :country'),
            self::PAID_ABROAD => self::one(self::FROM_PAYMENTS, 'paid', 'abroad', 'all', 'Payments made to parties outside its country', 'المدفوعات لأطراف خارج دولته'),
            self::RECEIVED_FROM_COUNTRY => self::one(self::FROM_PAYMENTS, 'received', 'country', 'all', 'Payments received from parties in :country', 'المقبوضات من أطراف في :country'),
            self::RECEIVED_FROM_ABROAD => self::one(self::FROM_PAYMENTS, 'received', 'abroad', 'all', 'Payments received from parties outside its country', 'المقبوضات من أطراف خارج دولته'),
            self::LARGEST_PAID => self::one(self::FROM_PAYMENTS, 'paid', 'any', 'largest', 'Largest single payment made', 'أكبر دفعة مدفوعة'),
            self::LARGEST_PAID_ABROAD => self::one(self::FROM_PAYMENTS, 'paid', 'abroad', 'largest', 'Largest single payment made to a party outside its country', 'أكبر دفعة مدفوعة لطرف خارج دولته'),
            self::LARGEST_RECEIVED => self::one(self::FROM_PAYMENTS, 'received', 'any', 'largest', 'Largest single payment received', 'أكبر دفعة مقبوضة'),
            self::LARGEST_RECEIVED_FROM_ABROAD => self::one(self::FROM_PAYMENTS, 'received', 'abroad', 'largest', 'Largest single payment received from a party outside its country', 'أكبر دفعة مقبوضة من طرف خارج دولته'),
            self::LARGEST_CASH_RECEIVED => self::one(self::FROM_PAYMENTS, 'received', 'any', 'largest', 'Largest single payment received in cash', 'أكبر دفعة مقبوضة نقداً', cash: true),
            self::SOLD_TO_OWN => self::one(self::FROM_OWN, 'sold', 'any', 'all', 'Sales to the owner\'s other legal entities', 'المبيعات لكيانات المالك الأخرى'),
            self::BOUGHT_FROM_OWN => self::one(self::FROM_OWN, 'bought', 'any', 'all', 'Purchases from the owner\'s other legal entities', 'المشتريات من كيانات المالك الأخرى'),
            self::DEALT_WITH_OWN => self::one(self::FROM_OWN, null, 'any', 'all', 'Sales to and purchases from the owner\'s other legal entities', 'المبيعات لكيانات المالك الأخرى والمشتريات منها'),
            self::MOST_WITH_ONE_OWN => self::one(self::FROM_OWN, null, 'any', 'largest', 'Most sold to and bought from one of the owner\'s other legal entities', 'أكبر تعامل بيعاً وشراءً مع كيان واحد من كيانات المالك الأخرى'),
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

    /** The same for a state, an emirate or a governorate. */
    public static function namesAState(string $key): bool
    {
        return (self::catalogue()[$key]['where'] ?? null) === 'state';
    }

    /** Whether it says how many there were, and not how much they came to. */
    public static function isANumber(string $key): bool
    {
        return (self::catalogue()[$key]['takes'] ?? null) === 'number';
    }

    /**
     * What it is counted in.
     *
     * @param  string|null  $currency  the one the entity's books are added up in
     */
    public static function unitOf(string $key, ?string $currency): string
    {
        return self::isANumber($key) ? 'count' : 'currency:'.$currency;
    }

    /**
     * Those a limit may be measured on: what was sold and how often, wherever and to whomever.
     *
     * What was paid, and what was done with the owner's own entities, is only ever known in part.
     *
     * @return list<string>
     */
    public static function limits(): array
    {
        return array_keys(array_filter(self::catalogue(), static fn (array $figure): bool => $figure['reads'] === self::FROM_SALES));
    }

    public static function isALimit(string $key): bool
    {
        return in_array($key, self::limits(), true);
    }

    /** Whether it says what is sold into one country or one state. */
    public static function isSoldThere(string $key): bool
    {
        return self::isALimit($key) && (self::namesACountry($key) || self::namesAState($key));
    }

    /** Whether it turns on which country is the entity's own. */
    public static function isAbroad(string $key): bool
    {
        return (self::catalogue()[$key]['where'] ?? null) === 'abroad';
    }

    /** Whether it says how things stand on a day, so that no days before it are asked for. */
    public static function isOfADay(string $key): bool
    {
        return (self::catalogue()[$key]['reads'] ?? null) === self::FROM_SUBSCRIPTIONS;
    }

    /** What has to have been read back to the first of its days: one of the kinds {@see EntityBooks} tells apart. */
    public static function madeOf(string $key): string
    {
        return match (true) {
            $key === self::OPERATING_EXPENSES => EntityBooks::LEDGER,
            $key === self::PURCHASES_ORDERED => EntityBooks::PURCHASE_ORDERS,
            default => match (self::catalogue()[$key]['reads'] ?? null) {
                self::FROM_PAYMENTS => EntityBooks::PAYMENTS,
                self::FROM_SUBSCRIPTIONS => EntityBooks::SUBSCRIPTIONS,
                default => EntityBooks::DOCUMENTS,
            },
        };
    }

    /** Whether it is read by {@see Traded}, and not by {@see Dealings}. */
    public static function isOfTrade(string $key): bool
    {
        return in_array(self::catalogue()[$key]['reads'] ?? null, [self::FROM_PURCHASES, self::FROM_TAXES, self::FROM_SUBSCRIPTIONS, self::FROM_PUBLISHED], true);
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

    /** @return array{reads: string, side: string|null, where: string, takes: string, cash: bool, who: string|null, label: string, label_ar: string} */
    private static function one(string $reads, ?string $side, string $where, string $takes, string $label, string $labelAr, bool $cash = false, ?string $who = null): array
    {
        return ['reads' => $reads, 'side' => $side, 'where' => $where, 'takes' => $takes, 'cash' => $cash, 'who' => $who, 'label' => $label, 'label_ar' => $labelAr];
    }
}
