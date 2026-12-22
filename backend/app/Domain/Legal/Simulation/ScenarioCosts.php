<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Expansion\CostTotals;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Models\ExpansionFact;

/**
 * What a scenario would cost, from the schedules somebody researched and from nowhere else.
 *
 * The expansion study already holds a researched formation cost and a researched running cost for a
 * jurisdiction, each with its date, its source and the conditions it holds under. A scenario about
 * forming a company there is asking for the same cell, so it reads that cell. It never estimates
 * one: a formation cost this platform made up is the figure an owner budgets a company around.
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
        $wanted = self::BEARS_ON[$run->definition->type] ?? [];

        if ($wanted === []) {
            return self::nobodyLooked();
        }

        $items = [];

        foreach ($run->places() as $place) {
            $facts = $this->facts($run, $place, array_keys($wanted));

            foreach ($wanted as $dimension => $paid) {
                $items[] = $this->item($run, $place, $dimension, $paid, $facts[$dimension] ?? null, $entityForm);
            }
        }

        $known = array_values(array_filter(
            $items,
            static fn (array $item): bool => $item['amount']->isAvailable() || $item['amount']->isRange(),
        ));

        if (count($known) === 1) {
            return ['items' => $items, 'total' => $known[0]['amount'], 'as_of' => $known[0]['as_of'], 'currency' => $known[0]['currency']];
        }

        return [
            'items' => $items,
            'total' => $known === []
                ? self::nobodyLooked()['total']
                : SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'What is paid once, what is paid every year, and what another place would cost are not one figure. Each is listed by itself.',
                    'ما يُدفع مرة واحدة، وما يُدفع كل سنة، وما يكلّفه مكان آخر، ليست رقماً واحداً. وكلٌّ منها مذكور على حدة.',
                ),
            'as_of' => $known === [] ? null : min(array_column($known, 'as_of')),
            'currency' => null,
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
        $label = ExpansionDimension::catalogue()[$dimension];
        $item = [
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
        ];

        if (! $fact instanceof ExpansionFact) {
            return $item;
        }

        $item = [
            ...$item,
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
