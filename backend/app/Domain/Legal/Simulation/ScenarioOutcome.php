<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * What a planning scenario implies: the law, the tax, the risks and the cost of it.
 *
 * Four blocks and one discipline in each. Every figure comes from an approved rule version or a
 * researched schedule, or does not come at all; every line cites what it came from; and a thing
 * nobody has written a rule for is published as an explicit unknown rather than left out. An answer
 * with no duties in it because nobody has curated the jurisdiction looks, on a screen, exactly like
 * one with no duties because there are none, and the second is the reading an owner will take.
 *
 * Which situations a type of scenario puts to the rules is decided by its {@see ScenarioBlocks}. This
 * class chooses one, and adds what every answer carries whatever its type.
 *
 * ## Where a figure from the books comes from
 *
 * A supposed turnover is typed by the author, or is the simulated revenue the what-if engine
 * produced. This module may not import that engine, so the caller hands the figure in as an exact
 * decimal and a currency code, and never learns the difference.
 */
final class ScenarioOutcome
{
    /** Windows a limit may be measured over, in months. One that is not here may reach back further. */
    private const MONTHS_IN = [
        'month' => 1, 'quarter' => 3, 'half_year' => 6, 'year' => 12, 'calendar_year' => 12, 'fiscal_year' => 12,
        'fiscal_quarter' => 3, 'fiscal_half_year' => 6,
    ];

    /**
     * Kinds that are not charged for themselves: what they come to in tax is what they change in the
     * tax on profit. The others come to a duty, a contribution or a tax on what is sold or paid out.
     */
    private const TAXED_BY_WHAT_THEY_EARN = [
        LegalScenarioType::NEW_ENTITY, LegalScenarioType::NEW_BRANCH, LegalScenarioType::NEW_ACTIVITY,
        LegalScenarioType::STRUCTURE_CHANGE, LegalScenarioType::RELOCATION,
    ];

    public function __construct(
        private readonly LawOfAPlace $rules = new LawOfAPlace,
        private readonly ScenarioThresholds $thresholds = new ScenarioThresholds,
        private readonly ScenarioPenalties $penalties = new ScenarioPenalties,
        private readonly ScenarioCosts $costs = new ScenarioCosts,
    ) {}

    /**
     * The scenario's answer for one reader, and the rule versions it rested on.
     *
     * `rule_versions` is not for display. It is what the caller pins, so that the next reader gets a
     * refusal rather than a quietly different answer when one of them is withdrawn. Nor is `reliefs`,
     * which {@see LawfulPlanning} offers beside the ones a rule grants.
     *
     * @param  string|null  $supposedTurnover  exact decimal, from the author or the what-if engine
     * @param  ScenarioRun|null  $run  who is asking, about which entity, under which rules; null only for code that answers no reader
     * @param  array{from: string, to: string}|null  $turnoverPeriod  what the supposed turnover covers, where it came from the books rather than from the author
     * @param  array<string, mixed>|null  $statutoryTax  the tax the what-if engine carried through a profit, where the scenario starts from one
     * @return array<string, mixed>
     */
    public function for(
        LegalScenarioDefinition $definition,
        ?string $supposedTurnover = null,
        ?string $turnoverCurrency = null,
        ?ScenarioRun $run = null,
        ?array $turnoverPeriod = null,
        ?array $statutoryTax = null,
    ): array {
        $run ??= new ScenarioRun($definition, SimulationDisclosure::nothingWithheld(), new GoverningRules($this->rules));

        $blocks = match ($definition->type) {
            LegalScenarioType::THRESHOLD_CROSSING, LegalScenarioType::SALES_GROWTH => $this->limits(
                $run,
                $supposedTurnover ?? $definition->decimal('supposed_turnover'),
                $turnoverCurrency ?? $definition->currency(),
                $turnoverPeriod,
                $statutoryTax,
            ),
            LegalScenarioType::NEW_ENTITY, LegalScenarioType::NEW_BRANCH,
            LegalScenarioType::NEW_ACTIVITY, LegalScenarioType::STRUCTURE_CHANGE => (new EstablishmentScenario)->blocks($run),
            LegalScenarioType::NEW_MARKET, LegalScenarioType::CROSS_BORDER_SAAS,
            LegalScenarioType::IMPORT => (new TradeScenario)->blocks($run),
            LegalScenarioType::HIRING => (new HiringScenario)->blocks($run),
            LegalScenarioType::DIVIDENDS => (new DistributionScenario)->blocks($run),
            LegalScenarioType::RELOCATION => (new RelocationScenario)->blocks($run),

            // Unreachable through the library, which refuses an undeclared type by name.
            default => $this->refused($definition),
        };

        $form = $definition->text('entity_form') ?? $definition->text('to_form');

        return [
            'scenario_type' => $definition->type,
            'as_of' => $run->asOf(),
            'basis' => SimulatedBasis::legal(),
            'basis_ar' => SimulatedBasis::legalAr(),

            // Said on the payload every time, rather than once in a manual.
            'is_a_decided_outcome' => false,
            'is_a_filing' => false,
            'is_a_posted_liability' => false,

            'ruled_out' => [],
            'comparisons' => [],
            'reliefs' => [],
            ...$blocks,
            'penalties_naming_no_duty' => $this->penalties->namingNoDuty($run, array_values(array_filter(array_column($blocks['risks'], 'jurisdiction_id')))),
            'counts' => ScenarioEntries::counts($blocks['legal_impact']),
            'costs' => $this->costs->for($run, $form),
            'researched' => $this->costs->worthReading($run),
            'assumptions' => $run->stated(),
            ...$this->heard($run),
        ];
    }

    /**
     * What the rules asked, what was answered them, and which of them were asked at all.
     *
     * @return array<string, mixed>
     */
    private function heard(ScenarioRun $run): array
    {
        return [
            'answered' => $run->answered(),
            'taken_as' => $run->takenAs(),
            'assumed_answers' => $run->assumed(),
            'open_questions' => $run->questions(),
            'answers_nobody_asked_for' => $this->unread($run),
            'contested_rules' => $run->contested(),
            'rule_versions' => $run->versions(),
        ];
    }

    /**
     * The same answer with what the scenario does to sales, to profit and to what is left of it.
     *
     * Worked out by a caller that may open the books, and after everything else: it reads the costs
     * and the charges this answer already holds. What it asked the rules is heard with the rest, so a
     * question about a rate on profit is put to the author beside one about a licence.
     *
     * @param  array<string, mixed>  $outcome  as {@see self::for()} gave it
     * @param  array<string, mixed>  $effect  as {@see ScenarioEffect::of()} gives it
     * @return array<string, mixed>
     */
    public function withEffect(ScenarioRun $run, array $outcome, array $effect): array
    {
        return [
            ...$outcome,
            'tax' => $this->taxedOnProfit($run, $outcome['tax'], $effect),
            ...$this->heard($run),
            'effect' => $effect,
        ];
    }

    /**
     * What a kind of scenario that is not itself charged comes to in tax: what it changes in the tax
     * on profit, or what is missing before anybody can say.
     *
     * @param  array<string, mixed>  $tax
     * @param  array<string, mixed>  $effect
     * @return array<string, mixed>
     */
    private function taxedOnProfit(ScenarioRun $run, array $tax, array $effect): array
    {
        if (! in_array($run->definition->type, self::TAXED_BY_WHAT_THEY_EARN, true)) {
            return $tax;
        }

        $moves = $run->definition->type === LegalScenarioType::RELOCATION;
        $changes = $moves ? ScenarioEffect::onTheGroup($effect) : ScenarioEffect::onTheCompany($effect);
        $rules = array_merge(...array_column($effect['parts'], 'rules'));

        return [
            ...$tax,
            'liability' => match (true) {
                $changes !== null => $changes['tax'],
                $effect['why'] !== null => $effect['why'],
                $moves => SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'Each of the two companies is taxed in its own place, by its own rules. What the move does to the tax of each is listed.',
                    'تُفرض الضريبة على كل من الشركتين في مكانها وبقواعده. وأثر النقل على ضريبة كلٍّ منهما مذكور.',
                ),
                default => SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'Each place taxes what is earned there by its own rules. They are listed one by one and not added together.',
                    'يفرض كل مكان الضريبة على ما يُكسب فيه بقواعده. وهي مذكورة واحدةً واحدة ولا تُجمع.',
                ),
            },
            'trace' => $rules,
            ...(isset($tax['rates']) ? ['rates' => array_map(static fn (array $rate): array => [
                ...$rate, 'comes_to' => $rate['comes_to'] ?? self::cameTo($rate, $rules),
            ], $tax['rates'])] : []),
        ];
    }

    /**
     * What one of the rates listed came to on the profit, where one was worked out.
     *
     * @param  array<string, mixed>  $rate
     * @param  list<array<string, mixed>>  $rules
     */
    private static function cameTo(array $rate, array $rules): ?Metric
    {
        foreach ($rules as $line) {
            if ($line['rule_version_id'] === $rate['rule_version_id'] && $line['jurisdiction_id'] === $rate['jurisdiction_id'] && $line['amount'] !== null) {
                return SimulatedBasis::estimated(Money::of($line['amount'], $line['base_currency']), ['base' => $line['base'], 'rate_percent' => $line['rate_percent']]);
            }
        }

        return null;
    }

    /**
     * Where a supposed turnover would stand against each registration limit.
     *
     * @param  array{from: string, to: string}|null  $period
     * @param  array<string, mixed>|null  $statutoryTax
     * @return array<string, mixed>
     */
    private function limits(ScenarioRun $run, ?string $supposed, ?string $currency, ?array $period, ?array $statutoryTax): array
    {
        $monthly = $run->definition->decimal('supposed_monthly_turnover');

        // An entity's own figure is read over the window each limit is measured on. Any other figure
        // covers the period it came from, and says so.
        $books = $run->restates() ? $run->entity : null;
        $selling = $supposed === null || $currency === null
            ? new Supposition
            : EstablishmentScenario::selling($supposed, mb_strtoupper($currency));
        $supposition = $books === null
            ? $selling
            : new Supposition(named: $selling->named, figureOver: $run->soldAfter($books));

        $legal = [];
        $risks = [];

        foreach ($run->places() as $place) {
            $limits = $run->read($place, [RuleOutcome::REGISTRATION_THRESHOLD], $supposition, $run->entity);

            if ($limits === []) {
                // Not crossed is a finding about a limit. This is the absence of a limit to be found
                // against, and the two must not look alike.
                $legal[] = ScenarioEntries::unknown(
                    $place,
                    RuleOutcome::REGISTRATION_THRESHOLD,
                    'No approved rule here states a registration limit. Whether this turnover would pass '
                        .'one is unknown, which is not the same as not passing it.',
                    'لا توجد هنا قاعدة معتمدة تنصّ على حدّ تسجيل. وتجاوز هذا الإيراد لحدٍّ ما غير معروف، '
                        .'وهذا ليس كعدم التجاوز.',
                    ScenarioEntries::REGISTRATION,
                );

                continue;
            }

            foreach ($limits as $reading) {
                $entry = $this->thresholds->stand($run, $reading, $this->measuredFor($run, $reading) ?? $supposed, $currency, $run->entity);
                $entry = $this->overItsOwnWindow($entry, $books === null ? $period : null);
                $crossing = $this->thresholds->crossing($run, $reading, $monthly, $currency, $supposition, $run->entity);

                $legal[] = $crossing === null ? $entry : [...$entry, 'crossing' => $crossing];

                if ($entry['crossed'] === true && ! $reading->verdict->isNo()) {
                    $risks[] = $this->penalties->risk(
                        $run,
                        $place,
                        $supposition,
                        $reading->topic(),
                        ['en' => 'Registration may become due and may be late', 'ar' => 'قد يصير التسجيل واجباً وقد يتأخّر'],
                        RiskVocabulary::HIGH,
                    );
                }
            }

            foreach ($run->read($place, [RuleOutcome::FILING_REQUIREMENT], $supposition, $run->entity) as $reading) {
                if (! $reading->verdict->isNo()) {
                    $legal[] = ScenarioEntries::duty($reading);
                }
            }
        }

        return [
            // What passing a limit changes is whether tax must be charged and filed at all. How much
            // rests on rates and exemptions this scenario was not given.
            'tax' => $statutoryTax !== null ? ['liability' => $statutoryTax['scenario'], ...$statutoryTax] : EstablishmentScenario::noBase(
                'Crossing a registration threshold is not itself a tax. What it would change is '
                    .'whether tax must be charged and filed; the amount depends on rates and '
                    .'exemptions this scenario does not state.',
                'تجاوز حدّ التسجيل ليس ضريبةً بذاته. فالذي يتغيّر هو وجوب احتساب الضريبة وتقديمها؛ '
                    .'أما المقدار فيتوقّف على نسب وإعفاءات لا يذكرها هذا السيناريو.',
            ),
            'legal_impact' => $legal,
            'risks' => $risks,
        ];
    }

    /**
     * The entity's own figure over the window this limit is measured on, as the scenario leaves it.
     *
     * Null where the scenario supposes a figure of its own, or is about no entity.
     */
    private function measuredFor(ScenarioRun $run, RuleReading $reading): ?Metric
    {
        if (! $run->restates() || $run->entity === null) {
            return null;
        }

        [$figure, $why, $there] = ThresholdPosition::figureMeasured($reading->version, $reading->outcome());

        return $figure === null
            ? SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, $why[0], $why[1])
            : $run->over($run->entity, $figure, (string) ($reading->outcome()['measured_over'] ?? ''), $there)['after'] ?? null;
    }

    /**
     * Take back a "below the limit" that was read off too short a period.
     *
     * A month of sales above a yearly limit is above it. A month below says nothing about the year,
     * and printing the room left would be the most reassuring wrong number on the page.
     *
     * @param  array<string, mixed>  $entry
     * @param  array{from: string, to: string}|null  $period
     * @return array<string, mixed>
     */
    private function overItsOwnWindow(array $entry, ?array $period): array
    {
        if ($period === null || $entry['is_answered']) {
            return $entry;
        }

        $entry['supposed_period'] = $period;
        $window = (string) ($entry['measured_over'] ?? '');
        $months = RuleOutcome::rollingMonths($window) ?? self::MONTHS_IN[$window] ?? null;
        $covered = CarbonImmutable::parse($period['from'])->diffInMonths(CarbonImmutable::parse($period['to'])->addDay());

        if ($entry['crossed'] !== false || ($months !== null && $covered >= $months)) {
            return $entry;
        }

        return [
            ...$entry,
            'crossed' => null,
            'applies' => RuleEvaluator::UNKNOWN,
            'headroom' => null,
            'note' => 'The simulated sales cover '.PeriodName::between($period['from'], $period['to'], 'en', within: true).', which is less than '
                .'the period this limit is measured over. They are below the limit for that time, and '
                .'that does not show the year would be.',
            'note_ar' => 'تغطي المبيعات المحاكاة '.PeriodName::between($period['from'], $period['to'], 'ar').'، وهي مدة أقصر '
                .'من المدة التي يُقاس عليها هذا الحدّ. وهي دون الحدّ في تلك المدة، وهذا لا يدلّ على أن '
                .'السنة كلها دونه.',
        ];
    }

    /** @return array<string, mixed> */
    private function refused(LegalScenarioDefinition $definition): array
    {
        $refusal = LegalScenarioType::refusal($definition->type) ?? ['code' => 'a_scenario_type_is_not_modelled', 'en' => '', 'ar' => ''];

        return [
            'tax' => ['liability' => SimulatedBasis::unavailable(Unavailable::NO_LEGAL_COVERAGE, $refusal['en'], $refusal['ar']), 'trace' => []],
            'legal_impact' => [],
            'risks' => [],
            'refusal' => $refusal,
        ];
    }

    /**
     * Answers the author gave that no rule read this time.
     *
     * Kept visible. An answer that changed nothing looks, to the person who typed it, like one that
     * was taken into account.
     *
     * @return list<array{input: string, label: string, label_ar: string}>
     */
    private function unread(ScenarioRun $run): array
    {
        $asked = [];

        foreach ($run->versions() as $version) {
            /** @var LegalRuleVersion $version */
            foreach (array_keys(is_array($version->inputs) ? $version->inputs : []) as $name) {
                $asked[(string) $name] = true;
            }
        }

        return array_map(static function (string $name): array {
            [$en, $ar] = SuppositionName::called($name, []);

            return ['input' => $name, 'label' => ucfirst($en), 'label_ar' => $ar];
        }, array_values(array_diff(array_keys($run->definition->answers), array_keys($asked))));
    }
}
