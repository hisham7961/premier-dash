<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * The facts V4 §5 asks onboarding to capture, declared once.
 *
 * §5 lists them: "country, state/emirate/free zone, entity form, tax classification/residency,
 * formation date, shareholders and dated ownership percentages, UBO, licensed and actual
 * activities, markets, customer/supplier countries, employees, branches, warehouses,
 * bank/accounting sources, tax registrations, fiscal periods, licenses/certificates and assigned
 * advisors."
 *
 * The ones that identify the entity are columns on `legal_entities`; branches and registrations
 * have tables of their own, because each carries dates and relationships a key-value row cannot.
 * The rest are rows in `legal_entity_facts`, and this class is what makes that table typed rather
 * than a bag: it declares the keys that exist, the shape each value must have, and — the part that
 * matters most — which of them are sensitive.
 *
 * ## Sensitivity is derived here and stored nowhere
 *
 * §5: "Protect beneficial owner, bank and advisor data with field-level access and masking."
 *
 * The obvious implementation is an `is_sensitive` column, and it is the wrong one. A column can be
 * written `false` — by an import, by a seeder, by a controller whose author did not know — and the
 * row is then served to a reader holding only `legal.view`. Derived from the key, a shareholding is
 * masked because of what it is, by every reader, forever, and a new key is sensitive or not at the
 * moment somebody declares it rather than at the moment somebody writes a row.
 *
 * `LegalFactKeyTest` holds the catalogue from the other side: every key string appearing anywhere
 * in the codebase must be declared here, so a typo is a red test rather than a fact nobody can read
 * back.
 */
final class LegalFactKey
{
    public const SHAREHOLDER = 'shareholder';

    public const ULTIMATE_BENEFICIAL_OWNER = 'ultimate_beneficial_owner';

    public const DIRECTOR = 'director';

    public const BANK_ACCOUNT = 'bank_account';

    public const ACCOUNTING_SOURCE = 'accounting_source';

    public const ASSIGNED_ADVISOR = 'assigned_advisor';

    public const LICENSED_ACTIVITY = 'licensed_activity';

    public const ACTUAL_ACTIVITY = 'actual_activity';

    public const MARKET = 'market';

    public const CUSTOMER_COUNTRY = 'customer_country';

    public const SUPPLIER_COUNTRY = 'supplier_country';

    public const EMPLOYEE_COUNT = 'employee_count';

    public const TAX_CLASSIFICATION = 'tax_classification';

    /**
     * One place that treats the entity as its tax resident, and on what basis.
     *
     * A row each, because two countries may both claim it for the same year and neither claim is a
     * correction of the other. `legal_entities.tax_residency_country` holds one and cannot say so.
     */
    public const TAX_RESIDENCY = 'tax_residency';

    public const FISCAL_PERIOD = 'fiscal_period';

    /** Where the law writes to the company, which is often not where it works. */
    public const REGISTERED_ADDRESS = 'registered_address';

    public const LICENCE = 'licence';

    public const CERTIFICATE = 'certificate';

    public const RELATED_PARTY = 'related_party';

    /**
     * What the company's share capital is, as last recorded.
     *
     * Added with §18's governance acts, which need somewhere to put the figure a capital change
     * changes. One state over time rather than one row per thing: a company has one share capital
     * and a history of revisions, not several capitals.
     */
    public const SHARE_CAPITAL = 'share_capital';

    /**
     * Something the company does not have: a registration of one kind, a branch, a warehouse.
     *
     * A register that holds none says nothing about whether there is one. Somebody has to say it,
     * from a day and on their word, before a rule may take it for a no.
     */
    public const HAS_NONE = 'has_none';

    /** Where {@see self::HAS_NONE} holds, when it is for one country and not for all of them. */
    public const IN_ONE_COUNTRY = 'in_one_country';

    /**
     * What a document says about itself: a number printed on it, a date, a name, a length of time, an
     * amount of money.
     *
     * Rows of the same table and not of this catalogue. They are statements about a piece of paper
     * and not about the company, so they are never offered on the entity's own form, `problemsWith()`
     * refuses one written there, and `isSensitive()` answers yes for each because it says yes to
     * anything this catalogue does not hold. {@see self::documentShape()} is their shape.
     */
    public const DOCUMENT_IDENTIFIER = 'document_identifier';

    public const DOCUMENT_DATE = 'document_date';

    public const DOCUMENT_PARTY = 'document_party';

    public const DOCUMENT_PERIOD = 'document_period';

    public const DOCUMENT_AMOUNT = 'document_amount';

    /** @var list<string> */
    public const READ_FROM_DOCUMENTS = [
        self::DOCUMENT_IDENTIFIER, self::DOCUMENT_DATE, self::DOCUMENT_PARTY, self::DOCUMENT_PERIOD, self::DOCUMENT_AMOUNT,
    ];

    /** Provenances, in the order §5 lists them. See the migration for why they stay apart. */
    public const OBSERVED = 'observed';

    public const ASSERTED = 'asserted';

    public const AI_PROPOSED = 'ai_proposed';

    public const VERIFIED = 'verified';

    public const PROVENANCES = [self::OBSERVED, self::ASSERTED, self::AI_PROPOSED, self::VERIFIED];

    /**
     * The provenances an engine may compute from.
     *
     * §7: the AI "may not directly activate rules or produce an authoritative unreviewed statutory
     * calculation". A proposal that joined the fact set would be exactly that one step removed — an
     * obligation would appear, resting on a shareholding a model extracted, with nothing on the
     * screen saying so. A proposal becomes a fact when a person records one.
     */
    public const AUTHORITATIVE = [self::OBSERVED, self::ASSERTED, self::VERIFIED];

    /**
     * The facts a legal conclusion may only be drawn from once somebody has verified them.
     *
     * §15 asks that applicability resolve "from the verified activity and market facts on the legal
     * entity", and that an activity "claimed but not verified" yield `unknown` with a stated reason
     * rather than an answer. These five are the ones it names: what the entity is licensed to do,
     * what it actually does, and the markets and counterparty countries that decide whose law
     * applies to it.
     *
     * The distinction matters because of what sits on the other side of it. An owner typing
     * "cosmetics importer" into onboarding is `asserted`: it is the best thing the platform knows
     * and it is worth recording, but a cosmetics obligation derived from it would be an obligation
     * resting on a sentence somebody typed. `verified` means a person checked it against the
     * licence. So an assertion still makes the question *askable* — the obligation is recorded, as
     * `unknown`, naming what is missing — and never makes it answerable.
     *
     * Every other kind keeps the ordinary `AUTHORITATIVE` standard. A recorded employee count or
     * fiscal period is an administrative fact about the entity rather than a claim about its legal
     * character, and holding those to verification would make almost every obligation unknown for
     * almost every entity, which is a different kind of dishonesty.
     *
     * Note what this is NOT: a relaxation anywhere. `AI_PROPOSED` is excluded from both lists, and
     * this one is a strict subset of `AUTHORITATIVE`, which `LegalFactKeyTest` holds it to.
     */
    public const NEEDS_VERIFICATION = [
        self::LICENSED_ACTIVITY,
        self::ACTUAL_ACTIVITY,
        self::MARKET,
        self::CUSTOMER_COUNTRY,
        self::SUPPLIER_COUNTRY,
    ];

    /** Whether a legal conclusion from this kind of fact waits for somebody to verify it. */
    public static function needsVerification(string $key): bool
    {
        return in_array($key, self::NEEDS_VERIFICATION, true);
    }

    /**
     * key => [sensitive, the value's required fields, its optional fields]
     *
     * Shapes are checked rather than coerced. §5 asks to "Validate changes with effective dates,
     * evidence and version history", and a value silently coerced into shape is a validation that
     * reported success having changed what the owner entered.
     *
     * @return array<string, array{0: bool, 1: list<string>, 2: list<string>}>
     */
    public static function catalogue(): array
    {
        return [
            // §5's protected four. A shareholding, a beneficial owner, a bank account and an
            // advisor: who owns this business, where its money is, and who advises it.
            self::SHAREHOLDER => [true, ['name', 'percentage'], ['share_class', 'country', 'is_entity', 'identifier', 'holder_entity_id']],
            // The threshold is named by the approved rule that states it. There is no figure here to
            // type one into.
            self::ULTIMATE_BENEFICIAL_OWNER => [true, ['name'], ['percentage', 'nationality', 'identifier', 'control', 'basis', 'threshold_rule_version_id']],
            self::DIRECTOR => [true, ['name'], ['role', 'nationality', 'appointed_on', 'identifier']],
            self::BANK_ACCOUNT => [true, ['bank_name'], ['account_label', 'country', 'jurisdiction_code', 'currency', 'identifier', 'iban_last4', 'status']],
            self::ACCOUNTING_SOURCE => [true, ['label'], ['kind', 'note']],
            self::ASSIGNED_ADVISOR => [true, ['name'], ['role', 'user_id', 'firm', 'discipline', 'email', 'engaged_on']],

            // Everything else: what the business does and where. Disclosive in aggregate, which is
            // why the entity itself is behind `legal.view`, but not the kind of fact §5 singles out
            // for masking.
            self::LICENSED_ACTIVITY => [false, ['label'], ['code', 'classification', 'authority', 'jurisdiction_code']],
            self::ACTUAL_ACTIVITY => [false, ['label'], ['code', 'classification', 'evidence', 'jurisdiction_code']],
            // A region inside the country, by the code the jurisdiction registry gives it: an
            // emirate or a free zone can ask for what the country above it does not.
            self::MARKET => [false, ['country'], ['jurisdiction_code', 'channel', 'since']],
            self::CUSTOMER_COUNTRY => [false, ['country'], ['jurisdiction_code', 'share_note']],
            self::SUPPLIER_COUNTRY => [false, ['country'], ['jurisdiction_code', 'share_note']],
            self::EMPLOYEE_COUNT => [false, ['count'], ['basis', 'jurisdiction_code']],
            self::TAX_CLASSIFICATION => [false, ['classification'], ['authority', 'basis', 'jurisdiction_code']],
            self::TAX_RESIDENCY => [false, ['country'], ['basis', 'jurisdiction_code']],
            // `first_from` and `first_to` are the bounds of the first period where they are not a
            // full year: a company formed in June, or one that chose eighteen months.
            self::FISCAL_PERIOD => [false, ['start_month', 'start_day'], ['basis', 'grain', 'first_from', 'first_to']],
            self::REGISTERED_ADDRESS => [false, ['address'], ['address_ar', 'country', 'jurisdiction_code']],
            self::LICENCE => [false, ['label'], ['number', 'authority', 'jurisdiction_code', 'scope', 'issued_on', 'expires_on', 'renewal_state']],
            self::CERTIFICATE => [false, ['label'], ['number', 'authority', 'jurisdiction_code', 'scope', 'issued_on', 'expires_on', 'renewal_state']],
            // Sensitive: a related party is as often a person as a company, and this holds their
            // name and the number of their identity document.
            self::RELATED_PARTY => [true, ['name'], ['relationship', 'country', 'identifier']],
            self::HAS_NONE => [false, ['what', 'where'], ['country', 'jurisdiction_code']],

            // Sensitive: the issued capital of a privately held company, beside the ownership
            // register it is divided by, is the company's valuation arithmetic. Both halves are
            // masked or neither is worth masking. `amount` is the issued capital of the class.
            //
            // Deliberately absent from `FactEvidence::ANSWERS`: a rule cannot threshold on it yet,
            // because the figure's unit is the company's own currency and `FIELD_UNITS` fixes one
            // unit per field. A rule asking for it is answered with a named gap rather than a
            // figure whose currency nobody checked, which is the whole standard that table holds.
            self::SHARE_CAPITAL => [true, ['amount', 'currency'], ['class', 'authorised_amount', 'paid_up_amount', 'shares', 'nominal_value']],
        ];
    }

    /**
     * The kinds that record one state over time, where the newest row in force is the answer.
     *
     * Everything else records one row per thing: four shareholders are four rows, and a second row
     * is a second thing rather than a correction of the first. The distinction is read off what
     * each kind *means* — a business has one employee count and several shareholders — and it
     * decides three separate things, which is why it lives on the catalogue rather than beside any
     * one of them: whether a scalar read is ambiguous, whether counting rows counts things or
     * revisions, and whether a set read means anything at all.
     *
     * @var list<string>
     */
    public const RECORDS_ONE_STATE = [
        self::EMPLOYEE_COUNT,
        self::TAX_CLASSIFICATION,
        self::FISCAL_PERIOD,
        self::SHARE_CAPITAL,
        self::REGISTERED_ADDRESS,
    ];

    /**
     * What tells one state from another, for the kinds that record one.
     *
     * A company has one capital for each class of share and one tax classification in each place, so
     * a new row of the same class or place replaces the last and a row of another does not.
     */
    private const ONE_STATE_FOR_EACH = [
        self::EMPLOYEE_COUNT => ['jurisdiction_code'],
        self::TAX_CLASSIFICATION => ['jurisdiction_code'],
        self::SHARE_CAPITAL => ['class'],
    ];

    /**
     * Whether these two values are of one state, so that the later replaces the earlier.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    public static function isTheSameState(string $key, array $one, array $other): bool
    {
        if (! self::recordsOneStateOverTime($key)) {
            return false;
        }

        foreach (self::ONE_STATE_FOR_EACH[$key] ?? [] as $field) {
            if (mb_strtolower(trim((string) ($one[$field] ?? ''))) !== mb_strtolower(trim((string) ($other[$field] ?? '')))) {
                return false;
            }
        }

        return true;
    }

    /**
     * What stands in a protected value's place, everywhere one is withheld.
     *
     * One definition, because a reader meeting a masked figure on the entity screen, in a rule's
     * trace and in an obligation's evidence is meeting one thing — and because a second spelling is
     * how one of those sites comes to show a value the others hide.
     */
    public const MASK = '•••';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    /**
     * The fields a value read off a document carries, or null for a key that is not one of those.
     *
     * @return list<string>|null
     */
    public static function documentShape(string $key): ?array
    {
        return match ($key) {
            self::DOCUMENT_IDENTIFIER => ['kind', 'number'],
            self::DOCUMENT_DATE => ['kind', 'date'],
            self::DOCUMENT_PARTY => ['role', 'name'],
            self::DOCUMENT_PERIOD => ['kind', 'days', 'day_type', 'runs_from'],
            self::DOCUMENT_AMOUNT => ['kind', 'amount', 'currency'],
            default => null,
        };
    }

    /** Whether this kind's rows are revisions of one state rather than one row per thing. */
    public static function recordsOneStateOverTime(string $key): bool
    {
        return in_array($key, self::RECORDS_ONE_STATE, true);
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::catalogue());
    }

    /**
     * Whether a fact of this kind is masked from a reader without
     * `legal.view_sensitive_parties`.
     *
     * Unknown keys are sensitive. A key nobody declared is a key nobody has classified, and the
     * safe reading of "I do not know whether this discloses the beneficial owners" is that it
     * might.
     */
    public static function isSensitive(string $key): bool
    {
        return self::catalogue()[$key][0] ?? true;
    }

    /** @return list<string> */
    public static function sensitiveKeys(): array
    {
        return array_keys(array_filter(self::catalogue(), static fn (array $spec): bool => $spec[0]));
    }

    /**
     * What is wrong with this value, or an empty list.
     *
     * Returns the problems rather than throwing, so a form can show all of them at once and an
     * import can report every bad row instead of stopping at the first. Same shape as the
     * handset's `draftUserProblems()`, for the same reason.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    public static function problemsWith(string $key, array $value): array
    {
        $spec = self::catalogue()[$key] ?? null;

        if ($spec === null) {
            return ['unknown_fact_key'];
        }

        [, $required, $optional] = $spec;

        $problems = [];

        foreach ($required as $field) {
            if (! array_key_exists($field, $value) || $value[$field] === null || $value[$field] === '') {
                $problems[] = 'missing:'.$field;
            }
        }

        $known = array_merge($required, $optional);

        foreach (array_keys($value) as $field) {
            if (! in_array($field, $known, true)) {
                $problems[] = 'unexpected:'.$field;
            }
        }

        // Whether each value is one its field can hold. The sum across shareholders is a separate
        // question, asked where every holding is known.
        array_push($problems, ...FactField::problemsWith($key, $value));

        if ($key === self::HAS_NONE && ($value['where'] ?? null) !== null) {
            $isInOne = $value['where'] === self::IN_ONE_COUNTRY;
            $names = array_filter(array_intersect_key($value, ['country' => true, 'jurisdiction_code' => true]), static fn (mixed $given): bool => $given !== null && $given !== '');

            if ($isInOne && ! isset($names['country'])) {
                $problems[] = 'missing:country';
            }

            if (! $isInOne && $names !== []) {
                // "Nowhere" with a country beside it says two things, and only one of them can be meant.
                $problems[] = 'a_place_is_for_one_country:'.array_key_first($names);
            }
        }

        return array_values(array_unique($problems));
    }
}
