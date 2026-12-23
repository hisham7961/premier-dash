<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Derived\FigureName;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Worded;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;

/**
 * A rule in words, in both languages: what it asks, what it answers, and why it came out as it did.
 *
 * One place for all of it, so that the same rule reads the same on a page, in a comparison of two
 * versions and in the account of one entity's duty, on the website and on the phone.
 *
 * A trace carries evidence only where the evaluator let it: what a protected record holds never
 * reaches a trace, so there is nothing here to leave out.
 */
final class RuleWords
{
    private const FILE = 'legal_rules.';

    /** How many values of a list are written out before the rest are counted. */
    private const VALUES_SHOWN = 12;

    /** Fields that are the other half of the one before them, and are shown with it. */
    private const SHOWN_WITH_ANOTHER = ['unit', 'evidence_ar', 'restriction_ar', 'called_ar', 'licence_first_ar', 'authority_ar', 'what_counts_ar'];

    /** The figures a rule's `unit` belongs to. */
    private const COUNTED_IN_THE_UNIT = ['amount', 'rate', 'cap', 'limit', 'share', 'least_capital'];

    /**
     * @param  array<string, scalar>  $with
     * @return array{en: string, ar: string}
     */
    public static function say(string $key, array $with = []): array
    {
        return [
            'en' => (string) __(self::FILE.$key, $with, 'en'),
            'ar' => (string) __(self::FILE.$key, $with, 'ar'),
        ];
    }

    /**
     * The same, where what goes into the sentence is itself in two languages.
     *
     * @param  array<string, array{en: string, ar: string}>  $with
     * @return array{en: string, ar: string}
     */
    public static function saying(string $key, array $with): array
    {
        return [
            'en' => (string) __(self::FILE.$key, array_map(static fn (array $said): string => $said['en'], $with), 'en'),
            'ar' => (string) __(self::FILE.$key, array_map(static fn (array $said): string => $said['ar'], $with), 'ar'),
        ];
    }

    /** @return array{en: string, ar: string} */
    public static function counted(string $key, int $count): array
    {
        return [
            'en' => trans_choice(self::FILE.$key, $count, ['count' => $count], 'en'),
            'ar' => trans_choice(self::FILE.$key, $count, ['count' => $count], 'ar'),
        ];
    }

    /**
     * Every word of one list, for a form that offers them.
     *
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function offered(string $group, array $codes): array
    {
        return array_map(static fn (string $code): array => ['code' => $code, ...self::say($group.'.'.$code)], $codes);
    }

    // ------------------------------------------------------------- the question

    /**
     * What a rule asks, as a tree a reader can follow.
     *
     * @param  array<string, array<string, mixed>>  $inputs
     * @return array{op: string, text: array{en: string, ar: string}, children: list<array<string, mixed>>}
     */
    public static function condition(mixed $expression, array $inputs): array
    {
        $operator = is_array($expression) ? (string) array_key_first($expression) : '';
        $about = $operator === '' ? null : $expression[$operator];

        if (in_array($operator, [RuleExpression::ALL, RuleExpression::ANY], true)) {
            $children = array_map(static fn (mixed $child): array => self::condition($child, $inputs), array_values((array) $about));

            return ['op' => $operator, 'text' => self::say('when.'.$operator), 'children' => $children];
        }

        if ($operator === RuleExpression::NOT) {
            return ['op' => $operator, 'text' => self::say('when.not'), 'children' => [self::condition($about, $inputs)]];
        }

        return [
            'op' => $operator,
            'text' => self::leaf($operator, is_array($about) ? $about : [], $inputs),
            'children' => [],
        ];
    }

    /**
     * Why a rule came out as it did: the same tree, with the answer and the reason beside each line.
     *
     * @param  array<string, mixed>|null  $trace  as {@see RuleEvaluator} wrote it
     * @param  array<string, array<string, mixed>>  $inputs
     * @return array<string, mixed>|null
     */
    public static function trace(?array $trace, array $inputs): ?array
    {
        if ($trace === null || ! is_string($trace['op'] ?? null)) {
            return null;
        }

        $answer = in_array($trace['answer'] ?? null, RuleEvaluator::ANSWERS, true) ? $trace['answer'] : RuleEvaluator::UNKNOWN;
        // A comparison is written down under its own sign, `>=`, and not under `compare`.
        $operator = in_array($trace['op'], RuleExpression::COMPARISONS, true) ? RuleExpression::COMPARE : $trace['op'];
        $children = array_values(array_filter(array_map(
            static fn (mixed $child): ?array => is_array($child) ? self::trace($child, $inputs) : null,
            (array) ($trace['children'] ?? []),
        )));

        return [
            'op' => $operator,
            'text' => in_array($operator, [RuleExpression::ALL, RuleExpression::ANY, RuleExpression::NOT], true)
                ? self::say('when.'.$operator)
                : self::leaf($operator, self::asked($trace), $inputs),
            'answer' => $answer,
            'said' => self::say('condition_answer.'.$answer),
            // A group says nothing of its own: what settled it is the lines under it.
            'because' => $children === [] ? self::because($trace, $inputs) : null,
            'children' => $children,
        ];
    }

    /**
     * The same way to the answer without its groups: each thing the rule asked, and what was on
     * record about it. A rule that names everybody asked nothing.
     *
     * @param  array<string, mixed>|null  $trace
     * @param  array<string, array<string, mixed>>  $inputs
     * @return list<array{text: array{en: string, ar: string}, answer: string, said: array{en: string, ar: string}, because: array{en: string, ar: string}|null}>
     */
    public static function facts(?array $trace, array $inputs): array
    {
        $line = self::trace($trace, $inputs);

        return $line === null || $line['op'] === RuleExpression::ALWAYS ? [] : self::leaves($line);
    }

    /**
     * What each thing a rule reads is, and where it comes from.
     *
     * @param  array<string, array<string, mixed>>  $inputs
     * @return list<array<string, mixed>>
     */
    public static function inputs(array $inputs): array
    {
        $said = [];

        foreach ($inputs as $name => $spec) {
            if (! is_array($spec)) {
                continue;
            }

            $said[] = [
                'name' => (string) $name,
                'label' => self::input((string) $name, $spec),
                'type' => ['code' => (string) ($spec['type'] ?? ''), ...self::say('type.'.($spec['type'] ?? ''))],
                'source' => ['code' => (string) ($spec['source'] ?? ''), ...self::say('source.'.($spec['source'] ?? ''))],
                'reads' => ['code' => (string) ($spec['reads'] ?? RuleInputs::READS_ONE), ...self::say('reads.'.($spec['reads'] ?? RuleInputs::READS_ONE))],
                'unit' => $spec['unit'] ?? null,
                'unit_name' => is_string($spec['unit'] ?? null) ? self::unit($spec['unit']) : null,
                'order_unit' => $spec['order_unit'] ?? null,
                'order_unit_name' => is_string($spec['order_unit'] ?? null) ? self::unit($spec['order_unit']) : null,
                // What it can say, where the rule closes the list.
                'values' => array_map(static fn (string $value): array => ['code' => $value, ...self::value($value, $spec)], array_values((array) ($spec['values'] ?? []))),
                // Whether somebody trying the rule may say that a list they give is the whole of it.
                'may_be_whole' => SetCompleteness::claimable((string) ($spec['source'] ?? ''), SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST),
                'is_protected' => ProtectedEvidence::isProtected($spec),
            ];
        }

        return $said;
    }

    /**
     * What a rule calls one thing it reads: the author's own words, or what the platform calls it.
     *
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}
     */
    public static function input(string $name, array $spec): array
    {
        // What a return asks beside its conditions stands in no list of inputs.
        $spec = FirstPeriod::declared($name) ?? $spec;
        $written = trim((string) ($spec['label'] ?? ''));

        if ($written !== '') {
            return ['en' => $written, 'ar' => trim((string) ($spec['label_ar'] ?? '')) ?: $written];
        }

        $type = (string) ($spec['type'] ?? '');

        if (is_string($key = $spec['fact_key'] ?? null) && LegalFactKey::exists($key)) {
            return self::fact($key, $type);
        }

        if (is_string($key = $spec['sale_key'] ?? null) && SaleAttribute::exists($key)) {
            return ['en' => ucfirst(SaleAttribute::nameOf($key, false)), 'ar' => SaleAttribute::nameOf($key, true)];
        }

        if (is_string($key = $spec['record_key'] ?? null) && RecordAttribute::exists($key)) {
            return self::say('record.'.$key);
        }

        $asked = EntityAttribute::called($spec);

        if ($asked !== null) {
            return $asked;
        }

        $called = FigureName::read($spec);

        if ($called !== null) {
            return is_string($spec['period'] ?? null) ? self::over($called, $spec['period']) : $called;
        }

        // A question put to a person, under one of the names this platform asks it by.
        $supposed = SuppositionName::labels()[$name] ?? null;

        if ($supposed !== null) {
            return $supposed;
        }

        $plain = ucfirst(str_replace('_', ' ', $name));

        return ['en' => $plain, 'ar' => $plain];
    }

    /** @return array{en: string, ar: string} */
    public static function fact(string $key, string $type): array
    {
        $what = ['en' => (string) __('legal_entities.asked.'.$key, [], 'en'), 'ar' => (string) __('legal_entities.asked.'.$key, [], 'ar')];
        $field = FactEvidence::fieldRead($key, $type)
            ?? ($type === RuleInputs::INTEGER && ! LegalFactKey::recordsOneStateOverTime($key) ? 'how_many' : null);

        // Named only where the record holds more than the one part, or the count of it is what is asked.
        return $field !== null && trans()->has(self::FILE.'fact.'.$field, 'en') && (count(FactEvidence::typesOf($key)) > 2 || $field === 'how_many')
            ? self::saying('fact.'.$field, ['what' => $what])
            : $what;
    }

    /**
     * @param  array{en: string, ar: string}  $what
     * @return array{en: string, ar: string}
     */
    private static function over(array $what, string $period): array
    {
        $months = RuleOutcome::rollingMonths($period);

        return $months === null
            ? self::saying('over.'.$period, ['what' => $what])
            : [
                'en' => trans_choice(self::FILE.'over.rolling', $months, ['what' => $what['en'], 'count' => $months], 'en'),
                'ar' => trans_choice(self::FILE.'over.rolling', $months, ['what' => $what['ar'], 'count' => $months], 'ar'),
            ];
    }

    /**
     * One condition in words.
     *
     * @param  array<string, mixed>  $about
     * @param  array<string, array<string, mixed>>  $inputs
     * @return array{en: string, ar: string}
     */
    private static function leaf(string $operator, array $about, array $inputs): array
    {
        $name = (string) ($about['input'] ?? '');
        $spec = (array) ($inputs[$name] ?? []);
        $input = self::input($name, $spec);

        if ($operator === RuleExpression::COMPARE) {
            return self::saying('when.'.self::comparison((string) ($about['op'] ?? ''), (string) ($spec['type'] ?? '')), [
                'input' => $input,
                'value' => self::value($about['value'] ?? null, $spec),
            ]);
        }

        if ($operator === RuleExpression::KNOWN) {
            return self::saying('when.known', ['input' => $input]);
        }

        if ($operator === RuleExpression::IN) {
            return self::saying('when.one_of', ['input' => $input, 'values' => self::values($about['values'] ?? [], $spec)]);
        }

        if (in_array($operator, RuleExpression::SET_OPERATORS, true)) {
            return self::saying('when.'.$operator, ['input' => $input, 'values' => self::values($about['values'] ?? [], $spec)]);
        }

        if (array_key_exists($operator, RuleExpression::ORDERED_OPERATORS)) {
            $take = (string) ($about['take'] ?? '');

            return self::saying('when.'.$operator, [
                'input' => $input,
                'take' => ['en' => $take, 'ar' => $take],
                'end' => self::say('order_end.'.($about['from'] ?? Ordering::FROM_HIGHEST)),
                'values' => self::values($about['values'] ?? [], $spec),
            ]);
        }

        return self::say('when.always');
    }

    private static function comparison(string $operator, string $type): string
    {
        $aDay = $type === RuleInputs::DATE;

        return match ($operator) {
            '!=' => 'is_not',
            '<' => $aDay ? 'before' : 'less',
            '<=' => $aDay ? 'by' : 'at_most',
            '>' => $aDay ? 'after' : 'more',
            '>=' => $aDay ? 'from' : 'at_least',
            default => 'is',
        };
    }

    /**
     * @param  array<string, mixed>  $line  as {@see self::trace()} gives it
     * @return list<array<string, mixed>>
     */
    private static function leaves(array $line): array
    {
        return $line['children'] === []
            ? [array_diff_key($line, ['op' => true, 'children' => true])]
            : array_merge(...array_map(self::leaves(...), $line['children']));
    }

    /**
     * What a trace line asked, put back into the shape the expression has it in.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function asked(array $line): array
    {
        return [
            'input' => $line['input'] ?? '',
            'op' => $line['op'] ?? '',
            'value' => $line['value'] ?? null,
            'values' => $line['values'] ?? [],
            'from' => $line['from'] ?? null,
            'take' => $line['places_asked_for'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, array<string, mixed>>  $inputs
     * @return array{en: string, ar: string}
     */
    private static function because(array $line, array $inputs): array
    {
        $reason = (string) ($line['reason'] ?? '');

        if (in_array($reason, ['compared', 'membership'], true)) {
            return ($line['evidence_is_protected'] ?? false)
                ? self::say('because.held_is_protected')
                : self::saying('because.held', ['held' => self::value($line['evidence'] ?? null, (array) ($inputs[$line['input'] ?? ''] ?? []))]);
        }

        if ($reason === 'knowledge') {
            return self::say('because.'.(($line['answer'] ?? '') === RuleEvaluator::YES ? 'on_record' : 'not_on_record'));
        }

        if ($reason === 'a_member_is_in_the_list') {
            return self::counted('because.'.$reason, (int) ($line['members_in_the_list'] ?? 1));
        }

        if ($reason === 'a_member_is_outside_the_list') {
            return self::counted('because.'.$reason, (int) ($line['members_outside_the_list'] ?? 1));
        }

        return self::say('because.'.(trans()->has(self::FILE.'because.'.$reason, 'en') ? $reason : 'other'));
    }

    // --------------------------------------------------------------- its answer

    /**
     * What a rule gives, part by part.
     *
     * @param  array<string, mixed>  $outcome
     * @param  string|null  $key  the rule's own key, where the reader is to be told what of it cannot be read
     * @return list<array{field: string, label: array{en: string, ar: string}, value: array{en: string, ar: string}, rule_key?: string, note?: array{en: string, ar: string}}>
     */
    public static function outcome(string $kind, array $outcome, ?string $key = null): array
    {
        $fields = RuleOutcome::fieldsFor($kind);
        $unread = ShareOf::unread($kind, $outcome) !== null;
        $followsNone = $key !== null && ($outcome['first_period_after_registration'] ?? null) === true && TaxType::of($outcome, $key) === TaxType::UNKNOWN;
        $figures = array_intersect(self::COUNTED_IN_THE_UNIT, array_keys(array_filter($outcome, static fn (mixed $value): bool => $value !== null)));
        $said = [];

        foreach ($fields as $field => $declared) {
            $value = $outcome[$field] ?? null;

            if ($value === null || (in_array($field, self::SHOWN_WITH_ANOTHER, true) && ($field !== 'unit' || $figures !== []))) {
                continue;
            }

            $said[] = [
                'field' => $field,
                'label' => self::field($field, (string) $declared['type']),
                'value' => self::part($field, (string) $declared['type'], $value, $outcome),
                ...($declared['type'] === 'rule_key' ? ['rule_key' => (string) $value] : []),
                ...($declared['type'] === 'rate_share' && $unread ? ['note' => self::say('share.unread')] : []),
                ...($field === 'first_period_after_registration' && $followsNone ? ['note' => self::say('first_period_follows_none')] : []),
            ];
        }

        return $said;
    }

    /**
     * What a product must have, by the word its file knows it under. Anything else is said as it was written.
     *
     * @return array{en: string, ar: string}
     */
    public static function namedNeed(string $what): array
    {
        foreach (preg_match('/^(?!other$)[a-z_]+$/', $what) === 1 ? ['element', 'paper'] : [] as $group) {
            if (trans()->has("legal_products.{$group}.{$what}", 'en')) {
                return ['en' => (string) __("legal_products.{$group}.{$what}", [], 'en'), 'ar' => (string) __("legal_products.{$group}.{$what}", [], 'ar')];
            }
        }

        return self::same($what);
    }

    /** @return array{en: string, ar: string} */
    public static function field(string $field, string $type): array
    {
        return self::say('field.'.($type === 'form_code' ? 'form_code' : $field));
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}
     */
    private static function part(string $field, string $type, mixed $value, array $outcome): array
    {
        if (in_array($field, self::COUNTED_IN_THE_UNIT, true) && is_string($outcome['unit'] ?? null)) {
            return self::figure($value, $outcome['unit']);
        }

        if ($field === 'answer' && is_string($value) && in_array($value, array_merge(...array_values(CrossBorderVocabulary::ANSWERS)), true)) {
            return self::say('cross_border_answer.'.$value);
        }

        if (in_array($field, ['most_held_from_abroad', 'left_out_percent'], true)) {
            return self::figure($value, 'percent');
        }

        if ($field === 'names' && is_string($value)) {
            return self::namedNeed($value);
        }

        // The same words in the other language, where the rule carries both.
        if (is_string($outcome[$field.'_ar'] ?? null)) {
            return ['en' => (string) $value, 'ar' => $outcome[$field.'_ar']];
        }

        return match ($type) {
            'boolean' => self::say($value ? 'yes' : 'no'),
            'period' => self::period((string) $value, in_array($field, ['frequency', 'recurs'], true) ? 'every' : 'period'),
            'anchor' => self::monitored('anchor', (string) $value),
            'day_off' => self::say('day_off.'.$value),
            'cost_kind' => self::say('cost_kind.'.$value),
            'carry_term' => self::say('carry_term.'.$value),
            'part_period' => self::say('part_of_a_period.'.$value),
            'breach' => self::say('breach.'.$value),
            'body' => self::say('body.'.$value),
            'product_subject' => self::say('product_subject.'.$value),
            'product_requirement' => self::say('product_requirement.'.$value),
            'cross_border_question' => self::say('cross_border_question.'.$value),
            'price_treatment' => self::say('price_treatment.'.$value),
            'conversion_basis', 'limit_conversion' => self::say('conversion.'.$value),
            'date' => self::day((string) $value),
            'relief_treatment' => self::say('relief.'.$value),
            'duty_event' => self::say('event.'.$value),
            'renewable' => self::say('renewable.'.$value),
            'division' => self::say('division.'.$value),
            'division_moment' => self::say('division_moment.'.$value),
            'relief_method', 'credit_limit', 'income_counted', 'limited_for' => self::say($type.'.'.$value),
            'taxable_base' => ['en' => ucfirst(RateTerms::nameOf((string) $value)[0]), 'ar' => RateTerms::nameOf((string) $value)[1]],
            'rate_share', 'penalty_share' => ($name = ShareOf::nameOf($value, $type === 'rate_share' ? RuleOutcome::RATE : RuleOutcome::PENALTY)) === null
                ? self::same($value)
                : ['en' => ucfirst($name[0]), 'ar' => $name[1]],
            'tax_type' => RuleCitation::taxes()[$value] ?? self::same($value),
            'derived_key' => FigureName::ofTheLaw((string) $value) ?? self::same($value),
            'month' => self::month((int) $value),
            'years' => self::counted('years', (int) $value),
            'integer' => match (true) {
                str_contains($field, 'days') => self::counted('days', (int) $value),
                str_contains($field, 'months') => self::counted('months', (int) $value),
                $field === 'years' => self::counted('years', (int) $value),
                default => self::same($value),
            },
            'period_days' => self::counted('days', (int) $value),
            'unit' => self::unit((string) $value),
            default => self::same($value),
        };
    }

    /** @return array{en: string, ar: string} */
    public static function period(string $period, string $as = 'period'): array
    {
        $months = RuleOutcome::rollingMonths($period);

        return $months === null ? self::say($as.'.'.$period) : self::counted($as.'.rolling', $months);
    }

    // ------------------------------------------------------------------ values

    /**
     * One value a rule compares with, or one that was held, as a reader would write it.
     *
     * @param  array<string, mixed>  $spec  the declaration of what is read
     * @return array{en: string, ar: string}
     */
    public static function value(mixed $value, array $spec): array
    {
        $type = (string) ($spec['type'] ?? '');

        if ($type === RuleInputs::BOOLEAN) {
            return self::say(in_array($value, [true, 'true'], true) ? 'yes' : 'no');
        }

        if (! is_scalar($value) || $value === '') {
            return self::same('');
        }

        return match ($type) {
            RuleInputs::DECIMAL => self::figure($value, (string) ($spec['unit'] ?? '')),
            RuleInputs::INTEGER => self::same(self::grouped((string) $value)),
            RuleInputs::DATE => self::day((string) $value),
            RuleInputs::COUNTRY_CODE => self::country((string) $value),
            default => CodedValue::named((string) $value, $spec) ?? self::same($value),
        };
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}
     */
    private static function values(mixed $values, array $spec): array
    {
        $values = array_values((array) $values);
        $shown = array_map(static fn (mixed $value): array => self::value($value, $spec), array_slice($values, 0, self::VALUES_SHOWN));
        $more = count($values) - count($shown);
        $said = [];

        foreach (['en', 'ar'] as $language) {
            $said[$language] = implode((string) __(self::FILE.'when.or', [], $language), array_column($shown, $language))
                .($more > 0 ? trans_choice(self::FILE.'when.and_more', $more, ['count' => $more], $language) : '');
        }

        return $said;
    }

    /** @return array{en: string, ar: string} */
    public static function figure(mixed $value, string $unit): array
    {
        $figure = self::grouped((string) (is_scalar($value) ? $value : ''));

        if (str_starts_with($unit, 'currency:')) {
            return self::same($figure.' '.substr($unit, 9));
        }

        if ($unit === 'percent') {
            return self::say('percent', ['figure' => $figure]);
        }

        if (in_array($unit, ['days', 'months', 'years'], true) && ctype_digit($figure)) {
            return self::counted($unit, (int) $figure);
        }

        return self::same($figure);
    }

    /** @return array{en: string, ar: string} */
    public static function day(string $day): array
    {
        try {
            $on = CarbonImmutable::parse($day);
        } catch (\Throwable) {
            return self::same($day);
        }

        return ['en' => $on->locale('en')->isoFormat('D MMMM YYYY'), 'ar' => $on->locale('ar')->isoFormat('D MMMM YYYY')];
    }

    /** @return array{en: string, ar: string} */
    public static function country(string $code): array
    {
        $code = strtoupper($code);

        return [
            'en' => (string) (\Locale::getDisplayRegion('-'.$code, 'en') ?: $code),
            'ar' => (string) (\Locale::getDisplayRegion('-'.$code, 'ar') ?: $code),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function month(int $month): array
    {
        $on = CarbonImmutable::create(2000, max(1, min(12, $month)), 1);

        return ['en' => $on->locale('en')->isoFormat('MMMM'), 'ar' => $on->locale('ar')->isoFormat('MMMM')];
    }

    /**
     * What a figure is counted in: a currency by its own code, and anything else by its name.
     *
     * @return array{en: string, ar: string}
     */
    public static function unit(string $unit): array
    {
        return str_starts_with($unit, 'currency:') ? self::same(substr($unit, 9)) : self::say('unit.'.$unit);
    }

    /** @return array{en: string, ar: string} */
    private static function monitored(string $group, string $code): array
    {
        $said = Worded::of($group, $code);

        return ['en' => $said['en'], 'ar' => $said['ar']];
    }

    /** @return array{en: string, ar: string} */
    private static function same(mixed $value): array
    {
        $written = is_scalar($value) ? (string) $value : '';

        return ['en' => $written, 'ar' => $written];
    }

    /** `375000.00` as `375,000`: a comma between thousands, and no nought that says nothing. */
    private static function grouped(string $figure): string
    {
        try {
            $plain = (string) BigDecimal::of($figure)->strippedOfTrailingZeros();
        } catch (MathException) {
            return $figure;
        }

        [$whole, $part] = array_pad(explode('.', ltrim($plain, '-'), 2), 2, null);

        return (str_starts_with($plain, '-') ? '-' : '')
            .preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $whole)
            .($part === null ? '' : '.'.$part);
    }
}
