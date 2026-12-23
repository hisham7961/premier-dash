<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxType;
use App\Models\CompanyTaxSetting;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderFact;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\SupplyClassification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the law asked of a company between two days that are over: its returns, and what followed from
 * something that happened.
 *
 * Each by the rules in force, the facts on record and the places it was in and dealt with on the day
 * the period ended or the thing happened. Nothing is written. What nobody can say is named with why, and
 * nothing is concluded from it: a rule two versions of which claim the day, periods whose first day is
 * not on record, and a company or a registration nobody recorded the beginning of.
 */
final class DutiesOfThen
{
    public const CONTESTED = 'two_versions_of_the_rule_claim_the_date';

    public const PERIODS_ARE_DAYS = 'its_periods_are_days';

    /** Neither when the company was formed nor since when it is registered for the tax. */
    public const NO_BEGINNING = 'nobody_recorded_when_it_began';

    /** @var array<string, array{why: string, company_id: null, rule_id: int|null}> */
    private array $gaps = [];

    public function __construct(
        private readonly ObligationEngine $engine,
        private readonly RecordedDealings $records,
        private readonly Happenings $happenings,
    ) {}

    /**
     * `places` says how many approved rules spoke in each place the company was in or dealt with, and
     * `silent` for which days none did in each it was in.
     *
     * @param  CarbonImmutable  $to  a day that is over
     * @param  bool  $renewedToo  whether a licence that was renewed since is asked about as well
     * @return array{asked: list<AskedDuty>, places: array<int, int>, silent: array<int, list<array{from: string, to: string}>>, switched_off: list<int>, gaps: list<array{why: string, company_id: null, rule_id: int|null}>}
     */
    public function between(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to, bool $renewedToo = false): array
    {
        $this->gaps = [];
        $from = $from->startOfDay();
        $to = $to->startOfDay();
        $formed = self::day($entity->formation_date);
        $from = $formed === null || $formed->lessThan($from) ? $from : $formed;
        $to = min($to, self::day($entity->dissolution_date) ?? $to);
        $found = ['asked' => [], 'places' => [], 'silent' => [], 'switched_off' => []];

        if ($from->greaterThan($to)) {
            return [...$found, 'gaps' => []];
        }

        $summary = ['declined' => [], 'incomplete' => [], 'too_long_ago' => 0, 'obligations' => []];
        $cycles = new FilingCycles($entity);
        $on = [];

        for ($day = $from->endOfMonth()->startOfDay(); $day->lessThan($to); $day = $day->addDay()->endOfMonth()->startOfDay()) {
            $on[$day->toDateString()] = $this->placesOn($entity, $day);
        }

        $on[$to->toDateString()] = $this->placesOn($entity, $to);
        $happened = $this->happenedBetween($entity, $from, $to, $renewedToo);
        $places = self::together([...array_values($on), $this->happenings->reach($happened)]);
        $off = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);

        foreach ($places as $place => $through) {
            $jurisdiction = Jurisdiction::query()->find($place);

            if (! $jurisdiction instanceof Jurisdiction || isset($off[$place])) {
                $found['switched_off'] = [...$found['switched_off'], ...(isset($off[$place]) ? [$place] : [])];

                continue;
            }

            $events = [];
            $spoke = [];
            // Every place it was in is named, so that one with no silent day can be told from one it was not in.
            $found['silent'] += $through === null ? [$place => []] : [];

            foreach ((new RulesInForce)->stretchesOf($place, $from->toDateString(), $to->toDateString(), [
                RuleOutcome::FILING_REQUIREMENT, RuleOutcome::EXEMPTION, ...ObligationEngine::EVENT_KINDS,
            ]) as $stretch) {
                foreach ($stretch['ambiguous'] as $clash) {
                    $this->stopped(self::CONTESTED, (int) $clash['rule_id']);
                }

                if ($through === null && $stretch['governing'] === [] && $stretch['ambiguous'] === []) {
                    $found['silent'][$place][] = ['from' => $stretch['from'], 'to' => $stretch['to']];
                }

                foreach ($stretch['governing'] as [$rule, $version]) {
                    $spoke[(int) $rule->id] = true;

                    if (in_array($rule->kind, ObligationEngine::EVENT_KINDS, true)) {
                        $events[(int) $rule->id] = [$rule, $version];
                    }
                }

                foreach ($this->endsWithin($stretch, $place, $entity, $cycles) as $date => $day) {
                    $on[$date] ??= $this->placesOn($entity, $day);

                    if (array_key_exists($place, $on[$date])) {
                        $found['asked'] = [...$found['asked'], ...$this->engine->askedForWhatEndedOn($day, $entity, $jurisdiction, $stretch['governing'], $on[$date][$place], $cycles, $summary)];
                    }
                }
            }

            $found['asked'] = [...$found['asked'], ...$this->engine->askedForWhatHappenedBetween($from, $to, $entity, $jurisdiction, array_values($events), $through, $happened, $summary, $renewedToo)];
            $found['places'][$place] = count($spoke);
        }

        foreach (NotWorkedOut::in($summary) as $gap) {
            $this->stopped($gap['why'], $gap['rule_id']);
        }

        return [...$found, 'gaps' => array_values($this->gaps)];
    }

    /**
     * What decides the answer, as far as it can be read cheaply: how many records there are of each
     * kind it is read from and when one of them last changed. What the company is, and what its tax
     * settings say of a registration, are among them, because a rule may ask for either.
     *
     * Two of these that are the same mean that asking again would say the same. What is read out of the
     * books is not among them, and whoever keeps an answer asks again now and then for that.
     *
     * @return list<mixed>
     */
    public function restsOn(LegalEntity $entity, CarbonImmutable $today): array
    {
        $state = static fn (Builder $query): array => (array) $query->toBase()->selectRaw('count(*) as how_many, max(updated_at) as changed')->first();
        $held = [LegalEntityRegistration::class, LegalEntityEstablishment::class, LegalEntityFact::class, CrossBorderFact::class, CrossBorderPresence::class, SupplyClassification::class, LegalGovernanceAct::class];
        $companies = EntityBooks::verifiedCompanies($entity);
        sort($companies);

        $places = array_unique([
            ...array_keys($this->placesOn($entity, $today)),
            ...LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->whereNotNull('jurisdiction_id')->pluck('jurisdiction_id')->all(),
            ...LegalEntityEstablishment::query()->where('legal_entity_id', $entity->id)->whereNotNull('jurisdiction_id')->pluck('jurisdiction_id')->all(),
        ]);
        $countries = Jurisdiction::query()->whereKey($places)->distinct()->orderBy('country_code')->pluck('country_code')->all();
        $packs = static fn (Builder $pack): Builder => $pack->real()->whereHas('jurisdiction', static fn (Builder $place): Builder => $place->whereIn('country_code', $countries));

        return [
            $entity->formation_date?->toDateString(), $entity->dissolution_date?->toDateString(), $entity->jurisdiction_id, $countries,
            $entity->country_code, $entity->entity_form,
            LegalEntityChange::query()->where('legal_entity_id', $entity->id)->where('subject', LegalEntityChange::IDENTITY)->max('id'),
            $companies, $state(CompanyTaxSetting::query()->whereIn('company_id', $companies)),
            array_map(static fn (string $model): array => $state($model::query()->where('legal_entity_id', $entity->id)), $held),
            $state(CountryPackVersion::query()->whereHas('pack', $packs)),
            $state(LegalRuleVersion::query()->whereHas('packVersion.pack', $packs)->whereHas('rule', static fn (Builder $rule): Builder => $rule->whereIn('kind', [
                RuleOutcome::FILING_REQUIREMENT, RuleOutcome::EXEMPTION, RuleOutcome::DUE_DATE, RuleOutcome::ENTITY_FORM, ...ObligationEngine::EVENT_KINDS,
            ]))),
            Jurisdiction::idsSwitchedOff(),
        ];
    }

    /**
     * The last day of each period that ended within a stretch of one law, for the returns of one place.
     *
     * @param  array{from: string, to: string, governing: list<array{0: LegalRule, 1: LegalRuleVersion}>}  $stretch
     * @return array<string, CarbonImmutable> by the day, the earliest first
     */
    private function endsWithin(array $stretch, int $place, LegalEntity $entity, FilingCycles $cycles): array
    {
        $from = CarbonImmutable::parse($stretch['from']);
        $to = CarbonImmutable::parse($stretch['to']);
        $ends = [];

        foreach ($stretch['governing'] as [$rule, $version]) {
            $says = is_array($version->outcome) ? $version->outcome : [];

            if ($rule->kind !== RuleOutcome::FILING_REQUIREMENT) {
                continue;
            }

            if (ObligationEngine::frequencyOf((string) $rule->kind, $says) === 'day') {
                $this->stopped(self::PERIODS_ARE_DAYS, (int) $rule->id);

                continue;
            }

            for ($day = $to; ! $day->lessThan($from); $day = $period->start->startOfDay()->subDay()) {
                [$period, $why] = $cycles->periodOf($rule, $says, $place, $day);

                // Days that were supposed are shown for the period that runs. For one long over they
                // would be a return nobody can say was ever asked for by those days.
                if ($period === null || $period->isSupposed()) {
                    $this->stopped($period === null ? ($why ?? FilingCycles::NO_PERIOD) : FilingCycles::NO_FIRST_DAY, (int) $rule->id);

                    break;
                }

                // Owed once and on no calendar, as for each transaction.
                if ($period->start === null || $period->end === null) {
                    break;
                }

                if ($period->end->toDateString() <= $stretch['to'] && $this->hadBegun($entity, $rule, $says, $place, $period, $cycles)) {
                    $ends[$period->end->toDateString()] = $period->end->startOfDay();
                }
            }
        }

        ksort($ends);

        return $ends;
    }

    /**
     * Whether the company could owe a return for a period: it existed, and where it is on record as
     * registered for the tax, that registration covered some day of it.
     *
     * @param  array<string, mixed>  $says
     */
    private function hadBegun(LegalEntity $entity, LegalRule $rule, array $says, int $place, ObligationPeriod $period, FilingCycles $cycles): bool
    {
        $tax = TaxType::of($says, (string) $rule->key);
        $held = $tax === TaxType::UNKNOWN ? collect() : $cycles->registeredFor($tax, $place)->where('status', '!=', 'pending');

        if ($held->isEmpty()) {
            // Before the day it was formed nothing was read at all, so only the unknown day is left.
            if ($entity->formation_date === null) {
                $this->stopped(self::NO_BEGINNING, (int) $rule->id);
            }

            return $entity->formation_date !== null;
        }

        $since = static fn (LegalEntityRegistration $row): ?string => ($row->effective_from ?? $row->registered_on)?->toDateString();

        if ($held->contains(static fn (LegalEntityRegistration $row): bool => $since($row) !== null && $since($row) <= $period->end->toDateString()
            && ($row->effective_to === null || $row->effective_to->toDateString() >= $period->start->toDateString()))) {
            return true;
        }

        if ($held->contains(static fn (LegalEntityRegistration $row): bool => $since($row) === null)) {
            $this->stopped(self::NO_BEGINNING, (int) $rule->id);
        }

        return false;
    }

    /** @return list<Happening> */
    private function happenedBetween(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to, bool $renewedToo): array
    {
        return array_values(array_filter(
            $this->happenings->of($entity, $to, $renewedToo),
            static fn (Happening $one): bool => ! $one->on->lessThan($from) && ! $one->on->greaterThan($to),
        ));
    }

    /** @return array<int, list<string>|null> each place whose law may be asked on a day, with what led there where the company only deals there */
    private function placesOn(LegalEntity $entity, CarbonImmutable $day): array
    {
        $in = EntityJurisdictions::idsOn($entity, $day->toDateString());
        $through = EntityJurisdictions::dealtWith($entity, $day, $in, $this->records->reach($entity, $day));

        $sold = $this->engine->placesItSellsInto($entity, $day, [...$in, ...array_keys($through)], [RuleOutcome::FILING_REQUIREMENT]);

        return array_fill_keys($in, null) + $through + array_fill_keys($sold['places'], [RuleReach::SALES]);
    }

    /**
     * @param  list<array<int, list<string>|null>>  $all
     * @return array<int, list<string>|null> a place it was in at any time stays one it was in
     */
    private static function together(array $all): array
    {
        $places = [];

        foreach ($all as $some) {
            foreach ($some as $place => $through) {
                $before = array_key_exists($place, $places) ? $places[$place] : [];
                $places[$place] = $through === null || $before === null ? null : array_values(array_unique([...$before, ...$through]));
            }
        }

        return $places;
    }

    private function stopped(string $why, ?int $ruleId): void
    {
        $this->gaps[$why.'|'.$ruleId] ??= ['why' => $why, 'company_id' => null, 'rule_id' => $ruleId];
    }

    private static function day(mixed $date): ?CarbonImmutable
    {
        return $date === null ? null : CarbonImmutable::parse($date->toDateString());
    }
}
