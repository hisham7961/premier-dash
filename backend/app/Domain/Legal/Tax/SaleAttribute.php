<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleInputs;

/**
 * What this platform can honestly tell a rule about a sale — declared once, and closed.
 *
 * §10 asks for "versioned rules for taxable bases, tax-inclusive/exclusive treatment, rates,
 * thresholds ... relief/exclusions", and a rate rule is useless unless it can ask *what was
 * sold*. {@see RuleInputs} already declares three places an input's evidence can come from: a
 * recorded entity fact, a derived figure, or whatever the caller passed in. A sale is none of
 * those. It is read off the mirror, per line, and the trace has to be able to say so — "nobody
 * supplied it" and "Odoo records no category for this product" are different sentences and a
 * curator debugging a pack needs the second one.
 *
 * So `sale` is a fourth source, and this class is its catalogue: the attribute names a rule may
 * name, the type each answers, and — written down rather than inferred — exactly which column of
 * the mirror each is read from.
 *
 * ## The catalogue is closed because the alternative is a guess
 *
 * §7 forbids assumed classification. The tempting implementation is to let a rule ask about
 * anything and match it loosely against the product's text, so `product_category = 'food'` finds
 * a product called "Food colouring". That is how a reduced rate comes to be applied to a thing
 * nobody classified as reduced-rated. Every attribute here answers from a field Odoo's own
 * configuration fills, and an attribute a rule names that is not here is refused when the rule
 * is written — not at run time, when it would read `unknown` for ever with nothing to say why.
 *
 * ## What is deliberately not here
 *
 * **The tax actually charged on the line, and its rate.** Those are the recorded figure. A rate
 * rule that reads them estimates the tax from the tax, which is the recorded figure wearing an
 * estimate's name — the single substitution {@see TaxPosition} exists to prevent. An estimate
 * built that way would agree with the record always, and the agreement would mean nothing.
 *
 * **The line's price.** That is the base a rate is applied *to*, not evidence about which rate
 * applies. A rule that needs a monetary threshold declares a `derived` input, which arrives with
 * a provenance of its own.
 *
 * **Anything read out of free text.** The product's name is what the customer was told, edited
 * per invoice; the category is what somebody classified the product as. A rule asks the second.
 *
 * ## `fiscal_position` is the business's own classification, not the authority's
 *
 * Odoo's fiscal position is how *this business* decided which tax regime a customer falls under.
 * It is a recorded attribute of the document and not a derived figure, so a rule may read it —
 * but a pack that decides a statutory rate from it is deferring to the business's own mapping,
 * and the reviewer approving that rule is approving that deferral. Said here because the curator
 * writing the rule is the person who needs to know it.
 *
 * `SaleAttributeCoverageTest` holds this catalogue from the other side: every attribute declared
 * here is read by {@see SaleEvidence}, carries a label in both languages, and is answered from a
 * column that exists.
 */
final class SaleAttribute
{
    /**
     * The product's category path, as Odoo's own product configuration records it.
     *
     * `product_categories.complete_name` — the full path (`All / Saleable / Food`) rather than
     * the leaf, because a pack writing "reduced rate for food" needs to match a subtree and the
     * leaf alone cannot express one. A rule compares it with `starts_with` or `in`.
     */
    public const PRODUCT_CATEGORY = 'product_category';

    /**
     * Goods, a service, or a combination — Odoo's `product.template.type`, normalised.
     *
     * The one distinction almost every VAT regime draws, and the only one this mirror can answer
     * without interpretation. Normalised to a declared vocabulary so a pack is not written
     * against Odoo's internal spelling, which has changed across versions: `consu` became goods
     * when `product` and `consu` merged, and a pack naming `consu` would silently stop matching.
     */
    public const PRODUCT_KIND = 'product_kind';

    /** The product's internal reference, for a pack that names specific articles. */
    public const PRODUCT_REFERENCE = 'product_reference';

    /**
     * Where the customer is, from the partner record on the document.
     *
     * The ordinary basis for a zero-rated export. Read from the invoice's own partner and not
     * from the commercial parent, because the place of consumption is where the invoice went.
     */
    public const CUSTOMER_COUNTRY = 'customer_country';

    /** Where the selling company is: the place of supply, from `companies.country_code`. */
    public const SUPPLY_COUNTRY = 'supply_country';

    /**
     * Whether the customer is a business rather than an individual.
     *
     * Asked of whoever the contact on the document stands for, because an invoice may be made out to one
     * of the people of a business. Where the books do not say, it stays open.
     */
    public const CUSTOMER_IS_A_BUSINESS = 'customer_is_a_business';

    /**
     * Whether a tax number is recorded against the customer.
     *
     * Recorded, not validated. Odoo's `vat` field holds whatever was typed into it, and this
     * platform does not check it against a registry — so a rule reading this is reading "somebody
     * wrote a tax number here", which is what the field means and all it means. A reverse-charge
     * rule that needs a *verified* registration cannot be written from this, and that limit is
     * the honest one.
     */
    public const CUSTOMER_HAS_A_TAX_NUMBER = 'customer_has_a_tax_number';

    /** The fiscal position named on the document, by its Odoo name. */
    public const FISCAL_POSITION = 'fiscal_position';

    /** Goods, for {@see self::PRODUCT_KIND}. */
    public const KIND_GOODS = 'goods';

    /** A service, for {@see self::PRODUCT_KIND}. */
    public const KIND_SERVICE = 'service';

    /** Several products billed as one, for {@see self::PRODUCT_KIND}. */
    public const KIND_COMBINATION = 'combination';

    /**
     * Odoo's `product.template.type` as this catalogue names it.
     *
     * A value Odoo serves that is not in this map is not guessed at: the attribute answers
     * nothing and the rule reading it answers `unknown`, which is what a new Odoo product type
     * nobody has looked at should produce.
     *
     * @var array<string, string>
     */
    public const KINDS_FROM_ODOO = [
        'consu' => self::KIND_GOODS,
        'product' => self::KIND_GOODS,
        'service' => self::KIND_SERVICE,
        'combo' => self::KIND_COMBINATION,
    ];

    /**
     * Every attribute: its type, its declared vocabulary where it has one, and where it is read.
     *
     * The third element is prose for the reader of this file and for the curator's screen. It is
     * not machinery — {@see SaleEvidence} does the reading — but a catalogue that says what each
     * attribute *means* without saying where it comes from is how two people end up disagreeing
     * about whether `customer_country` is the invoice's partner or the commercial parent.
     *
     * @return array<string, array{type: string, values: list<string>, read_from: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::PRODUCT_CATEGORY => [
                'type' => RuleInputs::STRING,
                'values' => [],
                'read_from' => 'product_categories.complete_name, via the line\'s product',
            ],
            self::PRODUCT_KIND => [
                'type' => RuleInputs::STRING,
                'values' => [self::KIND_GOODS, self::KIND_SERVICE, self::KIND_COMBINATION],
                'read_from' => 'products.product_type, normalised',
            ],
            self::PRODUCT_REFERENCE => [
                'type' => RuleInputs::STRING,
                'values' => [],
                'read_from' => 'products.default_code',
            ],
            self::CUSTOMER_COUNTRY => [
                'type' => RuleInputs::COUNTRY_CODE,
                'values' => [],
                'read_from' => 'partners.country_code, via the invoice\'s partner',
            ],
            self::SUPPLY_COUNTRY => [
                'type' => RuleInputs::COUNTRY_CODE,
                'values' => [],
                'read_from' => 'companies.country_code',
            ],
            self::CUSTOMER_IS_A_BUSINESS => [
                'type' => RuleInputs::BOOLEAN,
                'values' => [],
                'read_from' => 'partners.is_company of whoever the invoice\'s partner stands for; open for a person with a tax number, or with neither that nor a country',
            ],
            self::CUSTOMER_HAS_A_TAX_NUMBER => [
                'type' => RuleInputs::BOOLEAN,
                'values' => [],
                'read_from' => 'whether partners.vat holds anything',
            ],
            self::FISCAL_POSITION => [
                'type' => RuleInputs::STRING,
                'values' => [],
                'read_from' => 'fiscal_positions.name, via the invoice',
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::catalogue());
    }

    /**
     * The type this attribute answers, or null where no such attribute is declared.
     */
    public static function typeOf(string $key): ?string
    {
        $declared = self::catalogue()[$key] ?? null;

        return $declared === null ? null : $declared['type'];
    }

    /**
     * Whether an input of this type can be answered by this attribute.
     *
     * One type per attribute, checked rather than coerced: a `decimal` input declaring
     * `product_category` is a rule that would compare a category path with `>`, and refusing it
     * when the rule is written is the whole purpose of a typed DSL.
     */
    public static function answersType(string $key, string $type): bool
    {
        return self::typeOf($key) === $type;
    }

    public static function nameOf(string $key, bool $arabic): string
    {
        [$en, $ar] = [
            self::PRODUCT_CATEGORY => ['category', 'الفئة'],
            self::PRODUCT_KIND => ['kind', 'النوع'],
            self::PRODUCT_REFERENCE => ['product', 'المنتج'],
            self::CUSTOMER_COUNTRY => ['customer country', 'دولة العميل'],
            self::SUPPLY_COUNTRY => ['supplied from', 'دولة التوريد'],
            self::CUSTOMER_IS_A_BUSINESS => ['customer is a business', 'العميل منشأة'],
            self::CUSTOMER_HAS_A_TAX_NUMBER => ['customer has a tax number', 'للعميل رقم ضريبي'],
            self::FISCAL_POSITION => ['fiscal position', 'الوضع الضريبي'],
        ][$key] ?? [$key, $key];

        return $arabic ? $ar : $en;
    }

    /**
     * A kind of sale in words, for a reader who is shown which rate applied to it.
     *
     * @param  array<string, mixed>  $attributes  what was read, by attribute key
     */
    public static function describe(array $attributes, bool $arabic): string
    {
        $said = [];

        foreach ($attributes as $key => $value) {
            $said[] = self::nameOf((string) $key, $arabic).': '.match (true) {
                is_bool($value) => $value ? ($arabic ? 'نعم' : 'yes') : ($arabic ? 'لا' : 'no'),
                $value === null || $value === '' => $arabic ? 'غير مسجَّل' : 'not recorded',
                in_array($key, [self::CUSTOMER_COUNTRY, self::SUPPLY_COUNTRY], true) => \Locale::getDisplayRegion('-'.$value, $arabic ? 'ar' : 'en') ?: (string) $value,
                default => (string) $value,
            };
        }

        return $said === [] ? ($arabic ? 'كل المبيعات' : 'All sales') : ucfirst(implode($arabic ? '؛ ' : '; ', $said));
    }
}
