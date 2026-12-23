<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * How an approved rate is applied: to what, whether the price already holds the tax, and in which
 * currency.
 *
 * All of it is for the rule to say. Where a rule leaves something out the ordinary reading is used,
 * and the working under the figure says that the rule did not state it, so a reader can tell what
 * the law chose from what this platform assumed.
 */
final readonly class RateTerms
{
    /** The tax comes on top of the price. */
    public const EXCLUSIVE = 'exclusive';

    /** The price agreed already holds the tax, which is a part of it. */
    public const INCLUSIVE = 'inclusive';

    /** @var list<string> */
    public const PRICE_TREATMENTS = [self::EXCLUSIVE, self::INCLUSIVE];

    /** What the customer is charged, after discounts. */
    public const SALE_PRICE = 'sale_price';

    /** What a sale brings above what the goods cost. */
    public const SALE_MARGIN = 'sale_margin';

    /** What is paid to somebody else. */
    public const AMOUNT_PAID = 'amount_paid';

    /** The profit in the books after the adjustments a law makes to it. */
    public const TAXABLE_PROFIT = 'taxable_profit';

    /** Everything taken in, before any cost. */
    public const TURNOVER = 'turnover';

    /** What is owned less what is owed. */
    public const NET_ASSETS = 'net_assets';

    public const WAGES = 'wages';

    public const CUSTOMS_VALUE = 'customs_value';

    /**
     * What a rate may be a share of, and the taxes each belongs to.
     *
     * @var array<string, list<string>>
     */
    public const BASES = [
        self::SALE_PRICE => [...TaxType::ON_SALES, TaxType::DIGITAL_SERVICES],
        self::SALE_MARGIN => [...TaxType::ON_SALES, TaxType::DIGITAL_SERVICES],
        self::AMOUNT_PAID => [TaxType::WITHHOLDING],
        self::TAXABLE_PROFIT => [TaxType::CORPORATE_INCOME],
        self::TURNOVER => [TaxType::CORPORATE_INCOME],
        self::NET_ASSETS => [TaxType::CORPORATE_INCOME],
        self::WAGES => [TaxType::PAYROLL],
        self::CUSTOMS_VALUE => [TaxType::CUSTOMS],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const NAMES = [
        self::SALE_PRICE => ['the price of the sale', 'ثمن البيع'],
        self::SALE_MARGIN => ['the margin on each sale', 'هامش الربح في كل عملية بيع'],
        self::AMOUNT_PAID => ['the amount paid', 'المبلغ المدفوع'],
        self::TAXABLE_PROFIT => ['the taxable profit', 'الربح الخاضع للضريبة'],
        self::TURNOVER => ['turnover', 'إجمالي الإيرادات'],
        self::NET_ASSETS => ['net assets', 'صافي الأصول'],
        self::WAGES => ['wages', 'الأجور'],
        self::CUSTOMS_VALUE => ['the customs value of the goods', 'القيمة الجمركية للبضائع'],
        RateBasis::INPUT_TAX => ['the tax suppliers charged', 'الضريبة التي حمّلها الموردون'],
        RateBasis::ADDED_BACK => ['an expense put back onto the profit', 'مصروف مضاف إلى الربح'],
        RateBasis::LEFT_OUT => ['income left out of the profit', 'دخل مستبعد من الربح'],
    ];

    /** The exchange rate of the day on each document. */
    public const ON_THE_DAY = 'transaction_date';

    /** The exchange rate of the last day of the period, for all of it. */
    public const AT_PERIOD_END = 'period_end';

    /** The rate the authority itself publishes for the day on each document. */
    public const PUBLISHED = 'authority_published';

    /** The rate the authority itself publishes for the last day of the period, for all of it. */
    public const PUBLISHED_AT_PERIOD_END = 'authority_period_end';

    /** @var list<string> */
    public const CONVERSIONS = [self::ON_THE_DAY, self::AT_PERIOD_END, self::PUBLISHED, self::PUBLISHED_AT_PERIOD_END];

    /** Those for which a rate of the books is another law's rate. @var list<string> */
    public const BY_THE_AUTHORITY = [self::PUBLISHED, self::PUBLISHED_AT_PERIOD_END];

    /** Those that take one day's rate for everything in the period. @var list<string> */
    public const ON_THE_LAST_DAY = [self::AT_PERIOD_END, self::PUBLISHED_AT_PERIOD_END];

    /**
     * @param  string  $base  what the rate is a share of
     * @param  string|null  $currency  the currency the tax is worked out in, where the rule names one
     * @param  list<string>  $stated  the parts the rule itself says, by the name of the field
     * @param  ProfitBand|null  $band  of a tax on profit, the part of it the rate is charged on. Null
     *                                 where the rule names one that cannot be read, and for any other tax
     */
    private function __construct(
        public string $base,
        public string $treatment,
        public ?string $currency,
        public string $conversion,
        public array $stated,
        public ?ProfitBand $band = null,
    ) {}

    /** @param  array<string, mixed>  $outcome  of an approved rate, as stored */
    public static function of(array $outcome, string $tax): self
    {
        $fields = ['taxable_base', 'price_treatment', 'tax_currency', 'conversion_basis'];

        return new self(
            (string) ($outcome['taxable_base'] ?? RateBasis::of($outcome) ?? self::usualBase($tax)),
            (string) ($outcome['price_treatment'] ?? self::EXCLUSIVE),
            isset($outcome['tax_currency']) ? (string) $outcome['tax_currency'] : null,
            (string) ($outcome['conversion_basis'] ?? self::ON_THE_DAY),
            array_values(array_filter($fields, static fn (string $field): bool => isset($outcome[$field]))),
            $tax === TaxType::CORPORATE_INCOME ? ProfitBand::read($outcome['basis'] ?? null) : null,
        );
    }

    /** Whether the rate is charged on the whole of a profit, and not on a band of it or on words nobody can read. */
    public function isOnTheWholeProfit(): bool
    {
        return $this->band?->isTheWhole() ?? false;
    }

    /** What a rate of this tax is a share of where its rule does not say. */
    public static function usualBase(string $tax): string
    {
        foreach (self::BASES as $base => $taxes) {
            if (in_array($tax, $taxes, true)) {
                return $base;
            }
        }

        return self::SALE_PRICE;
    }

    /** Whether the rate is a share of what this platform works the tax out from. */
    public function isOnTheUsualBase(string $tax): bool
    {
        return $this->base === self::usualBase($tax);
    }

    public function holdsTheTax(): bool
    {
        return $this->treatment === self::INCLUSIVE;
    }

    /**
     * Why a rate cannot be applied to what is held here.
     *
     * @param  array{0: string, 1: string}  $rule  the one that states it, as a sentence names it in each language
     * @return array{0: string, 1: string}
     */
    public function whyNotApplied(array $rule): array
    {
        [$name, $nameAr] = self::nameOf($this->base);

        return [
            'The approved rule '.$rule[0].' charges this tax on '.$name.', and nothing recorded here gives that figure.',
            'تفرض القاعدة المعتمدة '.$rule[1].' هذه الضريبة على '.$nameAr.'، ولا يوجد في السجلات هنا ما يعطي هذا الرقم.',
        ];
    }

    /** @return array{0: string, 1: string} */
    public static function nameOf(string $base): array
    {
        return self::NAMES[$base];
    }

    /**
     * What is wrong with the terms a rate states, each taken with the others.
     *
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    public static function problemsWith(array $outcome): array
    {
        $tax = $outcome['tax'] ?? null;
        $base = $outcome['taxable_base'] ?? null;
        $problems = [];

        // A band with its ends the wrong way round, or without its currency, would never be charged.
        if (ProfitBand::isNamedIn($outcome['basis'] ?? null)) {
            if (ProfitBand::read($outcome['basis']) === null) {
                $problems[] = 'a_band_of_the_profit_cannot_be_read:basis';
            }

            if ((is_string($tax) && in_array($tax, TaxType::ALL, true) && $tax !== TaxType::CORPORATE_INCOME) || (is_string($base) && $base !== self::TAXABLE_PROFIT)) {
                $problems[] = 'a_band_of_the_profit_is_for_the_tax_on_it:basis';
            }
        }

        // A share of the input tax, or of a cost put back onto the profit, says what it is a share
        // of already.
        $ofSomethingElse = RateBasis::of($outcome) !== null;

        foreach (['taxable_base', 'price_treatment'] as $field) {
            if (isset($outcome[$field]) && $ofSomethingElse) {
                $problems[] = 'this_rate_already_says_what_it_is_a_share_of:'.$field;
            }
        }

        if (is_string($base) && is_string($tax) && isset(self::BASES[$base]) && ! in_array($tax, self::BASES[$base], true)) {
            $problems[] = 'this_tax_is_not_charged_on_that:taxable_base';
        }

        if (isset($outcome['price_treatment']) && is_string($tax) && in_array($tax, TaxType::ALL, true) && ! in_array($tax, self::BASES[self::SALE_PRICE], true)) {
            $problems[] = 'only_a_tax_on_sales_can_be_in_the_price:price_treatment';
        }

        // An amount for each person or each document is stated in a currency of its own.
        if (isset($outcome['tax_currency'], $outcome['unit']) && $outcome['unit'] !== 'percent') {
            $problems[] = 'a_tax_currency_is_for_a_percentage:tax_currency';
        }

        return $problems;
    }
}
