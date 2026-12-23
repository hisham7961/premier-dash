<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;

/**
 * Being somewhere, or being something else: a new company, a branch, an added activity, a change of
 * legal form.
 *
 * All four ask what the rules of a place want from a business of a stated shape. Three of them ask
 * it twice and set the answers beside each other, because the question is never "what must a branch
 * do" on its own; it is "what does a branch save me, and what does it not".
 */
final class EstablishmentScenario implements ScenarioBlocks
{
    /** What a rule reads when it treats one business differently from another in the same place. */
    private const SHAPE = [
        SuppositionName::ENTITY_FORM, SuppositionName::ESTABLISHMENT_KIND, SuppositionName::ACTIVITY_CODE,
        SuppositionName::ACTIVITY_CODES, SuppositionName::IS_IN_A_TAX_GROUP, SuppositionName::HAS_A_HOLDING_COMPANY,
    ];

    public function __construct(private readonly ScenarioDuties $duties = new ScenarioDuties) {}

    public function blocks(ScenarioRun $run): array
    {
        return match ($run->definition->type) {
            LegalScenarioType::NEW_BRANCH => $this->branch($run),
            LegalScenarioType::NEW_ACTIVITY => $this->activity($run),
            LegalScenarioType::STRUCTURE_CHANGE => $this->structure($run),
            default => $this->company($run),
        };
    }

    /**
     * The business as each side of the question supposes it.
     *
     * Put to the rules here, and again where the profit it would make is taxed, so that what is
     * taxed is the business whose duties are listed.
     *
     * @return array<string, Supposition>
     */
    public static function shapes(ScenarioRun $run): array
    {
        $definition = $run->definition;
        $business = self::business($run);
        $as = static fn (string $kind): Supposition => $business->with(new Supposition(named: [SuppositionName::ESTABLISHMENT_KIND => $kind]));

        if ($definition->type === LegalScenarioType::NEW_BRANCH) {
            return ['branch' => $as(SuppositionName::BRANCH), 'company' => $as(SuppositionName::SUBSIDIARY)];
        }

        if ($definition->type === LegalScenarioType::NEW_ENTITY) {
            $form = $definition->text('entity_form');

            return ['company' => $as(SuppositionName::SUBSIDIARY)->with(new Supposition(named: $form === null ? [] : [SuppositionName::ENTITY_FORM => $form]))];
        }

        if ($definition->type !== LegalScenarioType::STRUCTURE_CHANGE) {
            return [];
        }

        $shape = static fn (string $form, ?bool $group, ?bool $holding): Supposition => $business->with(new Supposition(named: [
            SuppositionName::ENTITY_FORM => $form,
            ...($group === null ? [] : [SuppositionName::IS_IN_A_TAX_GROUP => $group]),
            ...($holding === null ? [] : [SuppositionName::HAS_A_HOLDING_COMPANY => $holding]),
        ]));

        // Joining a group is what the scenario supposes, so the business as it is today is outside
        // one. Where the author said nothing about a group, neither side claims anything.
        $group = $definition->boolean('joins_a_tax_group');
        $holding = $definition->boolean('adds_a_holding_company');

        return [
            'before' => $shape((string) $definition->text('from_form'), $group === true ? false : null, $holding === true ? false : null),
            'after' => $shape((string) $definition->text('to_form'), $group, $holding),
        ];
    }

    /** @return array<string, mixed> */
    private function company(ScenarioRun $run): array
    {
        ['company' => $supposed] = self::shapes($run);

        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => []];
        $rates = [];

        foreach ($run->places() as $place) {
            $found = $this->at($run, $place, $supposed);
            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->silences($run, $place, $found['readings'], [
                    'company_formation' => ScenarioEntries::REGISTRATION,
                    'licensing' => ScenarioEntries::LICENCE,
                ]),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $supposed, $found['entries'])];
            $rates = [...$rates, ...$this->treatment($run, $place, $supposed)];
        }

        return [...$answer, 'tax' => $this->treatedAs($rates)];
    }

    /** @return array<string, mixed> */
    private function branch(ScenarioRun $run): array
    {
        ['branch' => $branch, 'company' => $company] = self::shapes($run);

        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => []];
        $asBranch = [];
        $asCompany = [];
        $rates = [];
        $called = SuppositionName::values()[SuppositionName::ESTABLISHMENT_KIND];

        foreach ($run->places() as $place) {
            $found = $this->at($run, $place, $branch, 'branch');
            $other = $this->at($run, $place, $company, 'company', asks: false);

            $treated = $this->treatment($run, $place, $branch);
            $asBranch = [...$asBranch, ...$found['asked'], ...$treated];
            $asCompany = [...$asCompany, ...$other['asked'], ...$this->treatment($run, $place, $company, asks: false)];
            $rates = [...$rates, ...$treated];

            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->silences($run, $place, $found['readings'], ['company_formation' => ScenarioEntries::REGISTRATION]),
                ...$this->duties->presence($run, $place, $found['asked']),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $branch, $found['entries'])];
        }

        return [
            ...$answer,
            'tax' => $this->treatedAs($rates),
            'comparisons' => [ScenarioComparison::between(
                ScenarioComparison::CHOICE,
                ['key' => 'branch', ...$called[SuppositionName::BRANCH]],
                ['key' => 'company', ...$called[SuppositionName::SUBSIDIARY]],
                $asBranch,
                $asCompany,
            )],
        ];
    }

    /** @return array<string, mixed> */
    private function activity(ScenarioRun $run): array
    {
        $codes = $run->definition->codes('activity_codes');
        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => []];
        $before = [];
        $after = [];

        foreach ($run->places() as $place) {
            $named = [];
            $brought = [];

            // One activity at a time as well as together: a rule reading a single activity is asked
            // about each of them, and a rule reading the list sees all of them.
            foreach ($codes as $code) {
                $supposed = self::doing($codes, $code);
                $found = $this->duties->at($run, $place, $supposed, $run->entity, currency: $run->definition->currency(), about: self::turnsOnTheActivity(...));

                foreach ($found['asked'] as $index => $entry) {
                    $key = $place.':'.$entry['rule_version_id'];
                    $isNamed = $this->names($found['readings'][$index], $code);

                    if (! isset($after[$key]) || $entry['applies'] === 'yes') {
                        $after[$key] = [...$entry, 'because_of' => null, 'because_of_ar' => null];
                    }

                    // Whichever activity a rule says yes to is the one that brings the duty, if the
                    // rule asks about an activity at all. A licence renewed every year is owed for
                    // having a licence, not for this one.
                    if ($entry['applies'] === 'yes' && self::readsAnActivity($found['readings'][$index]->version)) {
                        $brought[$key][$isNamed ? 'by_name' : 'in_general'][] = $code;
                    }

                    if ($isNamed) {
                        $named[$code] = true;
                    }
                }
            }

            // A rule that reads the whole list says yes whichever of them it is asked about, so a duty
            // is put down to the ones the rule names, wherever it names any.
            foreach ($brought as $key => $by) {
                $called = ActivityNames::listed($run->activitiesNamed($by['by_name'] ?? $by['in_general']));
                $after[$key] = [...$after[$key], 'because_of' => $called['en'], 'because_of_ar' => $called['ar']];
            }

            foreach ($codes as $code) {
                if (! isset($named[$code])) {
                    [['en' => $en, 'ar' => $ar]] = $run->activitiesNamed([$code]);
                    $answer['legal_impact'][] = [
                        ...ScenarioEntries::unknown(
                            $place,
                            'activity_not_named',
                            'No approved rule here names the activity "'.Figures::name($en).'". Whether it needs a '
                                .'licence is unknown, which is not the same as needing none.',
                            'لا توجد هنا قاعدة معتمدة تسمّي النشاط «'.Figures::name($ar).'». وحاجته إلى رخصة غير '
                                .'معروفة، وهذا ليس كعدم حاجته.',
                            ScenarioEntries::LICENCE,
                        ),
                        'activity' => $en,
                        'activity_ar' => $ar,
                    ];
                }
            }

            if ($run->entity !== null) {
                $today = $this->duties->at($run, $place, new Supposition, $run->entity, asks: false, about: self::turnsOnTheActivity(...));
                $before = [...$before, ...$today['asked']];
            }

            $here = array_values(array_filter($after, static fn (array $e): bool => $e['jurisdiction_id'] === $place));
            $applying = array_values(array_filter($here, static fn (array $e): bool => $e['applies'] !== 'no'));

            $answer['legal_impact'] = [...$answer['legal_impact'], ...$applying];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...array_values(array_filter($here, static fn (array $e): bool => $e['applies'] === 'no'))];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, self::doing($codes, $codes[0] ?? ''), $applying)];
        }

        return [
            ...$answer,
            'tax' => self::noBase(
                'Adding an activity is not itself taxed. What it would sell, and at what rate, is not stated here.',
                'إضافة نشاط ليست خاضعة للضريبة بذاتها. وما يبيعه وبأي نسبة غير مذكور هنا.',
            ),
            'comparisons' => $run->entity === null ? [] : [ScenarioComparison::between(
                ScenarioComparison::CHANGE,
                ['key' => 'today', 'en' => 'Today', 'ar' => 'اليوم'],
                ['key' => 'after', 'en' => 'With the activity', 'ar' => 'مع النشاط'],
                $before,
                array_values($after),
            )],
        ];
    }

    /** @return array<string, mixed> */
    private function structure(ScenarioRun $run): array
    {
        $definition = $run->definition;
        ['before' => $today, 'after' => $then] = self::shapes($run);

        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => []];
        $before = [];
        $after = [];
        $rates = [];

        foreach ($run->places() as $place) {
            $was = $this->at($run, $place, $today, 'before', asks: false);
            $found = $this->at($run, $place, $then, 'after');

            $before = [...$before, ...$was['asked'], ...$this->treatment($run, $place, $today, $run->entity, asks: false)];
            $treated = $this->treatment($run, $place, $then, $run->entity);
            $after = [...$after, ...$found['asked'], ...$treated];
            $rates = [...$rates, ...$treated];

            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->silences($run, $place, $found['readings'], ['company_formation' => ScenarioEntries::REGISTRATION]),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $then, $found['entries'])];
        }

        return [
            ...$answer,
            'tax' => $this->treatedAs($rates),
            'comparisons' => [ScenarioComparison::between(
                ScenarioComparison::CHANGE,
                ['key' => 'before', 'en' => (string) $definition->text('from_form'), 'ar' => (string) $definition->text('from_form')],
                ['key' => 'after', 'en' => (string) $definition->text('to_form'), 'ar' => (string) $definition->text('to_form')],
                $before,
                $after,
            )],
        ];
    }

    /**
     * The duties of one place, read against the record only where the scenario is about an entity.
     *
     * A new company and a new branch do not exist, so nothing on record answers for them; a change of
     * form is about a business that does.
     *
     * @return array{asked: list<array<string, mixed>>, entries: list<array<string, mixed>>, ruled_out: list<array<string, mixed>>, readings: list<RuleReading>}
     */
    private function at(ScenarioRun $run, int $place, Supposition $supposition, ?string $side = null, bool $asks = true): array
    {
        return $this->duties->at(
            $run,
            $place,
            $supposition,
            $run->definition->type === LegalScenarioType::STRUCTURE_CHANGE ? $run->entity : null,
            $side,
            $run->definition->decimal('supposed_turnover'),
            $run->definition->currency(),
            asks: $asks,
        );
    }

    /** What the author said about the business, whatever its shape. */
    private static function business(ScenarioRun $run): Supposition
    {
        $definition = $run->definition;
        $codes = $definition->codes('activity_codes');
        $turnover = $definition->decimal('supposed_turnover');
        $currency = $definition->currency();
        $people = $definition->integer('headcount');

        $supposed = new Supposition(named: [SuppositionName::IS_ESTABLISHED_HERE => true]);

        if ($codes !== []) {
            $supposed = $supposed->with(self::doing($codes, count($codes) === 1 ? $codes[0] : null));
        }

        if ($turnover !== null && $currency !== null) {
            $supposed = $supposed->with(self::selling($turnover, $currency));
        }

        if ($people !== null) {
            $supposed = $supposed->with(new Supposition(
                named: [SuppositionName::HEADCOUNT => $people],
                counts: [LegalFactKey::EMPLOYEE_COUNT => $people],
            ));
        }

        return $supposed;
    }

    /**
     * A business that does these things, considered as doing this one of them.
     *
     * @param  list<string>  $codes
     */
    public static function doing(array $codes, ?string $code): Supposition
    {
        return new Supposition(
            named: [
                SuppositionName::ACTIVITY_CODES => $codes,
                ...($code === null ? [] : [SuppositionName::ACTIVITY_CODE => $code]),
            ],
            sets: [LegalFactKey::LICENSED_ACTIVITY => $codes, LegalFactKey::ACTUAL_ACTIVITY => $codes],
            singles: $code === null ? [] : [LegalFactKey::LICENSED_ACTIVITY => $code, LegalFactKey::ACTUAL_ACTIVITY => $code],
        );
    }

    /** A turnover, for every way a rule may ask about one. */
    public static function selling(string $turnover, string $currency): Supposition
    {
        $amount = Supposition::money($turnover, $currency);

        return new Supposition(
            named: [SuppositionName::TURNOVER => $amount],
            figures: [DerivedFigure::TURNOVER => $amount, DerivedFigure::TAXABLE_TURNOVER => $amount],
        );
    }

    /**
     * The tax rates of a place, and which of them this shape of business would fall under.
     *
     * @return list<array<string, mixed>>
     */
    private function treatment(ScenarioRun $run, int $place, Supposition $supposition, ?LegalEntity $entity = null, bool $asks = true): array
    {
        $readings = $run->read($place, [RuleOutcome::RATE, RuleOutcome::EXEMPTION], $supposition, $entity, asks: $asks, about: self::isAboutTheBusiness(...));
        $onSales = ScenarioRates::decide(array_values(array_filter(
            ScenarioRates::ofTax($readings, ...TaxType::ON_SALES),
            static fn (RuleReading $r): bool => ! ChargeBasis::isAtTheBorder($r->outcome()['basis'] ?? null),
        )));

        return array_map(static fn (RuleReading $r): array => [
            ...ScenarioRates::entry($r, RuleOutcome::RATE),
            'comes_to' => $r === $onSales['reading'] ? self::onWhatItSells($run, (string) $onSales['rate']) : null,
        ], $readings);
    }

    /** What a tax on sales comes to on the turnover supposed, or null where none is. */
    private static function onWhatItSells(ScenarioRun $run, string $rate): ?Metric
    {
        $sold = $run->definition->decimal('supposed_turnover');
        $currency = $run->definition->currency();

        return $sold === null || $currency === null ? null : $run->disclosure->tax(SimulatedBasis::estimated(
            Money::of(ScenarioRates::percentOf($sold, $rate), $currency),
            ['base' => $sold, 'rate_percent' => $rate, ...TradeScenario::PAID_ON],
        ));
    }

    /**
     * What goods are charged at a border turns on the goods. Such a rule has a place here only where
     * it reads what the business is as well.
     */
    private static function isAboutTheBusiness(LegalRuleVersion $version): bool
    {
        return ! ChargeBasis::isAtTheBorder($version->outcome['basis'] ?? null)
            || array_intersect(self::SHAPE, array_keys($version->inputs ?? [])) !== [];
    }

    /**
     * @param  list<array<string, mixed>>  $rates
     * @return array<string, mixed>
     */
    private function treatedAs(array $rates): array
    {
        return [
            ...self::noBase(
                'The rates that would apply are listed. How much they come to depends on profits and sales this scenario does not state.',
                'النسب التي تنطبق مذكورة. أما مقدارها فيتوقّف على أرباح ومبيعات لا يذكرها هذا السيناريو.',
            ),
            'rates' => array_values(array_filter($rates, static fn (array $rate): bool => $rate['applies'] !== 'no')),
        ];
    }

    /** @return array<string, mixed> */
    public static function noBase(string $en, string $ar): array
    {
        return ['liability' => SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, $en, $ar), 'trace' => []];
    }

    /**
     * The rules an added activity could change: those that ask what is done, and those of the subjects
     * that license it. A return the business files whatever it does is not a consequence of this.
     */
    private static function turnsOnTheActivity(LegalRuleVersion $version): bool
    {
        return in_array((string) $version->packVersion?->pack?->topic, ['licensing', 'sector_specific'], true)
            || self::readsAnActivity($version);
    }

    private static function readsAnActivity(LegalRuleVersion $version): bool
    {
        return self::activitiesAskedBy($version->inputs ?? []) !== [];
    }

    /**
     * @param  array<string, mixed>  $declared
     * @return list<string> the inputs that ask what the business does
     */
    private static function activitiesAskedBy(array $declared): array
    {
        return array_keys(array_filter(
            $declared,
            static fn (mixed $spec, string $name): bool => in_array($name, [SuppositionName::ACTIVITY_CODE, SuppositionName::ACTIVITY_CODES], true)
                || in_array(is_array($spec) ? ($spec['fact_key'] ?? null) : null, [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY], true),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * Whether a rule's own condition mentions this activity by its code.
     *
     * Asked of the rule as it was approved: once a supposed list answers it, what was put to the
     * evaluator no longer says which fact the rule reads.
     */
    private function names(RuleReading $reading, string $code): bool
    {
        return in_array($code, RuleExpression::literalsFor($reading->version->expression, self::activitiesAskedBy($reading->version->inputs ?? [])), true);
    }
}
