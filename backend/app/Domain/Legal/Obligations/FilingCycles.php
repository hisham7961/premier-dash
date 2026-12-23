<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Profile\RecordHistory;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The periods one entity files for: those an authority gave its registration, or those the rule says.
 *
 * Under one law an authority may ask one company for a return each month and another for one each
 * quarter, beginning in a month it chooses. What it gave is on the registration, and it goes before
 * what the rule says of everybody. A registration is read as it stood on the day asked about, so a
 * return of the year before keeps the periods the company had then.
 *
 * Only where it is plain which return is meant. A registration says which tax it is for and not which
 * form. Where a law asks for two returns of one tax, one each month and one for the year, the cycle is
 * that of the return as long as it is, and where neither is, the periods of the rules stand.
 *
 * One of these is made for a question and thrown away with it, so nothing it has read grows old.
 */
final class FilingCycles
{
    /** The cycle has a length and nobody recorded a day it begins on. */
    public const NO_FIRST_DAY = 'nobody_recorded_when_its_periods_begin';

    /** The rule runs on a period this company has none of, as one of a financial year nobody recorded. */
    public const NO_PERIOD = 'no_period_could_be_placed';

    /** @var Collection<int, LegalEntityRegistration>|null those that name a tax and a place */
    private ?Collection $registrations = null;

    /** @var Collection<int, LegalEntityChange> */
    private Collection $changes;

    /** @var array<int, list<int>> */
    private array $lines = [];

    /** @var array<string, list<array{0: LegalRule, 1: LegalRuleVersion}>> */
    private array $returns = [];

    public function __construct(private readonly LegalEntity $entity, private readonly RulesInForce $rules = new RulesInForce) {}

    /**
     * The period of a rule that holds a day, or null with the reason it has none there.
     *
     * @param  array<string, mixed>  $outcome  what the version that is the law on that day says
     * @param  int  $place  the place the rule belongs to
     * @param  CarbonImmutable|null  $readOn  the day the registration is read on, where that is another day of the period
     * @return array{0: ObligationPeriod|null, 1: string|null}
     */
    public function periodOf(LegalRule $rule, array $outcome, int $place, CarbonImmutable $day, ?CarbonImmutable $readOn = null): array
    {
        $readOn ??= $day;
        $says = ObligationEngine::frequencyOf((string) $rule->kind, $outcome);
        $usual = $says === null ? null : ObligationPeriod::containing($says, $day, $this->entity);
        $tax = TaxType::of($outcome, (string) $rule->key);

        if ($rule->kind !== RuleOutcome::FILING_REQUIREMENT || $tax === TaxType::UNKNOWN || ! in_array($says, ObligationPeriod::CALENDAR, true)) {
            return [$usual, $usual === null ? self::NO_PERIOD : null];
        }

        $cycle = $this->given($tax, $place, $readOn);
        $isAsLong = $cycle !== null && $cycle->months() === ObligationPeriod::monthsIn($says);

        if ($cycle === null || ($isAsLong && $cycle->needsAFirstDay()) || (! $isAsLong && $this->isOneOfSeveral($rule, $tax, $place, $readOn))) {
            return [$usual, $usual === null ? self::NO_PERIOD : null];
        }

        $bounds = $cycle->around($day);

        return $bounds === null
            ? [null, self::NO_FIRST_DAY]
            // The company's own year is called by its name also where the authority says the same days.
            : [$usual?->covers(...$bounds) === true ? $usual : ObligationPeriod::given($cycle, ...$bounds), null];
    }

    /**
     * Whether a rule has another period on a day than the one that goes by this name.
     *
     * Where the law of that day is not settled, or gives no period, nothing shows that it has.
     */
    public function hasAnother(LegalRule $rule, int $place, CarbonImmutable $day, string $name): bool
    {
        $settled = $this->rules->ofRule($rule, $day->toDateString());
        $version = $settled['ambiguous'] === [] ? ($settled['governing'][0][1] ?? null) : null;
        $period = $version instanceof LegalRuleVersion ? $this->periodOf($rule, (array) $version->outcome, $place, $day)[0] : null;

        return $period !== null && $period->key !== $name;
    }

    /** @return Collection<int, LegalEntityRegistration> those on record for a tax in a place or anywhere inside it, as they stand now */
    public function registeredFor(string $tax, int $place): Collection
    {
        $names = in_array($tax, TaxType::VALUE_ADDED, true) ? TaxType::VALUE_ADDED : [$tax];

        return $this->registrations()->filter(fn (LegalEntityRegistration $row): bool => in_array($row->tax_domain, $names, true)
            && in_array($place, $this->line((int) $row->jurisdiction_id), true))->values();
    }

    /** What an authority gave the registration for a tax in a place, as it stood on a day. */
    private function given(string $tax, int $place, CarbonImmutable $day): ?FilingCycle
    {
        $on = $day->toDateString();
        $found = [];

        foreach ($this->registeredFor($tax, $place) as $row) {
            $then = clone $row;
            $then->forceFill(RecordHistory::differencesAmong($this->changes->where('subject_id', $row->id), $on));

            if ($then->coveredOn($on)) {
                $found[(int) $row->jurisdiction_id === $place ? 0 : 1][] = FilingCycle::of($then);
            }
        }

        // The one in the place itself, or those inside it where they agree. A company that files by the
        // month in one of them and by the quarter in another has told nobody which this rule is about.
        $cycles = $found[0] ?? $found[1] ?? [];
        $told = array_map(static fn (?FilingCycle $one): array => array_diff_key($one?->toArray() ?? [], ['registration_id' => true]), $cycles);

        return $told !== [] && array_all($told, static fn (array $one): bool => $one === $told[0]) ? $cycles[0] : null;
    }

    /** @return Collection<int, LegalEntityRegistration> */
    private function registrations(): Collection
    {
        if ($this->registrations !== null) {
            return $this->registrations;
        }

        $this->registrations = LegalEntityRegistration::query()
            ->where('legal_entity_id', $this->entity->id)
            ->whereNotNull('tax_domain')->whereNotNull('jurisdiction_id')
            ->orderBy('id')->get()->toBase();
        $this->changes = $this->registrations->isEmpty() ? new Collection : RecordHistory::changesOf((int) $this->entity->id, LegalEntityChange::REGISTRATION);

        return $this->registrations;
    }

    /** @return list<int> a place and everything it lies in */
    private function line(int $place): array
    {
        return $this->lines[$place] ??= array_map(
            static fn (Jurisdiction $node): int => (int) $node->id, Jurisdiction::query()->find($place)?->lineage() ?? [],
        );
    }

    /** Whether the law of the place asks for another return of this tax on that day. */
    private function isOneOfSeveral(LegalRule $rule, string $tax, int $place, CarbonImmutable $day): bool
    {
        $on = $day->toDateString();
        $this->returns[$place.':'.$on] ??= $this->rules->governingOn($place, $on, [RuleOutcome::FILING_REQUIREMENT])['governing'];

        return array_any($this->returns[$place.':'.$on], static fn (array $other): bool => $other[0]->id !== $rule->id
            && TaxType::of((array) $other[1]->outcome, (string) $other[0]->key) === $tax);
    }
}
