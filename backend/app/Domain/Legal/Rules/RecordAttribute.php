<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\OnTheGround;
use App\Domain\Legal\Products\ProductComplianceVocabulary;

/**
 * What a rule may ask about one record a person keeps here, declared once and closed.
 *
 * A fact is about the legal entity, a derived figure is about its books and a sale is one invoice
 * line. A product's file in a market, a supply that crosses a border, a presence in a country and a
 * payment between related parties are none of those: each is a record somebody entered, and a rule
 * about it needs to say which field of which record it reads. So `record` is a fifth source and this
 * is its catalogue.
 *
 * Every attribute belongs to one subject. A rule that mixes two subjects is refused when it is
 * written, because no record could ever answer both halves and the rule would read `unknown` for
 * ever with nothing to say why.
 */
final class RecordAttribute
{
    /** The records a rule may be asked about. */
    public const PRODUCT_FILE = 'product_file';

    public const CROSSING = 'crossing';

    public const PRESENCE = 'presence';

    public const PAYMENT = 'payment';

    /** @var list<string> */
    public const SUBJECTS = [self::PRODUCT_FILE, self::CROSSING, self::PRESENCE, self::PAYMENT];

    /** The product's file in one market. */
    public const CLASSIFICATION_SCHEME = 'classification_scheme';

    public const CLASSIFICATION_CODE = 'classification_code';

    public const PRODUCT_ROLE = 'product_role';

    /** One supply, or one class of supply, and where each part of it happens. */
    public const SUPPLY_KIND = 'supply_kind';

    public const SUPPLIER_COUNTRY = 'supplier_country';

    public const CUSTOMER_COUNTRY = 'customer_country';

    public const STORAGE_COUNTRY = 'storage_country';

    public const DISPATCH_COUNTRY = 'dispatch_country';

    public const DESTINATION_COUNTRY = 'destination_country';

    public const CUSTOMER_IS_A_BUSINESS = 'customer_is_a_business';

    public const DATA_CATEGORY = 'data_category';

    /** Where the supply was settled to be taxed, and whether the entity was registered there on the day. */
    public const PLACE_OF_SUPPLY_COUNTRY = 'place_of_supply_country';

    public const IS_REGISTERED_THERE = 'is_registered_there';

    /** What an entity has on the ground in one country. */
    public const PRESENCE_KIND = 'presence_kind';

    public const HAS_PREMISES = 'has_premises';

    public const PERSONNEL_COUNT = 'personnel_count';

    public const DAYS_PRESENT = 'days_present';

    public const AGENT_CONCLUDES_CONTRACTS = 'agent_concludes_contracts';

    /** One payment to a related party or across a border. */
    public const PAYMENT_KIND = 'payment_kind';

    public const PAYER_COUNTRY = 'payer_country';

    public const RECIPIENT_COUNTRY = 'recipient_country';

    public const RECIPIENT_SHAREHOLDING = 'recipient_shareholding_percent';

    public const RECIPIENT_IS_BENEFICIAL_OWNER = 'recipient_is_beneficial_owner';

    /**
     * Every attribute: what it is a field of, the type it answers, its declared vocabulary where it
     * has one, its unit where the meaning fixes one, whether a trace must mask it, and where it is
     * read from.
     *
     * A shareholding and a beneficial owner are masked for the reason the entity's own facts of
     * those kinds are: a stored trace is served to anybody who may open the centre.
     *
     * @return array<string, array{subject: string, type: string, values: list<string>, unit: ?string, protected: bool, read_from: string}>
     */
    public static function catalogue(): array
    {
        $of = static fn (string $subject, string $type, string $readFrom, array $values = [], ?string $unit = null, bool $protected = false): array => [
            'subject' => $subject,
            'type' => $type,
            'values' => $values,
            'unit' => $unit,
            'protected' => $protected,
            'read_from' => $readFrom,
        ];

        return [
            self::CLASSIFICATION_SCHEME => $of(self::PRODUCT_FILE, RuleInputs::STRING, 'product_classifications.scheme'),
            self::CLASSIFICATION_CODE => $of(self::PRODUCT_FILE, RuleInputs::STRING, 'product_classifications.code'),
            self::PRODUCT_ROLE => $of(self::PRODUCT_FILE, RuleInputs::STRING, 'product_compliance_profiles.role', ProductComplianceVocabulary::ROLES),

            self::SUPPLY_KIND => $of(self::CROSSING, RuleInputs::STRING, 'cross_border_facts.supply_kind, or the dated classification of the product', CrossBorderVocabulary::SUPPLY_KINDS),
            self::SUPPLIER_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'cross_border_facts.supplier_country'),
            self::CUSTOMER_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'cross_border_facts.customer_country'),
            self::STORAGE_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'cross_border_facts.storage_country'),
            self::DISPATCH_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'cross_border_facts.dispatch_country'),
            self::DESTINATION_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'cross_border_facts.destination_country'),
            self::CUSTOMER_IS_A_BUSINESS => $of(self::CROSSING, RuleInputs::BOOLEAN, 'cross_border_facts.customer_is_a_business'),
            self::DATA_CATEGORY => $of(self::CROSSING, RuleInputs::STRING, 'cross_border_facts.data_category', CrossBorderVocabulary::DATA_CATEGORIES),
            self::PLACE_OF_SUPPLY_COUNTRY => $of(self::CROSSING, RuleInputs::COUNTRY_CODE, 'the country a sale was settled to fall under, where it is asked about a sale abroad'),
            self::IS_REGISTERED_THERE => $of(self::CROSSING, RuleInputs::BOOLEAN, 'legal_entity_registrations, on the day of the sale'),

            self::PRESENCE_KIND => $of(self::PRESENCE, RuleInputs::STRING, 'cross_border_presences.kind', OnTheGround::KINDS),
            self::HAS_PREMISES => $of(self::PRESENCE, RuleInputs::BOOLEAN, 'cross_border_presences.has_premises'),
            self::PERSONNEL_COUNT => $of(self::PRESENCE, RuleInputs::INTEGER, 'cross_border_presences.personnel_count'),
            self::DAYS_PRESENT => $of(self::PRESENCE, RuleInputs::INTEGER, 'cross_border_presences.days_present'),
            self::AGENT_CONCLUDES_CONTRACTS => $of(self::PRESENCE, RuleInputs::BOOLEAN, 'cross_border_presences.agent_concludes_contracts'),

            self::PAYMENT_KIND => $of(self::PAYMENT, RuleInputs::STRING, 'the kind of payment being asked about', CrossBorderVocabulary::PAYMENT_KINDS),
            self::PAYER_COUNTRY => $of(self::PAYMENT, RuleInputs::COUNTRY_CODE, 'the paying entity\'s country of registration'),
            self::RECIPIENT_COUNTRY => $of(self::PAYMENT, RuleInputs::COUNTRY_CODE, 'the recipient\'s verified tax residency'),
            self::RECIPIENT_SHAREHOLDING => $of(self::PAYMENT, RuleInputs::DECIMAL, 'the recipient\'s verified shareholding in the payer', unit: 'percent', protected: true),
            self::RECIPIENT_IS_BENEFICIAL_OWNER => $of(self::PAYMENT, RuleInputs::BOOLEAN, 'whether a verified beneficial-ownership fact names the recipient', protected: true),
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

    public static function typeOf(string $key): ?string
    {
        return self::catalogue()[$key]['type'] ?? null;
    }

    public static function subjectOf(string $key): ?string
    {
        return self::catalogue()[$key]['subject'] ?? null;
    }

    public static function unitOf(string $key): ?string
    {
        return self::catalogue()[$key]['unit'] ?? null;
    }

    /** One attribute answers one type, checked rather than coerced. */
    public static function answersType(string $key, string $type): bool
    {
        return self::typeOf($key) === $type;
    }

    /** Whether a trace may never show what this attribute held. */
    public static function isProtected(string $key): bool
    {
        return self::catalogue()[$key]['protected'] ?? false;
    }

    /**
     * The one kind of record a rule's inputs ask about, or null where it asks about none.
     *
     * @param  array<string, mixed>  $declared  the rule version's `inputs`, as stored
     */
    public static function subjectAskedOf(array $declared): ?string
    {
        foreach ($declared as $input) {
            if (is_array($input) && ($input['source'] ?? null) === RuleInputs::FROM_RECORD) {
                return self::subjectOf((string) ($input['record_key'] ?? ''));
            }
        }

        return null;
    }
}
