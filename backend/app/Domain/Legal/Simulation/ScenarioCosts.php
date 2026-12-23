<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Expansion\CostTotals;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\NamedPlaces;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use App\Models\ExpansionFact;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;

/**
 * What a scenario would cost: what its author typed, what somebody researched, what a rule states.
 *
 * The expansion study already holds a researched formation cost and a researched running cost for a
 * jurisdiction, each with its date, its source and the conditions it holds under. A scenario about
 * forming a company there is asking for the same cell, so it reads that cell. It never estimates
 * one: a formation cost this platform made up is the figure an owner budgets a company around.
 *
 * An author who has a price of their own types it, and the researched one stands beside it. What a
 * licence costs, what renewing it costs and what entering a market costs are nobody's research here,
 * so each is a line even where nothing is known: it says so and names the field that states it.
 *
 * ## What is not added
 *
 * A cost paid once and a cost paid every year are different kinds of money, and the costs of two
 * places are alternatives. Each is a line of its own and no total is drawn across them.
 */
final class ScenarioCosts
{
    /** Paid once, when it happens. */
    public const ONE_OFF = 'one_off';

    /** Paid every year for as long as it lasts. */
    public const YEARLY = 'yearly';

    /** Paid once, at the end. */
    public const ON_LEAVING = 'on_leaving';

    /** What a licence for one more activity costs, and what it adds to each renewal. */
    public const LICENCE_FEE = 'licence_fee';

    public const LICENCE_RENEWAL = 'licence_renewal';

    /** What beginning to sell in a place costs before the first sale. */
    public const ENTRY_COST = 'entry_cost';

    /** Who stated a cost, as a word clients switch on. */
    public const BY_AUTHOR = 'author';

    public const BY_RESEARCH = 'research';

    public const BY_RULE = 'rule';

    /**
     * The field of the form that states each cost, where the form asks for it.
     *
     * @var array<string, string>
     */
    private const FIELD = [
        ExpansionDimension::FORMATION_COST => 'formation_cost',
        ExpansionDimension::OPERATING_AND_RENEWAL_COSTS => 'yearly_fees',
        self::LICENCE_FEE => 'licence_fee',
        self::LICENCE_RENEWAL => 'licence_renewal',
        self::ENTRY_COST => 'entry_cost_by_jurisdiction',
    ];

    /** How many times a year an amount stated for each of these is paid. */
    private const TIMES_A_YEAR = [
        'month' => 12, 'quarter' => 4, 'half_year' => 2, 'year' => 1, 'calendar_year' => 1, 'fiscal_year' => 1,
    ];

    /**
     * Which researched cells bear on each kind of scenario, and how often each is paid.
     *
     * A type that is not here has no researched cost of its own, and its block says so.
     *
     * @var array<string, array<string, string>>
     */
    private const BEARS_ON = [
        LegalScenarioType::NEW_ENTITY => [
            ExpansionDimension::FORMATION_COST => self::ONE_OFF,
            ExpansionDimension::OPERATING_AND_RENEWAL_COSTS => self::YEARLY,
        ],
        LegalScenarioType::NEW_BRANCH => [
            ExpansionDimension::FORMATION_COST => self::ONE_OFF,
            ExpansionDimension::OPERATING_AND_RENEWAL_COSTS => self::YEARLY,
        ],
        LegalScenarioType::STRUCTURE_CHANGE => [
            ExpansionDimension::FORMATION_COST => self::ONE_OFF,
            ExpansionDimension::DISSOLUTION => self::ON_LEAVING,
        ],
    ];

    /**
     * Researched statements worth reading beside each kind of scenario.
     *
     * @var array<string, list<string>>
     */
    private const WORTH_READING = [
        LegalScenarioType::NEW_ENTITY => [
            ExpansionDimension::FOREIGN_OWNERSHIP, ExpansionDimension::PERMITTED_ACTIVITIES,
            ExpansionDimension::BANKING, ExpansionDimension::AUDIT_REQUIREMENTS, ExpansionDimension::LEGAL_RESTRICTIONS,
        ],
        LegalScenarioType::NEW_BRANCH => [
            ExpansionDimension::FOREIGN_OWNERSHIP, ExpansionDimension::PERMITTED_ACTIVITIES, ExpansionDimension::LEGAL_RESTRICTIONS,
        ],
        LegalScenarioType::NEW_ACTIVITY => [ExpansionDimension::PERMITTED_ACTIVITIES, ExpansionDimension::LEGAL_RESTRICTIONS],
        LegalScenarioType::NEW_MARKET => [ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES, ExpansionDimension::PAYMENT_GATEWAYS],
        LegalScenarioType::CROSS_BORDER_SAAS => [ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES, ExpansionDimension::PAYMENT_GATEWAYS],
        LegalScenarioType::IMPORT => [ExpansionDimension::IMPORT_EXPORT],
        LegalScenarioType::HIRING => [ExpansionDimension::WAREHOUSES_AND_EMPLOYMENT, ExpansionDimension::RESIDENCE],
        LegalScenarioType::STRUCTURE_CHANGE => [ExpansionDimension::FOREIGN_OWNERSHIP, ExpansionDimension::LEGAL_RESTRICTIONS],
    ];

    public function __construct(private readonly CostTotals $totals = new CostTotals) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: Metric, as_of: string|null, currency: string|null}
     */
    public function for(ScenarioRun $run, ?string $entityForm = null): array
    {
        $items = match ($run->definition->type) {
            LegalScenarioType::NEW_ACTIVITY => $this->licences($run),
            LegalScenarioType::NEW_MARKET, LegalScenarioType::CROSS_BORDER_SAAS => $this->entries($run),
            default => $this->ofForming($run, $entityForm),
        };

        if ($items === []) {
            return self::nobodyLooked();
        }

        $known = array_values(array_filter(
            $items,
            static fn (array $item): bool => $item['amount']->isAvailable() || $item['amount']->isRange(),
        ));

        // A figure its author typed is of no day.
        $dates = array_filter(array_column($known, 'as_of'));

        // A cost beside another that nobody knows is no total: it would make the plan that knows less the cheaper one.
        if (count($items) === 1 && $known !== []) {
            return ['items' => $items, 'total' => $known[0]['amount'], 'as_of' => $known[0]['as_of'], 'currency' => $known[0]['currency']];
        }

        // Every one of these markets is entered, so what each costs is paid beside what the others do.
        if ($items[0]['dimension'] === self::ENTRY_COST && count($known) === count($items)) {
            $all = array_map(static fn (array $item): SupposedAmount => SupposedAmount::read($item['amount']), $known);

            return [
                'items' => $items,
                'total' => array_reduce(array_slice($all, 1), static fn (SupposedAmount $sum, SupposedAmount $one): SupposedAmount => $sum->plus($one), $all[0])->metric(['is_an_assumption' => true]),
                'as_of' => null,
                'currency' => $known[0]['currency'],
            ];
        }

        if ($known !== [] && count($known) < count($items)) {
            return ['items' => $items, 'total' => self::notAllKnown($items, $known), 'as_of' => $dates === [] ? null : min($dates), 'currency' => null];
        }

        return [
            'items' => $items,
            'total' => $known === []
                ? ($items[0]['dimension'] === ExpansionDimension::FORMATION_COST ? self::nobodyLooked()['total'] : $items[0]['amount'])
                : SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'What is paid once, what is paid every year, and what another place would cost are not one figure. Each is listed by itself.',
                    'ما يُدفع مرة واحدة، وما يُدفع كل سنة، وما يكلّفه مكان آخر، ليست رقماً واحداً. وكلٌّ منها مذكور على حدة.',
                ),
            'as_of' => $dates === [] ? null : min($dates),
            'currency' => null,
        ];
    }

    /**
     * What forming something costs, and what keeping it costs.
     *
     * @return list<array<string, mixed>>
     */
    private function ofForming(ScenarioRun $run, ?string $entityForm): array
    {
        $wanted = self::BEARS_ON[$run->definition->type] ?? [];
        $items = [];

        foreach ($wanted === [] ? [] : $run->places() as $place) {
            $facts = $this->facts($run, $place, array_keys($wanted));

            foreach ($wanted as $dimension => $paid) {
                $items[] = $this->asTyped($run, $this->item($run, $place, $dimension, $paid, $facts[$dimension] ?? null, $entityForm));
            }
        }

        return $items;
    }

    /**
     * What a licence for the activity costs in each place, and what it adds to each renewal.
     *
     * An approved rule may state a fee. Where several do, or one is not settled, none is taken: which
     * of them is paid is a finding about the business.
     *
     * @return list<array<string, mixed>>
     */
    private function licences(ScenarioRun $run): array
    {
        $codes = $run->definition->codes('activity_codes');
        $items = [];

        foreach ($run->places() as $place) {
            $fees = $run->read(
                $place,
                [RuleOutcome::RATE],
                EstablishmentScenario::doing($codes, count($codes) === 1 ? $codes[0] : null),
                $run->entity,
                about: static fn (LegalRuleVersion $version): bool => RuleReading::topicOf($version) === 'licensing'
                    && str_starts_with((string) ($version->outcome['unit'] ?? ''), 'currency:'),
            );
            $fees = array_filter($fees, static fn (RuleReading $fee): bool => ! $fee->verdict->isNo());
            $yearly = array_filter($fees, static fn (RuleReading $fee): bool => isset(self::TIMES_A_YEAR[$fee->outcome()['applies_per'] ?? '']));

            $items[] = $this->asTyped($run, $this->stated($run, $place, self::LICENCE_FEE, self::ONE_OFF, array_values(array_diff_key($fees, $yearly)), [
                'What the licence costs is not known: this scenario does not state it and no approved rule does.',
                'تكلفة الرخصة غير معروفة: لا يذكرها هذا السيناريو ولا تنصّ عليها قاعدة معتمدة.',
            ]));
            $items[] = $this->asTyped($run, $this->stated($run, $place, self::LICENCE_RENEWAL, self::YEARLY, array_values($yearly), [
                'What renewing the licence costs is not known: this scenario does not state it and no approved rule does.',
                'تكلفة تجديد الرخصة غير معروفة: لا يذكرها هذا السيناريو ولا تنصّ عليها قاعدة معتمدة.',
            ]));
        }

        return $items;
    }

    /**
     * What beginning to sell in each place costs, which only its author can say.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(ScenarioRun $run): array
    {
        return array_map(fn (int $place): array => $this->asTyped($run, $this->stated($run, $place, self::ENTRY_COST, self::ONE_OFF, [], [
            'What entering this market costs is not known, because this scenario does not state it.',
            'تكلفة دخول هذا السوق غير معروفة، لأن هذا السيناريو لا يذكرها.',
        ])), $run->places());
    }

    /**
     * A cost nobody researches here, as an approved rule states it or as an unknown.
     *
     * @param  list<RuleReading>  $rules  that state such a fee and may apply
     * @param  array{0: string, 1: string}  $unknown
     * @return array<string, mixed>
     */
    private function stated(ScenarioRun $run, int $place, string $what, string $paid, array $rules, array $unknown): array
    {
        $only = count($rules) === 1 && $rules[0]->verdict->isYes() ? $rules[0] : null;
        $item = [
            ...self::blank($place, $what, self::called()[$what], $paid),
            'amount' => $rules === []
                ? SimulatedBasis::unavailable(Unavailable::NOT_YET_MEASURED, ...$unknown)
                : SimulatedBasis::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Approved rules state fees here, and which of them this activity pays is not settled.',
                    'تنصّ قواعد معتمدة هنا على رسوم، وأيُّها يدفعه هذا النشاط لم يُبَتّ فيه.',
                ),
        ];

        if ($only === null) {
            return $item;
        }

        $outcome = $only->outcome();
        $currency = strtoupper(substr((string) $outcome['unit'], strlen('currency:')));
        $times = self::TIMES_A_YEAR[$outcome['applies_per'] ?? ''] ?? 1;

        return [
            ...$item,
            'amount' => SimulatedBasis::estimated(
                Money::of(BigDecimal::of((string) $outcome['rate'])->multipliedBy($times), $currency),
                ['rule_version_id' => (int) $only->version->id, 'as_of' => $run->asOf()],
            ),
            'currency' => $currency,
            'as_of' => $run->asOf(),
            'stated_by' => self::BY_RULE,
            'rule' => ScenarioEntries::cite($only),
        ];
    }

    /**
     * The same cost as the author states it, with what was found for it beside it.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function asTyped(ScenarioRun $run, array $item): array
    {
        $field = self::FIELD[$item['dimension']] ?? null;

        if ($field === null || ! isset(LegalScenarioDefinition::FIELDS[$run->definition->type][$field])) {
            return $item;
        }

        $typed = $item['dimension'] === self::ENTRY_COST
            ? $run->definition->amountFor($field, (int) $item['jurisdiction_id'])
            : $run->definition->decimal($field);
        $currency = $run->definition->currency();

        if ($typed === null || $currency === null) {
            return [...$item, 'field' => $field];
        }

        return [
            ...$item,
            'field' => $field,
            'stated_by' => self::BY_AUTHOR,
            'amount' => SimulatedBasis::estimated(Money::of($typed, $currency), ['is_an_assumption' => true]),
            'currency' => $currency,
            'as_of' => null,
            'found' => $item['amount']->isAvailable() || $item['amount']->isRange() ? $item['amount'] : null,
            'found_as_of' => $item['amount']->isAvailable() || $item['amount']->isRange() ? $item['as_of'] : null,
        ];
    }

    /**
     * Researched statements that bear on the question, marked as research and never as a rule.
     *
     * @return list<array<string, mixed>>
     */
    public function worthReading(ScenarioRun $run): array
    {
        $wanted = self::WORTH_READING[$run->definition->type] ?? [];
        $catalogue = ExpansionDimension::catalogue();
        $read = [];

        foreach ($wanted === [] ? [] : $run->places() as $place) {
            foreach ($this->facts($run, $place, $wanted) as $dimension => $fact) {
                $read[] = [
                    'jurisdiction_id' => $place,
                    'dimension' => $dimension,
                    'label' => $catalogue[$dimension]['en'] ?? $dimension,
                    'label_ar' => $catalogue[$dimension]['ar'] ?? $dimension,
                    'statement' => (string) $fact->statement,
                    'statement_ar' => (string) $fact->statement_ar,
                    'outcome' => $fact->outcome,
                    'cap_percent' => $fact->cap_percent === null ? null : (string) $fact->cap_percent,
                    'assumptions' => is_array($fact->assumptions) ? array_values($fact->assumptions) : [],
                    'is_an_approved_rule' => false,
                    ...$this->source($fact),
                ];
            }
        }

        return $read;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(
        ScenarioRun $run,
        int $place,
        string $dimension,
        string $paid,
        ?ExpansionFact $fact,
        ?string $entityForm,
    ): array {
        $item = self::blank($place, $dimension, ExpansionDimension::catalogue()[$dimension], $paid);

        if (! $fact instanceof ExpansionFact) {
            return $item;
        }

        $item = [
            ...$item,
            'stated_by' => self::BY_RESEARCH,
            'as_of' => $fact->as_of?->toDateString(),
            'assumptions' => is_array($fact->assumptions) ? array_values($fact->assumptions) : [],
            'conditions' => $fact->conditions(),
            ...$this->source($fact),
        ];

        $researchedFor = $fact->conditions()['entity_form'] ?? null;

        if (is_string($researchedFor) && $entityForm !== null && mb_strtolower($researchedFor) !== mb_strtolower($entityForm)) {
            // Another legal form's fee is not a rough version of this one's.
            $item['amount'] = SimulatedBasis::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'This cost was researched for "'.$researchedFor.'", which is not the form this scenario supposes.',
                'بُحثت هذه التكلفة للشكل «'.$researchedFor.'»، وهو غير الشكل الذي يفترضه هذا السيناريو.',
                ['researched_for' => $researchedFor],
            );

            return $item;
        }

        // In the schedule's own money. A cost read in dirhams stays in dirhams.
        $currency = is_string($fact->currency) && $fact->currency !== ''
            ? mb_strtoupper($fact->currency)
            : self::firstCurrencyOf($fact);

        if ($currency === null) {
            return $item;
        }

        $costed = $this->totals->for($fact, $currency);
        $total = $costed['total'];
        $as_of = $costed['oldest_as_of'] ?? $item['as_of'];
        $meta = ['as_of' => $as_of, 'dimension' => $dimension, 'items' => count($costed['items'])];

        $item['currency'] = $currency;
        $item['as_of'] = $as_of;
        $item['components'] = $run->disclosure->exposure ? $costed['items'] : [];
        $item['amount'] = $run->disclosure->modelled(match (true) {
            $total->isRange() => SimulatedBasis::range($total->low, $total->high, $meta),
            $total->isAvailable() && $total->money() !== null => SimulatedBasis::estimated($total->money(), $meta),
            default => $total,
        });

        return $item;
    }

    /**
     * A cost as it stands before anybody has stated it.
     *
     * @param  array{en: string, ar: string}  $label
     * @return array<string, mixed>
     */
    private static function blank(int $place, string $dimension, array $label, string $paid): array
    {
        return [
            'jurisdiction_id' => $place,
            'dimension' => $dimension,
            'label' => $label['en'],
            'label_ar' => $label['ar'],
            'paid' => $paid,
            'amount' => SimulatedBasis::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'Nobody has researched this cost for this jurisdiction yet.',
                'لم يبحث أحد هذه التكلفة لهذه الولاية القضائية بعد.',
            ),
            'currency' => null,
            'as_of' => null,
            'components' => [],
            'assumptions' => [],
            'conditions' => [],
            'stated_by' => null,
            'field' => null,
            'found' => null,
            'found_as_of' => null,
            'rule' => null,
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    private static function called(): array
    {
        return [
            self::LICENCE_FEE => ['en' => 'Cost of the licence', 'ar' => 'تكلفة الرخصة'],
            self::LICENCE_RENEWAL => ['en' => 'Renewing the licence', 'ar' => 'تجديد الرخصة'],
            self::ENTRY_COST => ['en' => 'Cost of entering', 'ar' => 'تكلفة الدخول'],
        ];
    }

    /**
     * That some of the costs of a plan are known and others are not, and which are not.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>  $known
     */
    private static function notAllKnown(array $items, array $known): Metric
    {
        $places = NamedPlaces::of(array_column($items, 'jurisdiction_id'));
        $several = count(array_unique(array_column($items, 'jurisdiction_id'))) > 1;
        $missing = array_filter($items, static fn (array $item): bool => ! in_array($item, $known, true));
        $named = static fn (string $label, string $name): string => implode($label === 'label' ? ', ' : '، ', array_map(
            static fn (array $item): string => $item[$label].($several && isset($places[$item['jurisdiction_id']]) ? ' ('.($places[$item['jurisdiction_id']][$name] ?? $places[$item['jurisdiction_id']]['name']).')' : ''),
            $missing,
        ));

        return SimulatedBasis::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'Not every cost of this plan is known, so there is no total. Not known: '.$named('label', 'name').'.',
            'لا تُعرف كل تكاليف هذه الخطة، فلا إجمالي لها. غير المعروف: '.$named('label_ar', 'name_ar').'.',
        );
    }

    /** @return array<string, mixed> */
    private function source(ExpansionFact $fact): array
    {
        return [
            'as_of' => $fact->as_of?->toDateString(),
            'provenance' => (string) $fact->provenance,
            'needs_expert_verification' => (bool) $fact->needs_expert_verification,
            'legal_source_version_id' => $fact->legal_source_version_id === null ? null : (int) $fact->legal_source_version_id,
            'source_locator' => $fact->source_locator,
        ];
    }

    /**
     * What somebody recorded, never what a model put forward.
     *
     * @param  list<string>  $dimensions
     * @return array<string, ExpansionFact>
     */
    private function facts(ScenarioRun $run, int $jurisdictionId, array $dimensions): array
    {
        sort($dimensions);

        /** @var array<string, array<string, mixed>> $rows */
        $rows = $run->record->remember(
            implode('|', ['researched', $jurisdictionId, implode(',', $dimensions)]),
            static fn (): array => ExpansionFact::query()
                ->authoritative()
                ->where('jurisdiction_id', $jurisdictionId)
                ->whereIn('dimension', $dimensions)
                ->get()
                ->mapWithKeys(static fn (ExpansionFact $fact): array => [(string) $fact->dimension => $fact->getAttributes()])
                ->all(),
        );

        return array_map(static fn (array $row): ExpansionFact => (new ExpansionFact)->newFromBuilder($row), $rows);
    }

    private static function firstCurrencyOf(ExpansionFact $fact): ?string
    {
        // A step of the way out may be on file before anybody has priced it.
        $code = array_values(array_filter(array_column(is_array($fact->items) ? $fact->items : [], 'currency')))[0] ?? null;

        return is_string($code) ? mb_strtoupper($code) : null;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: Metric, as_of: null, currency: null}
     */
    private static function nobodyLooked(): array
    {
        return [
            'items' => [],
            'total' => SimulatedBasis::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'Nobody has researched what this would cost. A figure here would need the official '
                    .'schedule it was read from and the date it was read.',
                'لم يبحث أحد ما يكلّفه هذا. والرقم هنا يلزمه الجدول الرسمي الذي قُرئ منه وتاريخ قراءته.',
            ),
            'as_of' => null,
            'currency' => null,
        ];
    }
}
