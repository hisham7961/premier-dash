<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The one thing an answer says first.
 *
 * The kinds of scenario ask different questions, and a page that opened each of them with its tax
 * would open most of them with "not available". This picks, for each kind, the figure or the
 * sentence its author was after, so that the web page and the phone lead with the same one.
 *
 * It says nothing that is not in the answer below it, so it is worked out beside an answer and never
 * kept with a run.
 */
final class ScenarioHeadline
{
    /**
     * @param  array<string, mixed>  $answer  as `LegalSimulation` gives it
     * @return array{label: string, label_ar: string, figure: Metric|null, statement: string|null, statement_ar: string|null, also: list<array{en: string, ar: string}>, beside: list<array{label: string, label_ar: string, figure: Metric}>}
     */
    public static function of(array $answer): array
    {
        $says = self::asked($answer);

        return $says['beside'] !== [] ? $says : [...$says, 'beside' => self::whatItDoes($answer)];
    }

    /** @param  array<string, mixed>  $answer */
    private static function asked(array $answer): array
    {
        return match ($answer['scenario_type']) {
            LegalScenarioType::SALES_GROWTH => self::sales($answer),
            LegalScenarioType::HIRING => self::hiring($answer),
            LegalScenarioType::IMPORT => self::import($answer),
            LegalScenarioType::DIVIDENDS => self::distribution($answer),
            LegalScenarioType::THRESHOLD_CROSSING => self::limit($answer),
            LegalScenarioType::NEW_MARKET, LegalScenarioType::CROSS_BORDER_SAAS => self::destinations($answer),
            LegalScenarioType::NEW_BRANCH => self::choice($answer),
            LegalScenarioType::STRUCTURE_CHANGE, LegalScenarioType::RELOCATION => self::change($answer),
            LegalScenarioType::NEW_ACTIVITY => self::activity($answer),
            default => self::duties($answer),
        };
    }

    /**
     * What it does to the profit and to what is left of it, beside a sentence about duties. Only what
     * is known: a reason not to know it is said once, where it is worked out.
     *
     * @param  array<string, mixed>  $answer
     * @return list<array{label: string, label_ar: string, figure: Metric}>
     */
    private static function whatItDoes(array $answer): array
    {
        $effect = $answer['effect'] ?? [];
        $changes = ScenarioEffect::onTheCompany($effect);
        $isNew = ($effect['parts'][0]['whose'] ?? null) === SupposedChange::PLANNED;
        $lines = $isNew ? ['profit' => 'profit_in_a_year', 'left' => 'left_in_a_year'] : ['profit' => 'profit_before_tax', 'left' => 'left_after_tax'];

        // A move leaves the profit of the two where it was. What it changes is what is charged on it.
        if ($answer['scenario_type'] === LegalScenarioType::RELOCATION) {
            $changes = ScenarioEffect::onTheGroup($effect);
            $lines = ['tax' => 'tax_together', 'left' => 'left_together'];
        }

        $known = array_filter($lines, static fn (string $line): bool => ($changes[$line] ?? null)?->isAvailable() === true, ARRAY_FILTER_USE_KEY);

        return array_values(array_filter(array_map(static fn (string $label, string $line): ?array => self::beside($label, $changes[$line]), $known, array_keys($known))));
    }

    /** @param  array<string, mixed>  $answer */
    private static function sales(array $answer): array
    {
        $impact = $answer['financial']['impact'] ?? [];
        $kept = $answer['tax']['net_profit_after_tax']['change'] ?? null;
        $sold = [self::beside('change_in_sales', $impact['revenue']['change'] ?? null)];

        if ($kept instanceof Metric && $kept->isAvailable()) {
            return self::figure('left_after_tax', $kept, [
                ...$sold,
                self::beside('change_in_profit', $impact['net_profit']['change'] ?? null),
                self::beside('change_in_tax', $answer['tax']['change'] ?? null),
            ]);
        }

        // Without the tax the profit is still an answer, and is named as the one before tax.
        return self::figure('profit_before_tax', $impact['net_profit']['change'] ?? $answer['financial']['revenue'] ?? $answer['tax']['liability'], $sold);
    }

    /** @param  array<string, mixed>  $answer */
    private static function hiring(array $answer): array
    {
        if (count($answer['employment']) !== 1) {
            return self::sentence('employing', self::words('each_place_costs'));
        }

        $here = $answer['employment'][0];

        return self::figure('employing', $here['employer_cost'], [
            self::beside('salaries', $here['salaries']),
            self::beside('employer_contributions', $here['employer_contributions']),
            self::beside('employee_deductions', $here['employee_deductions']),
        ]);
    }

    /** @param  array<string, mixed>  $answer */
    private static function import(array $answer): array
    {
        $components = $answer['tax']['components'] ?? [];

        if (count(array_unique(array_column($components, 'jurisdiction_id'))) > 1) {
            return self::sentence('at_the_border', self::words('each_place_charges'));
        }

        return self::figure('at_the_border', $answer['tax']['liability'], array_map(
            static fn (array $one): array => ['label' => $one['label'], 'label_ar' => $one['label_ar'], 'figure' => $one['amount']],
            $components,
        ));
    }

    /** @param  array<string, mixed>  $answer */
    private static function distribution(array $answer): array
    {
        $received = array_values(array_filter(array_column($answer['legal_impact'], 'net_to_shareholder')));

        return match (true) {
            count($received) > 1 => self::sentence('received', self::words('each_place_withholds')),
            $received === [] => self::figure('withheld', $answer['tax']['liability']),
            default => self::figure('received', $received[0], [self::beside('withheld', $answer['tax']['liability'])]),
        };
    }

    /** @param  array<string, mixed>  $answer */
    private static function limit(array $answer): array
    {
        $limits = array_values(array_filter(
            $answer['legal_impact'],
            static fn (array $entry): bool => $entry['kind'] === RuleOutcome::REGISTRATION_THRESHOLD && $entry['rule_version_id'] !== null,
        ));
        $binding = array_filter($limits, static fn (array $one): bool => $one['covers'] !== RuleEvaluator::NO);
        $passed = array_filter($binding, static fn (array $one): bool => $one['crossed'] === true);
        $open = array_filter($binding, static fn (array $one): bool => $one['crossed'] === null);
        $unsure = array_filter($passed, static fn (array $one): bool => $one['covers'] === RuleEvaluator::UNKNOWN);
        $only = count($limits) === 1 ? $limits[0] : null;
        $month = $only === null ? null : ($only['crossing']['month'] ?? null);

        $says = match (true) {
            $limits === [] => self::words('no_limit'),
            $passed !== [] && count($limits) > 1 => self::words('passes_some', ['yes' => count($passed), 'all' => count($limits)]),
            $passed !== [] && $month !== null => self::words('passes_in', inEach: self::month($month)),
            $passed !== [] => self::words('passes'),
            $binding === [] => self::words('limit_does_not_apply'),
            $open !== [] => self::words('limit_not_known'),
            count($limits) > 1 => self::words('below_every_limit'),
            default => self::words('below'),
        };

        return self::sentence(
            'against_the_limit',
            $says,
            $unsure === [] ? [] : [self::words('limit_may_not_apply')],
            $only === null ? [] : self::standing($only),
        );
    }

    /**
     * The limit, what was supposed, and the room between them.
     *
     * @param  array<string, mixed>  $entry
     * @return list<array{label: string, label_ar: string, figure: Metric}>
     */
    private static function standing(array $entry): array
    {
        if ($entry['limit'] === null || $entry['limit_currency'] === null) {
            return [];
        }

        $room = $entry['headroom'];
        $figures = [self::beside('limit', Metric::ok(Money::of(BigDecimal::of($entry['limit']), $entry['limit_currency'])))];

        if ($entry['supposed_figure'] === null || ! $room instanceof Metric || ! $room->isAvailable()) {
            return $figures;
        }

        $left = BigDecimal::of((string) $room->money()?->toDecimalString());

        return [
            ...$figures,
            self::beside('supposed', SimulatedBasis::estimated(Money::of(BigDecimal::of($entry['supposed_figure']), $entry['supposed_currency']))),
            self::beside($left->isNegative() ? 'above_it' : 'below_it', SimulatedBasis::estimated(Money::of($left->abs(), $entry['limit_currency']))),
        ];
    }

    /** @param  array<string, mixed>  $answer */
    private static function destinations(array $answer): array
    {
        $answers = array_count_values(array_column($answer['destinations'], 'registration'));
        [$yes, $no, $unknown] = [$answers['yes'] ?? 0, $answers['no'] ?? 0, $answers['unknown'] ?? 0];
        $all = $yes + $no + $unknown;

        if ($all === 1) {
            return self::sentence('registering', self::words(match (true) {
                $yes === 1 => 'register_there',
                $no === 1 => 'no_registration_there',
                default => 'registration_not_known_there',
            }));
        }

        return self::sentence(
            'registering',
            match (true) {
                $yes > 0 => self::counted('register_in', $all, ['yes' => $yes]),
                $unknown === $all => self::words('registration_not_settled'),
                $unknown > 0 => self::counted('no_registration_in', $all, ['no' => $no]),
                default => self::words('register_nowhere'),
            },
            $unknown > 0 && $unknown < $all ? [self::counted('places_not_known', $unknown)] : [],
        );
    }

    /** @param  array<string, mixed>  $answer */
    private static function choice(array $answer): array
    {
        [$branch, $company, $open] = self::effects($answer);
        $differ = $branch + $company;

        return self::sentence(
            'branch_or_company',
            match (true) {
                $differ > 0 => self::counted('duties_differ', $differ),
                $open > 0 => self::words('no_difference_settled'),
                default => self::words('same_either_way'),
            },
            [
                ...($branch > 0 ? [self::words('only_a_branch', ['n' => $branch])] : []),
                ...($company > 0 ? [self::words('only_a_company', ['n' => $company])] : []),
                ...self::open($open),
            ],
        );
    }

    /** @param  array<string, mixed>  $answer */
    private static function change(array $answer): array
    {
        [$ends, $begins, $open] = self::effects($answer);
        $beyond = array_values(array_filter($answer['legs'] ?? [], static fn (array $leg): bool => ! $leg['reachable']));

        return self::sentence(
            'what_would_change',
            match (true) {
                $begins > 0 => self::counted('duties_begin', $begins),
                $ends > 0 => self::counted('duties_end', $ends),
                $open > 0 || $beyond !== [] => self::words('no_change_settled'),
                default => self::words('nothing_changes'),
            },
            [
                ...($begins > 0 && $ends > 0 ? [self::counted('duties_end', $ends)] : []),
                ...self::open($open),
                ...array_map(static fn (array $leg): array => ['en' => $leg['note'], 'ar' => $leg['note_ar']], $beyond),
            ],
        );
    }

    /**
     * What the activity itself brings. A duty owed whatever the business does is said apart, or an
     * owner reads a yearly licence renewal as the price of selling one more thing.
     *
     * @param  array<string, mixed>  $answer
     */
    private static function activity(array $answer): array
    {
        $applying = array_filter($answer['legal_impact'], static fn (array $entry): bool => $entry['applies'] === RuleEvaluator::YES);
        $brought = count(array_filter($applying, static fn (array $entry): bool => ($entry['because_of'] ?? null) !== null));
        $either = count($applying) - $brought;
        $open = array_sum(array_column($answer['counts'], 'not_settled'));
        $unnamed = array_column($answer['legal_impact'], 'activity_ar', 'activity');
        $listed = ActivityNames::listed(array_map(static fn (string|int $en, string $ar): array => ['en' => (string) $en, 'ar' => $ar], array_keys($unnamed), $unnamed));

        return self::sentence(
            'asked_for',
            match (true) {
                $brought > 0 => self::counted('activity_brings', $brought),
                $unnamed !== [] => self::words('licence_not_known'),
                $open > 0 => self::words('nothing_settled'),
                $either > 0 => self::words('activity_brings_nothing'),
                default => self::words('no_rule_speaks'),
            },
            [
                ...($unnamed === [] ? [] : [self::counted('activity_not_named', count($unnamed), [], [
                    'en' => ['activities' => $listed['en']],
                    'ar' => ['activities' => $listed['ar']],
                ])]),
                ...($either === 0 ? [] : [self::counted('owed_whatever_the_activity', $either)]),
                ...self::open($open),
            ],
        );
    }

    /** @param  array<string, mixed>  $answer */
    private static function duties(array $answer): array
    {
        $apply = array_sum(array_column($answer['counts'], 'would_apply'));
        $open = array_sum(array_column($answer['counts'], 'not_settled'));

        return self::sentence(
            'asked_for',
            match (true) {
                $apply > 0 => self::counted('duties_apply', $apply),
                $open > 0 => self::words('nothing_settled'),
                default => self::words('no_rule_speaks'),
            },
            self::open($open),
        );
    }

    /**
     * What applies to the first side only, to the second only, and what nobody has settled.
     *
     * @param  array<string, mixed>  $answer
     * @return array{0: int, 1: int, 2: int}
     */
    private static function effects(array $answer): array
    {
        $counts = [ScenarioComparison::ONLY_FIRST => 0, ScenarioComparison::ONLY_SECOND => 0, ScenarioComparison::NOT_SETTLED => 0];

        foreach ($answer['comparisons'] as $comparison) {
            foreach ($comparison['effects'] as ['effect' => $effect, 'count' => $count]) {
                if (isset($counts[$effect])) {
                    $counts[$effect] += $count;
                }
            }
        }

        return array_values($counts);
    }

    /** @return list<array{en: string, ar: string}> */
    private static function open(int $count): array
    {
        return $count === 0 ? [] : [self::counted('duties_not_settled', $count)];
    }

    /** @param  list<array{label: string, label_ar: string, figure: Metric}|null>  $beside */
    private static function figure(string $label, Metric $figure, array $beside = []): array
    {
        return self::headline($label, $figure, null, [], $beside);
    }

    /**
     * @param  array{en: string, ar: string}  $says
     * @param  list<array{en: string, ar: string}>  $also
     * @param  list<array{label: string, label_ar: string, figure: Metric}|null>  $beside
     */
    private static function sentence(string $label, array $says, array $also = [], array $beside = []): array
    {
        return self::headline($label, null, $says, $also, $beside);
    }

    private static function headline(string $label, ?Metric $figure, ?array $says, array $also, array $beside): array
    {
        $asks = self::words('label.'.$label);

        return [
            'label' => $asks['en'],
            'label_ar' => $asks['ar'],
            'figure' => $figure,
            'statement' => $says['en'] ?? null,
            'statement_ar' => $says['ar'] ?? null,
            'also' => array_map(static fn (array $line): array => [
                'en' => rtrim($line['en'], '.').'.',
                'ar' => rtrim($line['ar'], '.').'.',
            ], $also),
            'beside' => array_values(array_filter($beside)),
        ];
    }

    /** @return array{label: string, label_ar: string, figure: Metric}|null */
    private static function beside(string $label, ?Metric $figure): ?array
    {
        $words = self::words('label.'.$label);

        return $figure === null ? null : ['label' => $words['en'], 'label_ar' => $words['ar'], 'figure' => $figure];
    }

    /**
     * @param  array<string, int|string>  $with
     * @param  array{en: array<string, string>, ar: array<string, string>}  $inEach  what differs by language
     * @return array{en: string, ar: string}
     */
    private static function words(string $key, array $with = [], array $inEach = ['en' => [], 'ar' => []]): array
    {
        return [
            'en' => (string) __('legal.scenario_says.'.$key, [...$with, ...$inEach['en']], 'en'),
            'ar' => (string) __('legal.scenario_says.'.$key, [...$with, ...$inEach['ar']], 'ar'),
        ];
    }

    /**
     * @param  array<string, int|string>  $with
     * @param  array{en: array<string, string>, ar: array<string, string>}  $inEach  what differs by language
     * @return array{en: string, ar: string}
     */
    private static function counted(string $key, int $count, array $with = [], array $inEach = ['en' => [], 'ar' => []]): array
    {
        return [
            'en' => trans_choice('legal.scenario_says.'.$key, $count, [...$with, ...$inEach['en']], 'en'),
            'ar' => trans_choice('legal.scenario_says.'.$key, $count, [...$with, ...$inEach['ar']], 'ar'),
        ];
    }

    /** @return array{en: array{month: string}, ar: array{month: string}} */
    private static function month(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return [
            'en' => ['month' => $first->locale('en')->isoFormat('MMMM YYYY')],
            'ar' => ['month' => $first->locale('ar')->isoFormat('MMMM YYYY')],
        ];
    }
}
