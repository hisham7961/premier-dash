<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Worded;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The date a filing is due, derived from a reviewed `due_date` rule and from nothing else.
 *
 * §9 draws the line this class sits on: a deadline is a statutory fact, so it comes from an approved
 * rule that cites a source, or it does not exist. There is no fallback, no default of thirty days,
 * and no date on an obligation whose dating rule could not be resolved. Every path that cannot reach
 * a date returns {@see Deadline::none()} with a reason, and the reason is stored so the screen can
 * say *why* a filing shows no date instead of leaving a blank the reader fills in themselves.
 *
 * ## Which rule dates which filing
 *
 * The filing requirement names it: `dated_by` in its own reviewed outcome holds the key of a
 * `due_date` rule in the same pack. `LegalRuleRegistry` refuses a key that names nothing, or
 * something of the wrong kind, at the moment the version is written. Here the named rule is resolved
 * to whichever of its versions is **active and in force on the day the engine runs** — the rule is
 * pinned, the version is not, because a deadline moves without the filing requirement changing.
 *
 * The version that supplied the date is then recorded on the obligation, so a correction can find
 * every deadline it touched.
 *
 * ## The dating rule is evaluated, not just read
 *
 * A `due_date` rule has an expression like any other: "returns are due on the 28th, unless the
 * taxpayer is in the quarterly scheme, in which case the last day of the month". So the rule is run
 * against the entity's facts and only a `yes` yields a date. An `unknown` — a fact nobody recorded —
 * yields no date and says so, because the alternative is presenting the default branch of a rule
 * whose condition was never established.
 *
 * ## The arithmetic, stated rather than left to a library
 *
 * From the anchor date, in this order: `month_of_year` sets the month, `day_of_month` sets the day,
 * then `offset_months`, then `last_day_of_month` goes to
 * the end of the month reached, then `offset_days`. Fixed in that order because the alternatives disagree —
 * "the 28th of the month three months after the period ends" and "three months after the 28th" are
 * different dates — and a reviewer reading the rule needs to know which one they approved.
 *
 * Adding months never overflows: one month after 31 January is 28 February, not 3 March. That is the
 * convention of every statute this platform has seen, but it *is* a convention, and §9's limitation
 * list carries it as one — a jurisdiction that rolls forward instead needs its own reviewed rule.
 *
 * ## A weekend or a holiday moves nothing by itself
 *
 * §9 forbids adjusting a deadline by "a generic holiday assumption", so the date this produces is the
 * date the rule states, even when it falls on a Friday in the Gulf or a public holiday anywhere. A
 * jurisdiction whose law moves a deadline off a non-working day states that in the dating rule itself,
 * as `on_a_day_off`, reviewed and cited like every other field of it, and that version is then named
 * as the one that moved the date. A calendar library guessing it would be this platform asserting a
 * legal fact nobody approved — and quietly making a filing look one day later than it is.
 *
 * Which days those are is read from what a person recorded for that place. Where nobody recorded the
 * year, the date stays where the rule put it and the calendar says that it may move.
 *
 * ## The zone travels with the date
 *
 * From the obligation's jurisdiction, or the nearest ancestor that states one: a free zone sits
 * physically inside its emirate, so inheriting the emirate's zone is geography rather than law. Where
 * no ancestor states a zone there is no date at all — `legal_obligations_due_date_carries_its_zone`
 * would refuse it, and defaulting to UTC would move every deadline in the Gulf by four hours.
 */
final readonly class DeadlineResolver
{
    /**
     * Anchors this platform can place on a calendar, each with what supplies it.
     *
     * The rest of {@see RuleOutcome::ANCHORS} — `event_date`, `notice_date`, `invoice_date` — are
     * anchored to something no entity-level record holds: the day a notice arrived, the date on one
     * invoice. A filing dated from one of those needs the event, and until something supplies it the
     * honest answer is no date with the anchor named.
     *
     * @var list<string>
     */
    public const RESOLVABLE_ANCHORS = [
        'period_end', 'period_start', 'financial_year_end',
        'registration_date', 'incorporation_date', 'fixed_date',
    ];

    public function __construct(private WorkingDays $days = new WorkingDays) {}

    /**
     * The deadline for one filing obligation, or the reason it has none.
     *
     * @param  array<string, mixed>  $filingOutcome  the filing requirement's reviewed outcome
     */
    public function resolve(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        LegalRule $filingRule,
        array $filingOutcome,
        ObligationPeriod $period,
        CarbonImmutable $asOf,
    ): Deadline {
        $key = $filingOutcome['dated_by'] ?? null;

        if (! is_string($key) || $key === '') {
            return Deadline::none('the_filing_rule_names_no_dating_rule');
        }

        $version = $this->datingVersion($filingRule, $key, $asOf);

        return $version instanceof LegalRuleVersion
            ? $this->under($version, $key, $entity, $jurisdiction, $period, $asOf)
            : Deadline::none($version);
    }

    /**
     * The deadline one version of a dating rule gives this filing, whether or not it is in force.
     *
     * Asked of a draft, it says what the draft would do to a return that is on record. Nothing keeps
     * the answer.
     */
    public function under(
        LegalRuleVersion $version,
        string $key,
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        ObligationPeriod $period,
        CarbonImmutable $asOf,
    ): Deadline {
        if ($period->isSupposed()) {
            return Deadline::none(FilingCycles::NO_FIRST_DAY);
        }

        [$evidence, $gaps] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            $asOf,
            place: $jurisdiction,
        );

        $verdict = $version->evaluate($evidence);

        if (! $verdict->isYes()) {
            // `no` is a dating rule that does not cover this entity; `unknown` is one whose condition
            // nobody has the facts to settle. Neither states a date for this filing, and taking the
            // outcome anyway would be reading a rule's conclusion without its condition.
            return Deadline::none($verdict->isNo()
                ? 'the_dating_rule_does_not_cover_this_entity'
                : 'the_dating_rule_is_undecidable'.($gaps === [] ? '' : ':'.(string) array_key_first($gaps)));
        }

        /** @var array<string, mixed> $outcome */
        $outcome = is_array($version->outcome) ? $version->outcome : [];
        $anchor = $outcome['anchor'] ?? null;

        if (! is_string($anchor) || ! in_array($anchor, self::RESOLVABLE_ANCHORS, true)) {
            return Deadline::none('the_anchor_is_not_one_this_platform_can_place:'.(is_string($anchor) ? $anchor : 'none'));
        }

        $zone = $this->timezoneFor($jurisdiction);

        if ($zone === null) {
            return Deadline::none('no_jurisdiction_in_the_chain_states_a_timezone');
        }

        [$from, $fromReason] = $this->anchorDate($anchor, $entity, $jurisdiction, $period, $asOf);

        if (! $from instanceof CarbonImmutable) {
            return Deadline::none($fromReason ?? 'the_anchor_date_is_not_on_record:'.$anchor);
        }

        [$due, $stated, $because] = $this->dateFrom($from, $outcome, $jurisdiction);

        return Deadline::on(
            $due,
            $zone,
            $this->basis($version, $key, $anchor, $from, $outcome, $zone, $because),
            (int) $version->id,
            $due->equalTo($stated) ? null : $stated,
        );
    }

    /**
     * The date a rule counts from a day, moved off a day off where that rule says so.
     *
     * A scenario counts a registration deadline from a day nobody has reached yet, and a breach is
     * counted from the hour it was noticed. "Within 30 days" is read here for all of them.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} the date, where the rule had put it, and what is kept about the move
     */
    public function dateFrom(CarbonImmutable $from, array $outcome, Jurisdiction $jurisdiction): array
    {
        $stated = self::countFrom($from, $outcome);
        [$due, $because] = $this->offADayOff($stated, $outcome['on_a_day_off'] ?? null, $jurisdiction);

        return [$due, $stated, $because];
    }

    /**
     * Where the rule puts a date that falls on a day off, and the sentence that is kept about it.
     *
     * @return array{0: CarbonImmutable, 1: string}
     */
    private function offADayOff(CarbonImmutable $stated, mixed $move, Jurisdiction $jurisdiction): array
    {
        if (! is_string($move)) {
            return [$stated, 'No weekend or holiday shift applied.'];
        }

        $on = $stated->toDateString();
        $found = $move === RuleOutcome::PREVIOUS_WORKING_DAY
            ? $this->days->previousWorkingDay($jurisdiction, $on)
            : $this->days->nextWorkingDay($jurisdiction, $on);
        $which = str_replace('_', ' ', $move);

        return match ($found['on']) {
            null => [$stated, "This version moves it off a day off to the {$which}, and the days off there are not on record, so it was left."],
            $on => [$stated, "This version moves it off a day off to the {$which}, and it is a working day there."],
            default => [CarbonImmutable::parse($found['on'], $stated->timezone)->startOfDay(), "Moved from {$on}, a day off there, to the {$which}, as this version states."],
        };
    }

    /** The anchors that are a thing happening rather than a point in a period. */
    public const EVENT_ANCHORS = ['event_date', 'notice_date'];

    /**
     * The date a rule counts from something that happened: a breach noticed, a request received.
     *
     * The caller hands over the governing version, because an event is dated by the rule in force
     * when it became known and not by today's. The day it is counted from is the local day in the
     * country the rule belongs to: an incident noticed at 23:30 there did not happen tomorrow
     * because a server keeps another clock.
     */
    public function fromEvent(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        LegalRuleVersion $version,
        string $key,
        CarbonImmutable $happenedAt,
    ): Deadline {
        return $this->countingFrom($entity, $jurisdiction, $version, $key, $happenedAt, self::EVENT_ANCHORS,
            static fn (string $zone): CarbonImmutable => $happenedAt->setTimezone($zone)->startOfDay());
    }

    /**
     * The deadline of a duty that began with something on a calendar day: a licence given, a first
     * sale. Dated by the rule the duty names, as that rule stood on the day `$lawOn`.
     *
     * A company's own formation and registration dates are such days, so a rule that counts from one
     * of them is read as counting from it.
     *
     * @param  array<string, mixed>  $outcome  what the duty's own version says
     */
    public function ofEvent(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        LegalRule $duty,
        array $outcome,
        Happening $happened,
        CarbonImmutable $lawOn,
    ): Deadline {
        $key = $outcome['dated_by'] ?? null;

        if (! is_string($key) || $key === '') {
            return Deadline::none('the_filing_rule_names_no_dating_rule');
        }

        $version = $this->datingVersion($duty, $key, $lawOn);
        $anchors = [...self::EVENT_ANCHORS, 'fixed_date', ...(match ($happened->event) {
            DutyEvent::FORMATION => ['incorporation_date'],
            DutyEvent::REGISTRATION => ['registration_date'],
            default => [],
        })];

        return $version instanceof LegalRuleVersion
            ? $this->countingFrom($entity, $jurisdiction, $version, $key, $lawOn, $anchors,
                static fn (string $zone): CarbonImmutable => CarbonImmutable::parse($happened->on->toDateString(), $zone)->startOfDay())
            : Deadline::none($version);
    }

    /**
     * The last day to register once a limit was passed, counted from the day it was. By the rule the limit
     * names, as that rule stood on that day.
     *
     * @param  array<string, mixed>  $outcome  what the version says that was the law on that day
     */
    public function ofPassedLimit(LegalEntity $entity, Jurisdiction $jurisdiction, LegalRule $limit, array $outcome, CarbonImmutable $passedOn): Deadline
    {
        $key = $outcome['dated_by'] ?? null;

        if (! is_string($key) || $key === '') {
            return Deadline::none('the_limit_names_no_dating_rule');
        }

        $version = $this->datingVersion($limit, $key, $passedOn);

        return $version instanceof LegalRuleVersion
            ? $this->countingFrom($entity, $jurisdiction, $version, $key, $passedOn, ['event_date'],
                static fn (string $zone): CarbonImmutable => CarbonImmutable::parse($passedOn->toDateString(), $zone)->startOfDay())
            : Deadline::none($version);
    }

    /**
     * The last day to renew something that ends, counted back from its end or on from it as the
     * renewal rule itself says. Such a rule names no second one to date it.
     */
    public function ofRenewal(Jurisdiction $jurisdiction, LegalRule $rule, LegalRuleVersion $version, CarbonImmutable $ends): Deadline
    {
        $zone = $this->timezoneFor($jurisdiction);

        if ($zone === null) {
            return Deadline::none('no_jurisdiction_in_the_chain_states_a_timezone');
        }

        $says = is_array($version->outcome) ? $version->outcome : [];
        $count = [
            'offset_days' => (int) ($says['days_after_end'] ?? 0) - (int) ($says['days_before_end'] ?? 0),
            'on_a_day_off' => $says['on_a_day_off'] ?? null,
        ];
        $from = CarbonImmutable::parse($ends->toDateString(), $zone)->startOfDay();
        [$due, $stated, $because] = $this->dateFrom($from, $count, $jurisdiction);

        return Deadline::on(
            $due,
            $zone,
            $this->basis($version, (string) $rule->key, 'event_date', $from, $count, $zone, $because),
            (int) $version->id,
            $due->equalTo($stated) ? null : $stated,
        );
    }

    /**
     * @param  list<string>  $anchors  what the rule may count from here
     * @param  Closure(string): CarbonImmutable  $day  the day it counts from, in the zone of the place
     */
    private function countingFrom(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        LegalRuleVersion $version,
        string $key,
        CarbonImmutable $factsOn,
        array $anchors,
        Closure $day,
    ): Deadline {
        [$evidence, $gaps] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            $factsOn,
            place: $jurisdiction,
        );

        $verdict = $version->evaluate($evidence);

        if (! $verdict->isYes()) {
            return Deadline::none($verdict->isNo()
                ? 'the_dating_rule_does_not_cover_this_entity'
                : 'the_dating_rule_is_undecidable'.($gaps === [] ? '' : ':'.(string) array_key_first($gaps)));
        }

        $outcome = is_array($version->outcome) ? $version->outcome : [];
        $anchor = $outcome['anchor'] ?? null;

        if (! is_string($anchor) || ! in_array($anchor, $anchors, true)) {
            return Deadline::none('the_anchor_is_not_one_this_platform_can_place:'.(is_string($anchor) ? $anchor : 'none'));
        }

        $zone = $this->timezoneFor($jurisdiction);

        if ($zone === null) {
            return Deadline::none('no_jurisdiction_in_the_chain_states_a_timezone');
        }

        $from = $day($zone);
        [$due, $stated, $because] = $this->dateFrom($from, $outcome, $jurisdiction);

        return Deadline::on(
            $due,
            $zone,
            $this->basis($version, $key, $anchor, $from, $outcome, $zone, $because),
            (int) $version->id,
            $due->equalTo($stated) ? null : $stated,
        );
    }

    /**
     * The version of the named dating rule that governs this date, or why there is none.
     *
     * Same pack as the rule that names it — the registry checked that when the key was written, and
     * checking it again here means a pack whose rules were edited around the check still cannot date
     * a filing from another country's rule.
     */
    private function datingVersion(LegalRule $dated, string $key, CarbonImmutable $asOf): LegalRuleVersion|string
    {
        $rule = LegalRule::query()
            ->where('country_pack_id', $dated->country_pack_id)
            ->where('key', $key)
            ->where('kind', RuleOutcome::DUE_DATE)
            ->first();

        if (! $rule instanceof LegalRule) {
            return 'the_dating_rule_has_no_version_in_force';
        }

        $settled = (new RulesInForce)->ofRule($rule, $asOf->toDateString());

        if ($settled['ambiguous'] !== []) {
            return 'two_versions_of_the_dating_rule_claim_the_date';
        }

        return $settled['governing'][0][1] ?? 'the_dating_rule_has_no_version_in_force';
    }

    /**
     * The date the offsets are counted from, or null with the reason it is not on record.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string}
     */
    private function anchorDate(
        string $anchor,
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        ObligationPeriod $period,
        CarbonImmutable $asOf,
    ): array {
        return match ($anchor) {
            'period_end' => [$period->end, 'the_obligation_has_no_period_end'],
            'period_start' => [$period->start, 'the_obligation_has_no_period_start'],
            'financial_year_end' => [
                ObligationPeriod::financialYearOf($period->end ?? $asOf, $entity)?->end,
                'the_entity_has_no_recorded_fiscal_period',
            ],
            'registration_date' => [
                $this->registrationDate($entity, $jurisdiction, $asOf),
                'no_registration_in_this_jurisdiction_states_a_date',
            ],
            'incorporation_date' => [
                $entity->formation_date === null ? null : CarbonImmutable::parse((string) $entity->formation_date)->startOfDay(),
                'the_entity_has_no_recorded_formation_date',
            ],
            // A fixed date is not counted from anything: the rule states the day, and the only
            // question is which year it falls in. The period it belongs to answers that.
            'fixed_date' => [($period->end ?? $period->start ?? $asOf)->startOfDay(), null],
            default => [null, 'the_anchor_is_not_one_this_platform_can_place:'.$anchor],
        };
    }

    /**
     * The date this entity registered in this jurisdiction, where exactly one registration states it.
     *
     * Several registrations stating different dates is not a tie this class breaks. An entity
     * registered twice in one jurisdiction is a data question for a person, and picking the earlier
     * one would put a deadline on screen that rests on a guess about which registration the filing
     * belongs to.
     */
    private function registrationDate(LegalEntity $entity, Jurisdiction $jurisdiction, CarbonImmutable $asOf): ?CarbonImmutable
    {
        $dates = LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $jurisdiction->id)
            ->active()
            ->whereNotNull('registered_on')
            ->pluck('registered_on')
            ->map(static fn (mixed $date): string => CarbonImmutable::parse((string) $date)->toDateString())
            ->unique()
            ->values();

        if ($dates->count() !== 1) {
            return null;
        }

        return CarbonImmutable::parse((string) $dates->first())->startOfDay();
    }

    /**
     * The offsets, in the fixed order the class docblock states.
     *
     * @param  array<string, mixed>  $outcome
     */
    private static function countFrom(CarbonImmutable $from, array $outcome): CarbonImmutable
    {
        $due = $from->startOfDay();

        $month = $outcome['month_of_year'] ?? null;

        if (is_int($month) && $month >= 1 && $month <= 12) {
            // Set the month, keeping the day where it still exists. 31 March moved to February is the
            // 28th or 29th, not the 2nd or 3rd of March — the same clamp the fiscal year uses.
            $firstOfTarget = $due->setDate($due->year, $month, 1);
            $due = $firstOfTarget->setDay(min($due->day, (int) $firstOfTarget->daysInMonth));
        }

        $day = $outcome['day_of_month'] ?? null;

        if (is_int($day) && $day >= 1 && $day <= 28) {
            // Capped at 28 by `RuleOutcome`, so this day exists in every month and no clamping is needed.
            $due = $due->setDay($day);
        }

        $months = $outcome['offset_months'] ?? null;

        if (is_int($months) && $months !== 0) {
            $due = $due->addMonthsNoOverflow($months);
        }

        // Of the month the count has come to, and before any days: one month and the end of that month
        // is another day than the end of the month and one month.
        if (($outcome['last_day_of_month'] ?? null) === true) {
            $due = $due->endOfMonth()->startOfDay();
        }

        $days = $outcome['offset_days'] ?? null;

        if (is_int($days) && $days !== 0) {
            $due = $due->addDays($days);
        }

        return $due;
    }

    /**
     * The nearest timezone up the jurisdiction chain, or null where none states one.
     *
     * {@see Jurisdiction::lineage()} walks parents with a cycle guard, so a free zone finds its
     * emirate's zone and an emirate finds its country's.
     */
    private function timezoneFor(Jurisdiction $jurisdiction): ?string
    {
        foreach ($jurisdiction->lineage() as $step) {
            $zone = $step->timezone;

            if (is_string($zone) && trim($zone) !== '') {
                return $zone;
            }
        }

        return null;
    }

    /**
     * What a deadline was counted from, read back out of the sentence stored with it.
     *
     * The sentence is the trace and stays as it was written. A reader is told the two things in it
     * that are about the business: what the count began at, and which day that was. A fixed day of the
     * year is counted from nothing, so it names no day.
     *
     * @return array{anchor: array{code: string, en: string, ar: string}, on: ?string}|null
     */
    public static function countedFrom(?string $basis): ?array
    {
        return preg_match('/ from ([a-z_]+) \((\d{4}-\d{2}-\d{2})\), in /', (string) $basis, $found) === 1
            ? ['anchor' => Worded::of('anchor', $found[1]), 'on' => $found[1] === 'fixed_date' ? null : $found[2]]
            : null;
    }

    /**
     * The sentence stored on the obligation beside the date.
     *
     * Read by a person asking why a filing is due when it is, so it names the rule, the version, the
     * anchor and the date the anchor resolved to — the four things that would have to be wrong for
     * the deadline to be wrong.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function basis(
        LegalRuleVersion $version,
        string $key,
        string $anchor,
        CarbonImmutable $from,
        array $outcome,
        string $zone,
        string $daysOff,
    ): string {
        $parts = [];

        foreach (['month_of_year' => 'month', 'day_of_month' => 'day', 'offset_months' => 'months', 'offset_days' => 'days'] as $field => $word) {
            $value = $outcome[$field] ?? null;

            if (is_int($value)) {
                $parts[] = $word.' '.(string) $value;
            }

            if ($field === 'offset_months' && ($outcome['last_day_of_month'] ?? null) === true) {
                $parts[] = 'to the last day of that month';
            }
        }

        return sprintf(
            'Rule %s, version %s (#%d): %s from %s (%s), in %s. %s',
            $key,
            (string) $version->version_label,
            (int) $version->id,
            $parts === [] ? 'the anchor itself, with no offset' : implode(', ', $parts),
            $anchor,
            $from->toDateString(),
            $zone,
            $daysOff,
        );
    }
}
