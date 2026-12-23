<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\FigureName;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Derived\StateInTheBooks;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Products\ProductRequirement;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Worded;

/**
 * Everything a rule may be made of, in words, so that whoever writes one chooses and never types a
 * code.
 *
 * Put together from the lists the validators themselves read. A condition, a record or a kind of
 * result added there is on offer here, and nothing is offered that would then be refused.
 */
final class RuleGrammar
{
    /** Shown with the figure it counts, and asked for beside it. */
    private const EVERY = ['frequency', 'recurs'];

    /** The list of what a percentage may be a share of, by the kind of rule that states one. */
    private const SHARE_OF = [RuleOutcome::RATE => 'rate_share', RuleOutcome::PENALTY => 'penalty_share'];

    /** The fields of a rule that say so. */
    private const SHARES = ['rate_share', 'penalty_share', 'taxable_base'];

    /**
     * What is asked only beside certain answers to another question, and whether it has to be answered then.
     *
     * @var array<string, array<string, array{field: string, is: list<string>, needed: bool}>>
     */
    private const BESIDE = [
        RuleOutcome::PROFIT_DIVISION => [
            'sales_parts' => self::BY_SHARES, 'wages_parts' => self::BY_SHARES, 'property_parts' => self::BY_SHARES, 'people_parts' => self::BY_SHARES,
            'divided_when' => ['needed' => true] + self::BY_SHARES,
        ],
        RuleOutcome::DOUBLE_TAX_RELIEF => [
            'left_out_percent' => ['field' => 'relief_method', 'is' => [DoubleTaxRelief::EXEMPTION], 'needed' => true],
            'losses_too' => ['field' => 'relief_method', 'is' => [DoubleTaxRelief::EXEMPTION], 'needed' => false],
            'credit_limit' => ['field' => 'relief_method', 'is' => [DoubleTaxRelief::CREDIT], 'needed' => true],
            'income_counted' => ['field' => 'credit_limit', 'is' => [DoubleTaxRelief::LIMITED], 'needed' => true],
            'limited_for' => ['field' => 'credit_limit', 'is' => [DoubleTaxRelief::LIMITED], 'needed' => true],
        ],
    ];

    private const BY_SHARES = ['field' => 'divided_by', 'is' => [ProfitDivision::SHARES], 'needed' => false];

    /** @return array<string, mixed> */
    public static function offered(): array
    {
        return [
            'kinds' => array_map(self::kind(...), RuleOutcome::KINDS),
            'operators' => RuleWords::offered('operator', RuleExpression::OPERATORS),
            'comparisons' => RuleWords::offered('comparison', RuleExpression::COMPARISONS),
            'comparisons_of_days' => RuleWords::offered('comparison_of_days', RuleExpression::COMPARISONS),
            'types' => RuleWords::offered('type', RuleInputs::TYPES),
            'sources' => RuleWords::offered('source', RuleInputs::SOURCES),
            'readings' => RuleWords::offered('reads', RuleInputs::READINGS),
            'order_ends' => RuleWords::offered('order_end', Ordering::ENDS),
            // A sum of money is counted in a currency, which is typed beside it.
            'units' => RuleWords::offered('unit', RuleInputs::UNITS),
            'windows' => array_map(static fn (string $one): array => ['code' => $one, ...RuleWords::period($one)], DerivedFigure::WINDOWS),
            // The states, emirates and governorates on record, for a figure that is of one of them.
            'states' => StateInTheBooks::offered(),
            // The part of what was sold or bought a figure can be kept to, and how it then reads.
            'parts' => array_map(static fn (string $of): array => [
                'code' => $of, ...RuleWords::say('part_of_trade.'.$of), 'named' => RuleWords::say('kept_to.'.$of),
            ], PartOfTrade::ALL),
            // What a company can be registered for, where that or a place of its own is asked about,
            // and the forms the rules on file describe, for a rule that asks about the company itself.
            'registrations' => RuleWords::offered('registered_for', LegalRegistrationKind::KNOWN),
            'wheres' => RuleWords::offered('entity_where_asked', EntityAttribute::WHERES),
            'forms' => array_map(static fn (array $form): array => [
                'code' => $form['code'], 'en' => $form['name'], 'ar' => $form['name_ar'],
                'country' => $form['country'], 'is_invented' => $form['is_invented'],
            ], FormsOfCompany::onFile()),
            'records' => [
                RuleInputs::FROM_FACT => self::facts(),
                RuleInputs::FROM_DERIVED => self::figures(),
                RuleInputs::FROM_SALE => self::sale(),
                RuleInputs::FROM_RECORD => self::items(),
                RuleInputs::FROM_ENTITY => self::theCompany(),
            ],
            'lists' => self::lists(),
            // What a cross-border question may be answered with, and what may be asked of a product.
            'answers' => array_map(static fn (array $codes): array => RuleWords::offered('cross_border_answer', $codes), CrossBorderVocabulary::ANSWERS),
            'demands' => array_map(static fn (array $codes): array => RuleWords::offered('product_requirement', $codes), ProductRequirement::ALLOWED),
        ];
    }

    /** @return array<string, mixed> one kind of rule, with the parts of what it gives */
    private static function kind(string $kind): array
    {
        $fields = [];
        $all = RuleOutcome::fieldsFor($kind);
        // The last of the fields that say what a percentage is a share of, which are asked for as one.
        $share = array_key_last(array_filter($all, static fn (array $declared): bool => in_array($declared['type'], self::SHARES, true)));

        foreach ($all as $field => $declared) {
            // The same words in Arabic are asked for beside the English ones, not as a second question.
            if (str_ends_with($field, '_ar') && isset($all[substr($field, 0, -3)])) {
                continue;
            }

            $type = (string) $declared['type'];

            if (in_array($type, self::SHARES, true)) {
                if ($field === $share) {
                    $fields[] = self::share($kind, $all);
                }

                continue;
            }

            // A few are hinted at by what they hold, because the same word is asked for in another kind of rule.
            $about = in_array($type, ['form_code', 'limit_conversion'], true) ? $type : $field;
            $hint = trans()->has('legal_rules.field_hint.'.$about, 'en') ? RuleWords::say('field_hint.'.$about) : null;

            $fields[] = [
                'field' => $field,
                'type' => $type,
                'required' => (bool) $declared['required'],
                'label' => RuleWords::field($field, $type),
                'hint' => $hint,
                'in_both_languages' => isset($all[$field.'_ar']),
                'list' => match (true) {
                    in_array($field, self::EVERY, true) => 'every',
                    $kind === RuleOutcome::CROSS_BORDER_TREATMENT && $field === 'answer' => 'answers',
                    $field === 'requirement' => 'demands',
                    default => array_key_exists($type, self::lists()) ? $type : null,
                },
                'beside' => self::BESIDE[$kind][$field] ?? null,
            ];
        }

        return ['code' => $kind, ...RuleWords::say('kind.'.$kind), 'fields' => $fields];
    }

    /**
     * What a percentage is a share of: one question, whichever field of the rule its answer is kept in.
     *
     * @param  array<string, array{type: string, required: bool}>  $all  the fields of this kind
     * @return array<string, mixed>
     */
    private static function share(string $kind, array $all): array
    {
        return [
            'field' => ShareOf::FIELD,
            'type' => ShareOf::FIELD,
            'required' => false,
            'label' => RuleWords::say('field.'.ShareOf::FIELD),
            'hint' => RuleWords::say('field_hint.'.self::SHARE_OF[$kind]),
            'in_both_languages' => false,
            'list' => self::SHARE_OF[$kind],
            'writes' => array_keys(array_filter($all, static fn (array $declared): bool => in_array($declared['type'], self::SHARES, true))),
        ];
    }

    /** @return array<string, list<array<string, mixed>>> each with its `code` and its words, by the type of a field */
    private static function lists(): array
    {
        static $lists = [];

        return $lists[app()->getLocale()] ??= [
            'period' => array_map(static fn (string $one): array => ['code' => $one, ...RuleWords::period($one)], RuleOutcome::PERIODS),
            'every' => array_map(static fn (string $one): array => ['code' => $one, ...RuleWords::period($one, 'every')], RuleOutcome::PERIODS),
            'anchor' => array_map(static fn (string $one): array => Worded::of('anchor', $one), RuleOutcome::ANCHORS),
            'day_off' => RuleWords::offered('day_off', RuleOutcome::DAY_OFF_MOVES),
            'cost_kind' => RuleWords::offered('cost_kind', RuleOutcome::COSTS),
            'carry_term' => RuleWords::offered('carry_term', RuleOutcome::CARRY_TERMS),
            'part_period' => RuleWords::offered('part_of_a_period', RuleOutcome::PART_PERIODS),
            'breach' => RuleWords::offered('breach', RuleOutcome::BREACHES),
            'body' => RuleWords::offered('body', GovernanceActKind::BODIES),
            'product_subject' => RuleWords::offered('product_subject', ProductRequirement::SUBJECTS),
            'cross_border_question' => RuleWords::offered('cross_border_question', CrossBorderVocabulary::QUESTIONS),
            'price_treatment' => RuleWords::offered('price_treatment', RateTerms::PRICE_TREATMENTS),
            'conversion_basis' => RuleWords::offered('conversion', RateTerms::CONVERSIONS),
            // Which of them need the day beside them, so that a form asks for it with those and no other.
            'limit_conversion' => array_map(static fn (array $one): array => [
                ...$one, 'names_a_day' => in_array($one['code'], LimitCurrency::OF_A_NAMED_DAY, true),
            ], RuleWords::offered('conversion', LimitCurrency::CONVERSIONS)),
            'relief_treatment' => RuleWords::offered('relief', TaxRelief::TREATMENTS),
            'duty_event' => RuleWords::offered('event', DutyEvent::ALL),
            'renewable' => RuleWords::offered('renewable', DutyEvent::RENEWABLE),
            ...array_combine(array_values(self::SHARE_OF), array_map(ShareOf::offered(...), array_keys(self::SHARE_OF))),
            'division' => RuleWords::offered('division', ProfitDivision::WAYS),
            'division_moment' => RuleWords::offered('division_moment', ProfitDivision::MOMENTS),
            'relief_method' => RuleWords::offered('relief_method', DoubleTaxRelief::METHODS),
            'credit_limit' => RuleWords::offered('credit_limit', DoubleTaxRelief::LIMITS),
            'income_counted' => RuleWords::offered('income_counted', DoubleTaxRelief::INCOMES),
            'limited_for' => RuleWords::offered('limited_for', DoubleTaxRelief::REACHES),
            'tax_type' => self::keyed(RuleCitation::taxes()),
            // What a limit can be measured on: what the books add up to, and what was sold where.
            'derived_key' => array_map(
                static fn (string $key): array => ['code' => $key, ...(array) FigureName::ofTheLaw($key)], [...DerivedFigure::all(), ...DealingFigure::limits()],
            ),
        ];
    }

    /** @return list<array<string, mixed>> every kind of record about an entity, by the answers it can give */
    private static function facts(): array
    {
        $offered = [];

        foreach (LegalFactKey::all() as $key) {
            $types = FactEvidence::typesOf($key);

            if ($types === []) {
                continue;
            }

            $offered[] = [
                'code' => $key,
                'en' => (string) __('legal_entities.asked.'.$key, locale: 'en'),
                'ar' => (string) __('legal_entities.asked.'.$key, locale: 'ar'),
                'types' => array_map(static fn (string $type): array => ['code' => $type, ...RuleWords::fact($key, $type)], $types),
                // One of these holds a row for each thing, so all of them can be asked about at once,
                // except where the record is protected.
                'many' => ! LegalFactKey::recordsOneStateOverTime($key) && ! LegalFactKey::isSensitive($key),
                'protected' => LegalFactKey::isSensitive($key),
            ];
        }

        return $offered;
    }

    /** @return list<array<string, mixed>> what the platform works out, whether it is over a window, whether it is of one country or state, and what it can be kept to */
    private static function figures(): array
    {
        $one = static fn (string $key, bool $over, ?string $unit): array => [
            'code' => $key, ...(array) FigureName::of($key), 'type' => RuleInputs::DECIMAL,
            'over' => $over, 'unit' => $unit, 'country' => DealingFigure::namesACountry($key), 'state' => DealingFigure::namesAState($key),
            'parts' => PartOfTrade::offeredFor($key),
        ];

        return [
            ...array_map(
                static fn (string $key): array => $one($key, ! DealingFigure::isOfADay($key), DealingFigure::isANumber($key) ? 'count' : null),
                [...DerivedFigure::all(), ...array_keys(DealingFigure::catalogue())],
            ),
            ...array_map(static fn (string $key): array => $one($key, false, OwnershipFigure::UNIT), array_keys(OwnershipFigure::catalogue())),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function sale(): array
    {
        return array_map(static fn (string $key): array => [
            'code' => $key,
            'en' => ucfirst(SaleAttribute::nameOf($key, false)),
            'ar' => SaleAttribute::nameOf($key, true),
            'type' => SaleAttribute::catalogue()[$key]['type'],
            'values' => self::named(SaleAttribute::catalogue()[$key]['values'], ['sale_key' => $key]),
        ], SaleAttribute::all());
    }

    /** @return list<array<string, mixed>> */
    private static function items(): array
    {
        return array_map(static function (string $key): array {
            $attribute = RecordAttribute::catalogue()[$key];

            return [
                'code' => $key,
                ...RuleWords::say('record.'.$key),
                'type' => $attribute['type'],
                'unit' => $attribute['unit'],
                'subject' => ['code' => $attribute['subject'], ...RuleWords::say('subject.'.$attribute['subject'])],
                'values' => self::named($attribute['values'], ['record_key' => $key]),
            ];
        }, RecordAttribute::all());
    }

    /** @return list<array<string, mixed>> what is asked of the company itself, whether somewhere, and whether of a registration */
    private static function theCompany(): array
    {
        return array_map(
            static fn (string $key): array => ['code' => $key, ...RuleWords::say('entity_asked.'.$key), ...EntityAttribute::catalogue()[$key]],
            EntityAttribute::all(),
        );
    }

    /**
     * @param  list<string>  $values
     * @param  array<string, string>  $spec  the field that holds them
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function named(array $values, array $spec): array
    {
        return array_map(static function (string $value) use ($spec): array {
            $called = CodedValue::named($value, $spec) ?? ['en' => $value, 'ar' => $value];

            return ['code' => $value, 'en' => ucfirst($called['en']), 'ar' => $called['ar']];
        }, $values);
    }

    /**
     * @param  array<string, array{en: string, ar: string}>  $words
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function keyed(array $words): array
    {
        $offered = [];

        foreach ($words as $code => $said) {
            $offered[] = ['code' => $code, 'en' => $said['en'], 'ar' => $said['ar']];
        }

        return $offered;
    }
}
