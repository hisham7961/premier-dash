<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Derived\LimitPassage;
use App\Domain\Legal\Derived\LimitPassages;
use App\Domain\Legal\Derived\SoldInto;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\TaxType;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationException;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What a legal entity owes, worked out from the rules in force and the facts on record.
 *
 * This is where {@see RuleEvaluator}'s verdict stops being a simulation. Until
 * now a rule could be evaluated against evidence somebody typed; here it is evaluated against one real
 * entity's recorded facts, and the answer is written down as something that entity owes.
 *
 * ## Three-valued all the way through
 *
 * The evaluator answers `yes`, `no` or `unknown`, and all three are written as themselves. §9:
 * "Use explicit applicability yes/no/unknown and reasons, with no implicit conversion of unknown to
 * not applicable." An obligation whose applicability is unknown is recorded as unknown, with the
 * names of the facts nobody has supplied — it is not left out, and it is not called inapplicable. The
 * database refuses to let it be called compliant either.
 *
 * ## Which rules can owe anything
 *
 * Three kinds describe an act somebody must perform in every period: a filing requirement, a
 * record-keeping duty, a registration threshold. Two more do so each time something happens: a duty
 * that begins with an event, and the renewal of something that ends. The others, such as a rate, an
 * exemption, a due date or a penalty, describe the law's shape and not a duty, and a rate is not
 * something an entity can be compliant or non-compliant with. Those are read by the calculations and
 * by the deadlines.
 *
 * ## No deadline is invented here
 *
 * A filing requirement states a form and a frequency. It does not state when the return is due; a
 * separate `due_date` rule does, and matching the two is work with its own evidence and its own
 * review, which is M3b. Until then an obligation carries its period and no `due_on`, and the
 * database's `legal_obligations_due_date_carries_its_zone` CHECK means nothing can slip a bare date
 * in meanwhile. §9 forbids adjusting a deadline on "a generic holiday assumption"; inventing the
 * deadline itself would be worse.
 *
 * ## Only real law
 *
 * `real()` excludes synthetic packs. A pack marked `test_only` exists to prove the engine works and
 * has no official source behind it, so an obligation derived from one would be exactly the
 * fabrication §1 forbids — and nobody would have fabricated it on purpose.
 */
final class ObligationEngine
{
    /**
     * The rule kinds that can put an entity under a duty.
     *
     * @var list<string>
     */
    public const OBLIGATION_KINDS = [
        RuleOutcome::FILING_REQUIREMENT,
        RuleOutcome::RECORD_KEEPING,
        RuleOutcome::REGISTRATION_THRESHOLD,
    ];

    /**
     * And the kinds that do so each time something happens, with no period of their own: a duty that
     * begins with an event, and the renewal of something that ends.
     *
     * @var list<string>
     */
    public const EVENT_KINDS = [RuleOutcome::EVENT_DUTY, RuleOutcome::RENEWAL_CYCLE];

    /** The longest an obligation key may be, matching the column. */
    public const KEY_LIMIT = 128;

    /** Why the walk in progress was started, written beside every answer it changes. */
    private string $cause = LegalObligationEvaluation::SCHEDULED;

    /** Kept for one walk, so that all it asks of the books rests on one reading of them, and no longer. */
    private DerivedFigures $figures;

    /** The limit was passed and left again, and no approved rule says that this ends the duty to register. */
    public const NOTHING_ENDED_IT = 'nothing_says_that_falling_below_ends_it';

    private LimitPassages $limits;

    public function __construct(
        private readonly ObligationRegistry $registry,
        private readonly LegalEntityContext $context,
        private readonly DeadlineResolver $deadlines,
        private readonly RecordedDealings $records,
        private readonly EntityClock $clock,
        private readonly Happenings $happenings,
    ) {
        $this->readTheBooksAfresh();
    }

    private function readTheBooksAfresh(): void
    {
        $this->figures = DerivedFigures::forARule();
        $this->limits = new LimitPassages($this->figures);
    }

    /**
     * Work out and record what this entity owes as of a date.
     *
     * Safe to call repeatedly: an obligation that already exists and has not changed is reported as
     * unchanged and not written, and what a filed one rests on is left exactly as it was.
     *
     * With no date it is the entity's own today, on the calendar of the place it answers to.
     *
     * @param  string  $cause  one of `LegalObligationEvaluation::CAUSES`, for the history
     * @return array{as_of: string, jurisdiction_ids: list<int>, market_jurisdiction_ids: list<int>,
     *               considered: int, recorded: int,
     *               refreshed: int, unchanged: int, left_as_filed: int, judged_again: int, too_long_ago: int,
     *               declined: list<array{rule: string, jurisdiction_id: int, reason: string}>,
     *               incomplete: list<array{rule: string, jurisdiction_id: int, reason: string, exception: string}>,
     *               complete: bool,
     *               obligations: list<LegalObligation>}
     */
    public function evaluateEntity(
        LegalEntity $entity,
        ?CarbonImmutable $asOf = null,
        string $cause = LegalObligationEvaluation::SCHEDULED,
    ): array {
        $asOf = ($asOf ?? $this->clock->today($entity))->startOfDay();
        $date = $asOf->toDateString();
        $this->cause = $cause;
        $this->readTheBooksAfresh();

        /** @var list<int> $jurisdictionIds */
        $jurisdictionIds = $this->context->runOnly(
            (int) $entity->id,
            static fn (): array => EntityJurisdictions::idsOn($entity, $date),
        );

        /** @var list<Happening> $happened */
        $happened = $this->context->runOnly((int) $entity->id, fn (): array => $this->happenings->of($entity, $asOf));

        /** @var array<int, list<string>> $markets */
        $markets = $this->context->runOnly((int) $entity->id, function () use ($entity, $asOf, $jurisdictionIds, $happened): array {
            $reached = $this->records->reach($entity, $asOf);

            foreach ($this->happenings->reach($happened) as $id => $kinds) {
                $reached[$id] = [...($reached[$id] ?? []), ...$kinds];
            }

            return EntityJurisdictions::dealtWith($entity, $asOf, $jurisdictionIds, $reached);
        });

        // And where its customers are, which nobody has to have written down.
        $sold = $this->context->runOnly((int) $entity->id, fn (): array => $this->placesItSellsInto($entity, $asOf, [...$jurisdictionIds, ...array_keys($markets)], self::OBLIGATION_KINDS));
        $markets += array_fill_keys($sold['places'], [RuleReach::SALES]);

        $summary = [
            'as_of' => $date,
            'jurisdiction_ids' => $jurisdictionIds,
            // Countries this entity is not in and only deals with. Kept apart, because only the
            // rules that ask about dealing there were put to it.
            'market_jurisdiction_ids' => array_keys($markets),
            'considered' => 0,
            'recorded' => 0,
            'refreshed' => 0,
            'unchanged' => 0,
            'left_as_filed' => 0,
            // Duties of other periods, or under rules that no longer speak, whose status moved.
            'judged_again' => 0,
            // Things that happened so long ago that a duty from them belongs to a look back at the
            // records and not to today's list. Counted, so that nothing is left out in silence.
            'too_long_ago' => 0,
            'declined' => [],
            // Rules whose obligation was recorded as unknown because the rule itself could not be
            // evaluated. Kept apart from `declined`, which is about rules that could not produce an
            // obligation at all: a caller fixing a corrupted rule wants exactly this list, and a
            // caller counting what an entity owes must not read it as nothing.
            'incomplete' => [],
            // §15's exceptions: how many approved exemptions were recorded against an obligation
            // this walk. Counted rather than inferred from the obligations, because an exemption
            // that found nothing to exempt is a thing a curator wants to see.
            'exempted' => 0,
            // And the ones an earlier scan recorded that no longer hold.
            'exemptions_ended' => 0,
            // §15's R15.12: obligations closed because a merge superseded the key they were
            // recorded under. Listed rather than counted, because a reader asking why a filing
            // disappeared from their list is asking exactly which row went where.
            'merged' => [],
            'obligations' => [],
        ];

        if ($sold['why'] !== null) {
            $summary['declined'][] = ['rule' => '', 'jurisdiction_id' => (int) $entity->jurisdiction_id, 'reason' => NotWorkedOut::WHERE_IT_SELLS];
        }

        // A nightly scan has no signed-in caller, so the reader's scope would fail closed and the
        // engine would decide that every entity owes nothing, the false clean bill §4 forbids. It is
        // narrowed to the one entity that was handed in and never lifted: a query in here that forgot
        // to name the entity would still read no other's records.
        $this->context->runOnly((int) $entity->id, function () use ($entity, $jurisdictionIds, $markets, $happened, $date, $asOf, &$summary): void {
            $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);
            $cycles = new FilingCycles($entity);

            foreach ([...$jurisdictionIds, ...array_keys($markets)] as $jurisdictionId) {
                if (isset($switchedOff[$jurisdictionId])) {
                    // Nothing new comes from it. What it brought before stays as it is and is judged
                    // below with the rest, and the walk says that this place was passed over.
                    $summary['declined'][] = [
                        'rule' => '',
                        'jurisdiction_id' => $jurisdictionId,
                        'reason' => NotWorkedOut::SWITCHED_OFF,
                    ];

                    continue;
                }

                $jurisdiction = Jurisdiction::query()->find($jurisdictionId);

                if (! $jurisdiction instanceof Jurisdiction) {
                    // The id came from this entity's own establishments and registrations a moment
                    // ago, so this means a jurisdiction was deleted mid-scan. Declined rather than
                    // skipped silently, because the obligations it governs are about to look settled.
                    $summary['declined'][] = [
                        'rule' => '',
                        'jurisdiction_id' => $jurisdictionId,
                        'reason' => 'the_jurisdiction_is_no_longer_on_record',
                    ];

                    continue;
                }

                $through = $markets[$jurisdictionId] ?? null;
                $settled = (new RulesInForce)->governingOn(
                    $jurisdictionId,
                    $date,
                    [...self::OBLIGATION_KINDS, ...self::EVENT_KINDS, RuleOutcome::EXEMPTION],
                    fn (LegalRule $rule, LegalRuleVersion $version): bool => $rule->kind === RuleOutcome::EXEMPTION
                        || RuleReach::reaches($version, $through),
                );

                foreach ($settled['ambiguous'] as $clash) {
                    // Two versions of one rule claim today and neither replaced the other. Which of
                    // them is the law is a question for a curator, so nothing is recorded from
                    // either and the walk says it is not complete.
                    $summary['declined'][] = [
                        'rule' => $clash['rule_key'],
                        'jurisdiction_id' => $jurisdictionId,
                        'reason' => 'two_versions_of_the_rule_claim_the_date',
                    ];
                }

                foreach (self::byPack($settled['governing']) as [$pack, $duties, $exemptions]) {
                    $before = count($summary['obligations']);

                    foreach ($duties as [$rule, $version]) {
                        $summary['considered']++;

                        if (in_array($rule->kind, self::EVENT_KINDS, true)) {
                            $this->considerEvents($entity, $jurisdiction, $pack, $rule, $version, $asOf, $through !== null, $happened, $summary);
                        } else {
                            $this->consider(
                                $entity, $jurisdiction, $pack, $rule, $version, $asOf, $through !== null, $cycles, $summary,
                            );
                        }
                    }

                    /*
                     * §15's exceptions, after this pack's duties and never before them — an
                     * exemption needs the obligation it exempts to exist, and a walk in rule-id
                     * order would otherwise let the answer depend on which rule a curator wrote
                     * first.
                     *
                     * Within the pack, because an obligation's key is `topic:identity` and a
                     * jurisdiction has one pack per topic (`country_packs_one_per_topic`). An
                     * exemption in another pack is about another topic, so it could not name this
                     * obligation even if it tried.
                     */
                    /** @var list<LegalObligation> $asked */
                    $asked = array_slice($summary['obligations'], $before);
                    $keys = array_map(static fn (LegalObligation $row): string => (string) $row->obligation_key, $asked);

                    // An exemption whose own rule is contested today has not stopped holding, so what
                    // an earlier scan recorded of it is left as it stands.
                    $found = array_map(intval(...), array_column($settled['ambiguous'], 'rule_id'));
                    $notFound = [];

                    foreach ($exemptions as [$rule, $version]) {
                        // Where the entity only deals, an exemption from a duty nobody put to it has
                        // nothing to exempt, and saying so would be a complaint about nothing.
                        if ($through !== null && ! in_array($pack->topic.':'.$rule->obligation_identity, $keys, true)) {
                            continue;
                        }

                        $summary['considered']++;

                        $ended = $this->considerExemption($entity, $pack, $rule, $version, $asOf, $asked, $summary);

                        if ($ended === null) {
                            $found[] = (int) $rule->id;
                        } else {
                            $notFound[(int) $rule->id] = $ended;
                        }
                    }

                    // And the other half: an exemption an earlier scan recorded and this one did
                    // not find. Only on the obligations this pack was just asked about: last
                    // quarter's return was exempt last quarter, and stays so.
                    foreach ($asked as $obligation) {
                        if ($this->registry->endExemptions($obligation, $found, $notFound, $asOf, $this->cause)) {
                            $obligation->refresh();
                            $summary['exemptions_ended']++;
                        }
                    }
                }
            }

            // Only on the day itself. A walk for a past date is about that period and must not
            // judge everything else the entity owes as if it were still that day.
            if ($date === $this->clock->today($entity)->toDateString()) {
                $summary['judged_again'] = $this->registry->judgeTheRest(
                    $entity,
                    array_map(static fn (LegalObligation $row): int => (int) $row->id, $summary['obligations']),
                    $date,
                    $this->cause,
                );
            }
        });

        // Stated rather than left to be derived from two list lengths. A caller that wants to know
        // whether this entity's position is fully known is asking one question, and a caller that
        // forgets to ask it reads a partial walk as a complete one.
        $summary['complete'] = $summary['declined'] === [] && $summary['incomplete'] === [];

        return $summary;
    }

    /**
     * One rule version, against one entity, recorded or declined.
     *
     * @param  array<string, mixed>  $summary
     */
    private function consider(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $version,
        CarbonImmutable $asOf,
        bool $onlyDealsThere,
        FilingCycles $cycles,
        array &$summary,
    ): void {
        $jurisdictionId = (int) $jurisdiction->id;
        $key = $this->keyOf($entity, $jurisdictionId, $pack, $rule, $summary);
        $asked = $key === null
            ? null
            : $this->ask($entity, $jurisdiction, $pack, $rule, $version, $key, $asOf, $onlyDealsThere, $cycles, $summary);

        if ($asked === null) {
            return;
        }

        $what = $this->writeDown($asked, $entity, $asOf, $summary);

        // A period nobody had asked for yet is where one can have taken the place of another.
        if ($what === 'recorded' && $rule->kind === RuleOutcome::FILING_REQUIREMENT && $asOf->toDateString() === $this->clock->today($entity)->toDateString()) {
            $this->registry->closeOtherPeriods($entity, $jurisdictionId, $asked->key, $cycles, $asOf);
        }
    }

    /**
     * The places the entity has customers in on a day and whose rules of these kinds ask about that.
     *
     * @param  list<int>  $known  places whose rules are asked whatever it sells
     * @param  list<string>  $kinds
     * @return array{places: list<int>, why: string|null} the places, and why there may be others
     */
    public function placesItSellsInto(LegalEntity $entity, CarbonImmutable $on, array $known, array $kinds): array
    {
        return (new SoldInto($this->figures))->places($entity, $on, $known, $kinds);
    }

    /**
     * What the returns of one place asked of this entity for each period that ended on one day.
     *
     * By the law, the facts and the dealings of that day, and written nowhere. Only returns: a limit
     * and a duty to keep records have no period that ends.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing  the returns and the reliefs in force there on that day
     * @param  list<string>|null  $through  what led there where the entity only deals there, as for {@see RuleReach::reaches()}
     * @param  array<string, mixed>  $summary
     * @return list<AskedDuty>
     */
    public function askedForWhatEndedOn(CarbonImmutable $day, LegalEntity $entity, Jurisdiction $jurisdiction, array $governing, ?array $through, FilingCycles $cycles, array &$summary): array
    {
        $all = [];

        foreach (self::byPack($governing) as [$pack, $duties, $exemptions]) {
            $asked = [];

            foreach ($duties as [$rule, $version]) {
                $key = self::keyFor($pack, $rule);
                $one = $rule->kind === RuleOutcome::FILING_REQUIREMENT && mb_strlen($key) <= self::KEY_LIMIT && RuleReach::reaches($version, $through)
                    ? $this->ask($entity, $jurisdiction, $pack, $rule, $version, $key, $day, $through !== null, $cycles, $summary, onlyWhatEnds: true)
                    : null;

                if ($one !== null) {
                    $asked[] = $one;
                }
            }

            $reliefs = [];

            foreach ($asked === [] ? [] : $exemptions as [$rule, $version]) {
                $about = $pack->topic.':'.trim((string) $rule->obligation_identity);

                if (array_any($asked, static fn (AskedDuty $one): bool => $one->key === $about)) {
                    [$relief] = $this->exemption($entity, $pack, $rule, $version, $day, $summary);
                    $reliefs[$about] = [...($reliefs[$about] ?? []), ...($relief === null ? [] : [$relief])];
                }
            }

            foreach ($asked as $one) {
                $all[] = $one->relievedBy($reliefs[$one->key] ?? []);
            }
        }

        return $all;
    }

    /**
     * Write down what a rule asked for, or refresh what is there.
     *
     * @param  CarbonImmutable  $on  the day it is judged for, which for a period long over is today
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $onCreate  what else is set where it is new
     * @return string what became of it, in the words of {@see ObligationRegistry::deriveOrRefresh()}
     */
    public function writeDown(AskedDuty $asked, LegalEntity $entity, CarbonImmutable $on, array &$summary, ?string $cause = null, array $onCreate = []): string
    {
        $verdict = $asked->verdict;
        $answered = [
            'trace' => $verdict->trace,
            'missing' => $verdict->missing,
            'refused' => $verdict->refused,
            'unused' => $verdict->unused,
            'gaps' => $asked->gaps,
        ];

        [$obligation, $problems, $what] = $this->registry->deriveOrRefresh(
            $asked->identity((int) $entity->id),
            [
                'legal_rule_id' => $asked->rule->id,
                ...$asked->when,
                'applicability' => $verdict->answer,
                'applicability_reason' => [
                    ...$answered,
                    // Why there is no deadline, where there is none. An empty date with no reason
                    // reads as something nobody got round to; §9 asks for the absence to be as
                    // explainable as the date would have been.
                    'deadline' => $asked->deadline->absent,
                    ...$asked->behind,
                ],
                'determined_rule_version_id' => $asked->version->id,
                'compliance_status' => $this->statusFor($verdict->answer),
                ...$asked->deadline->columns(),
            ],
            [
                'topic' => $asked->pack->topic,
                'lifecycle_state' => LegalObligation::DRAFT,
                ...$onCreate,
            ],
            // §15's R15.10: this rule's own line on the merged row — its version, what it answered
            // on its own, and the activity of the entity's it read to get there.
            [
                'legal_rule_id' => $asked->rule->id,
                'legal_rule_version_id' => $asked->version->id,
                'activity_code' => $this->activityRead($asked->version, $asked->evidence),
                'applicability' => $verdict->answer,
                'applicability_reason' => [...$answered, ...$asked->behind],
                ...$asked->read,
            ],
            $on->toDateString(),
            $cause ?? $this->cause,
        );

        if ($problems !== []) {
            $summary['declined'][] = [
                'rule' => $asked->rule->key,
                'jurisdiction_id' => (int) $asked->place->id,
                'reason' => $problems[0],
            ];
        }

        $summary[$what] = ($summary[$what] ?? 0) + 1;

        if ($obligation instanceof LegalObligation) {
            $summary['obligations'][] = $obligation;
        }

        return $what;
    }

    /**
     * Put one rule to one entity for the period that holds a day, or null where it asks nothing.
     *
     * @param  bool  $onlyWhatEnds  null as well where that day is not the last of the period
     * @param  array<string, mixed>  $summary
     */
    private function ask(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $version,
        string $key,
        CarbonImmutable $asOf,
        bool $onlyDealsThere,
        FilingCycles $cycles,
        array &$summary,
        bool $onlyWhatEnds = false,
    ): ?AskedDuty {
        $jurisdictionId = (int) $jurisdiction->id;
        /** @var array<string, mixed> $outcome */
        $outcome = is_array($version->outcome) ? $version->outcome : [];
        $frequency = self::frequencyOf($rule->kind, $outcome);

        if ($frequency === null) {
            $summary['declined'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => $jurisdictionId,
                'reason' => 'the_rule_states_no_period',
            ];

            return null;
        }

        [$period, $whyNone] = $cycles->periodOf($rule, $outcome, $jurisdictionId, $asOf);

        if ($period === null) {
            // A fiscal year for an entity whose fiscal period nobody recorded, a frequency this
            // platform cannot place on a calendar, or a cycle an authority gave with no day to count
            // it from. There is no window to file for, and assuming January would be inventing the
            // date the obligation starts.
            $summary['declined'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => $jurisdictionId,
                'reason' => $whyNone ?? FilingCycles::NO_PERIOD,
            ];

            return null;
        }

        if ($onlyWhatEnds && $period->end?->toDateString() !== $asOf->toDateString()) {
            return null;
        }

        // A duty that turns on a shipment or a presence is asked of each one recorded in its period.
        $ofRecords = RecordedDealings::decide($version)
            ? $this->records->put($version, $entity, $jurisdiction, $period->start, $period->end?->min($asOf) ?? $asOf)
            : null;

        if ($ofRecords === null && $onlyDealsThere && RecordedDealings::decide($version)) {
            // The country was reached by a shipment of another period. It asks nothing about this one.
            return null;
        }

        $declared = is_array($version->inputs) ? $version->inputs : [];
        [$evidence, $gaps, $lacks] = FactEvidence::gather($entity, $declared, $asOf, derived: $this->figures, place: $jurisdiction, in: LimitCurrency::of($version, $asOf));

        $verdict = $ofRecords['verdict'] ?? $this->answer($entity, $rule, $version, $evidence, $jurisdictionId, $summary);

        // One that begins with a registration is asked for no period before it, whatever its conditions say.
        $begun = FirstPeriod::of($rule, $version)?->beside($verdict, $entity, $jurisdiction, $period->start ?? $asOf, $period->end ?? $asOf);
        $verdict = $begun['verdict'] ?? $verdict;

        $gaps = ($ofRecords['gaps'] ?? FactEvidence::outstanding($verdict, $gaps, $evidence)) + ($begun['gaps'] ?? []);
        $doubts = [...$ofRecords['left_open_by'] ?? [], ...$begun['left_open_by'] ?? []];
        $recurrence = ObligationPeriod::recurrenceFor($frequency, $period);

        // A return is dated from its period and a registration from the day its limit was passed. A
        // record-keeping duty runs for a span rather than falling due on a day, and giving it a `due_on`
        // would put a date on screen that no rule ever stated.
        [$deadline, $passed, $keptOpen] = [...match ($rule->kind) {
            RuleOutcome::FILING_REQUIREMENT => [$this->deadlines->resolve($entity, $jurisdiction, $rule, $outcome, $period, $asOf), []],
            RuleOutcome::REGISTRATION_THRESHOLD => $this->lastDayToRegister($entity, $jurisdiction, $rule, $outcome, $verdict, $cycles, $asOf, $period->start),
            default => [Deadline::none(MissingFacts::RUNS_ON), []],
        }, null];

        if ($keptOpen !== null) {
            $verdict = $verdict->keptOpenBecause($keptOpen);
            $doubts[] = $keptOpen;
        }

        $behind = [
            // The day the limit was passed, where the documents show one.
            ...$passed,
            // Which shipments or presences the answer rests on, by row.
            ...($ofRecords === null ? [] : ['records' => $ofRecords['records']]),
            // And which registration its period was read off, where an authority gave one of its own.
            ...($period->cycle === null ? [] : [LegalObligation::PERIOD_GIVEN => $period->cycle->toArray()]),
            // What decided it beside the conditions of the rule, so that the answer can be given again as it was.
            ...($doubts === [] ? [] : [LegalObligation::LEFT_OPEN_BY => $doubts]),
            ...self::lacking($lacks, $gaps),
            ...(isset($begun['not_asked']) ? [LegalObligation::NOT_ASKED => $begun['not_asked']] : []),
        ];

        return new AskedDuty(
            $jurisdiction, $pack, $rule, $version, $key, [$period->key, ''], [
                'recurrence' => ObligationPeriod::recurrenceIsKnown($recurrence) ? $recurrence : 'conditional',
                'period_start' => $period->start?->toDateString(),
                'period_end' => $period->end?->toDateString(),
            ], $asOf, $verdict, $gaps, $deadline, $behind, [
                // Which rows were read, by id, and what they said, sealed. The first is served; the
                // second only ever answers the same question again.
                'facts_read' => FactEvidence::rowsRead($entity, $declared + ($begun['asked'] ?? []), $ofRecords['on'] ?? $asOf, $jurisdiction),
                'inputs' => $ofRecords['read'] ?? $evidence,
            ], $evidence,
        );
    }

    /**
     * What the books lack for what is still open, to be kept with the duty. An answer that stands all the
     * same is not said to be waiting for any of it.
     *
     * @param  array<string, list<array{code: string, day: string|null, count: int|null}>>  $lacks
     * @param  array<string, string>  $gaps
     * @return array<string, mixed>
     */
    private static function lacking(array $lacks, array $gaps): array
    {
        $open = array_intersect_key($lacks, $gaps);

        return $open === [] ? [] : [LegalObligation::BOOKS_LACK => $open];
    }

    /**
     * The last day to register, counted from the day the limit was passed, and that day for whoever reads
     * the duty.
     *
     * It is the oldest passing that no registration followed, with a later one told beside it. An entity
     * that is under the limit now, because something was given back or a sale grew older than the window,
     * was over it then. Where the rule reached it on that day the duty stays open, until a registration, a
     * person or a rule that says so ends it.
     *
     * Nothing is counted for an entity the rule does not reach, nor for one that is registered.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{0: Deadline, 1: array<string, mixed>, 2?: string} the last is why it is open, where today's conditions say no
     */
    private function lastDayToRegister(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        LegalRule $rule,
        array $outcome,
        RuleVerdict $verdict,
        FilingCycles $cycles,
        CarbonImmutable $asOf,
        ?CarbonImmutable $begins,
    ): array {
        $registered = $cycles->registeredFor(TaxType::of($outcome, (string) $rule->key), (int) $jurisdiction->id);

        if ($registered->contains(static fn (LegalEntityRegistration $row): bool => $row->coveredOn($asOf->toDateString()))) {
            return [Deadline::none(MissingFacts::NO_LAST_DAY), []];
        }

        $passed = $this->limits->of($entity, $rule, $asOf);
        $asks = $passed->unanswered($registered, $asOf->toDateString());

        if ($verdict->isNo() && ($asks === null || $asks->endedOn === null || ! $this->reachedOn($asks, $entity, $jurisdiction) || self::isAskedInItsOwnPeriod($asks, $entity, $rule, $begins))) {
            return [Deadline::none(MissingFacts::NO_LAST_DAY), []];
        }

        $day = $asks ?? $passed;

        if ($day->on === null) {
            return [Deadline::none($day->whyNoDay()), []];
        }

        $later = $passed->on?->toDateString();

        return [
            match (true) {
                ! $day->isExact() => Deadline::none($day->whyNoDay()),
                // The one who was registered in between did what the limit asked for at the time. That a
                // registration ended is told where registrations are, and a duty is read by more people.
                $asks === null => Deadline::none('its_registrations_leave_the_first_day_open'),
                default => $this->deadlines->ofPassedLimit($entity, $jurisdiction, $rule, (array) $day->law?->outcome, $day->on),
            },
            ['event' => [
                'code' => $day->isExact() ? Happening::LIMIT_PASSED : Happening::LIMIT_PASSED_BY, 'on' => $day->on->toDateString(),
                ...($later === null || $later === $day->on->toDateString() ? [] : ['again_on' => $later]),
            ]],
            ...($verdict->isNo() ? [self::NOTHING_ENDED_IT] : []),
        ];
    }

    /** Whether the period the limit was passed in has a duty of its own that is about it. */
    private static function isAskedInItsOwnPeriod(LimitPassage $passed, LegalEntity $entity, LegalRule $rule, ?CarbonImmutable $begins): bool
    {
        return $begins !== null && $passed->on?->lessThan($begins) === true && LegalObligation::query()
            ->where('legal_entity_id', $entity->id)->where('legal_rule_id', $rule->id)
            ->whereDate('period_start', '<=', $passed->on->toDateString())->whereDate('period_end', '>=', $passed->on->toDateString())->exists();
    }

    /** Whether the limit was about this entity on the day it passed it, by what is on record of that day. */
    private function reachedOn(LimitPassage $passed, LegalEntity $entity, Jurisdiction $place): bool
    {
        if ($passed->on === null || ! $passed->law instanceof LegalRuleVersion) {
            return false;
        }

        [$evidence] = FactEvidence::gather(
            $entity, (array) $passed->law->inputs, $passed->on, derived: $this->figures, place: $place, in: LimitCurrency::of($passed->law, $passed->on),
        );

        try {
            return ! $passed->law->evaluate($evidence)->isNo();
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * A rule about something that happens, put to each time it did.
     *
     * When the record a duty began with is taken back, the duty is closed with that as the reason.
     *
     * @param  list<Happening>  $happened
     * @param  array<string, mixed>  $summary
     */
    private function considerEvents(
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $today,
        CarbonImmutable $asOf,
        bool $onlyDealsThere,
        array $happened,
        array &$summary,
    ): void {
        $key = $this->keyOf($entity, (int) $jurisdiction->id, $pack, $rule, $summary);

        if ($key === null) {
            return;
        }

        $since = $asOf->subMonths(Happenings::LOOKED_AT_FOR_MONTHS);
        $happened = $rule->kind === RuleOutcome::RENEWAL_CYCLE ? $this->happenings->endings($entity, (array) $today->outcome, $asOf, $since) : $happened;

        foreach ($this->askOfEach($happened, $since, $entity, $jurisdiction, $pack, $rule, $today, $key, $asOf, $onlyDealsThere, $summary) as $asked) {
            $this->writeDown($asked, $entity, $asOf, $summary);
        }

        if ($asOf->toDateString() === $this->clock->today($entity)->toDateString()) {
            $this->registry->closeWhatDidNotHappen($entity, (int) $jurisdiction->id, $key, array_map(static fn (Happening $one): string => $one->identity()[1], $happened));
        }
    }

    /**
     * What the rules of one place about something that happens asked of this entity for what happened
     * between two days that are over.
     *
     * Each by the law of the day it happened, and written nowhere.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing  the rules that spoke there at any time between them, each once
     * @param  list<string>|null  $through  what led there where the entity only deals there, as for {@see RuleReach::reaches()}
     * @param  list<Happening>  $happened  what happened between them
     * @param  array<string, mixed>  $summary
     * @param  bool  $renewedToo  whether a licence that was renewed since is asked about, for whoever compares
     *                            with the records instead of saying what is left to do
     * @return list<AskedDuty>
     */
    public function askedForWhatHappenedBetween(CarbonImmutable $from, CarbonImmutable $to, LegalEntity $entity, Jurisdiction $jurisdiction, array $governing, ?array $through, array $happened, array &$summary, bool $renewedToo = false): array
    {
        $asked = [];
        $after = $to->addDay();
        $within = static fn (Happening $one): bool => ! $one->on->lessThan($from) && ! $one->on->greaterThan($to);

        foreach (self::byPack($governing) as [$pack, $duties]) {
            foreach ($duties as [$rule, $version]) {
                $key = self::keyFor($pack, $rule);

                if (! in_array($rule->kind, self::EVENT_KINDS, true) || mb_strlen($key) > self::KEY_LIMIT || ! RuleReach::reaches($version, $through)) {
                    continue;
                }

                $those = $rule->kind === RuleOutcome::RENEWAL_CYCLE
                    ? array_values(array_filter($this->happenings->endings($entity, (array) $version->outcome, $after, $from, $renewedToo), $within))
                    : $happened;
                $asked = [...$asked, ...$this->askOfEach($those, null, $entity, $jurisdiction, $pack, $rule, $version, $key, $after, $through !== null, $summary)];
            }
        }

        return $asked;
    }

    /**
     * Put one rule to each of these happenings.
     *
     * The version that was the law on the day decides, and not today's: the time allowed runs from
     * then, under what the law said then. One that is still to come is read under today's law, and
     * only once its notice has begun. What had to be done before `$since` is counted and left out,
     * where that is given.
     *
     * @param  list<Happening>  $happened
     * @param  array<string, mixed>  $summary
     * @return list<AskedDuty>
     */
    private function askOfEach(
        array $happened,
        ?CarbonImmutable $since,
        LegalEntity $entity,
        Jurisdiction $jurisdiction,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $today,
        string $key,
        CarbonImmutable $asOf,
        bool $onlyDealsThere,
        array &$summary,
    ): array {
        $jurisdictionId = (int) $jurisdiction->id;
        $isCycle = $rule->kind === RuleOutcome::RENEWAL_CYCLE;
        $asked = [];

        $day = $asOf->toDateString();

        foreach ($happened as $one) {
            if (! $this->happenings->isWithin($one, $jurisdiction, $entity, $onlyDealsThere, ($today->outcome['abroad_too'] ?? false) === true)) {
                continue;
            }

            $isComing = $one->isAnnounced() && $one->on->toDateString() >= $day;
            $on = $isComing ? $asOf : $one->on;
            $settled = $isComing ? ['governing' => [[$rule, $today]], 'ambiguous' => []] : (new RulesInForce)->ofRule($rule, $on->toDateString());
            $version = $settled['governing'][0][1] ?? null;
            $outcome = is_array($version?->outcome) ? $version->outcome : [];

            if ($settled['ambiguous'] !== []) {
                $summary['declined'][] = [
                    'rule' => $rule->key, 'jurisdiction_id' => $jurisdictionId, 'reason' => 'two_versions_of_the_rule_claim_the_date',
                ];
            }

            if (! $version instanceof LegalRuleVersion || ! ($isCycle || self::isAbout($outcome, $one))
                || ($isComing && $one->on->subDays($outcome['notice_days'] ?? LicenceRenewals::AHEAD_DAYS)->toDateString() > $day)) {
                continue;
            }

            $deadline = $isCycle
                ? $this->deadlines->ofRenewal($jurisdiction, $rule, $version, $one->on)
                : $this->deadlines->ofEvent($entity, $jurisdiction, $rule, $outcome, $one, $on);

            if ($since !== null && ($deadline->on ?? $one->on)->toDateString() < $since->toDateString()) {
                $summary['too_long_ago']++;

                continue;
            }

            $declared = is_array($version->inputs) ? $version->inputs : [];
            [$evidence, $gaps, $lacks] = FactEvidence::gather($entity, $declared, $on, derived: $this->figures, place: $jurisdiction, in: LimitCurrency::of($version, $on));
            $verdict = $this->answer($entity, $rule, $version, $evidence, $jurisdictionId, $summary);
            $verdict = $one->doubt === null ? $verdict : $verdict->leftOpenBecause($one->doubt);

            $gaps = FactEvidence::outstanding($verdict, $gaps, $evidence);

            $asked[] = new AskedDuty(
                $jurisdiction, $pack, $rule, $version, $key, $one->identity(), ['recurrence' => 'event_driven'], $one->on,
                $verdict, $gaps, $deadline,
                ['event' => $one->toArray(), ...self::lacking($lacks, $gaps), ...($one->record === null ? [] : ['records' => [[...$one->record, 'answer' => $verdict->answer]]])],
                ['facts_read' => FactEvidence::rowsRead($entity, $declared, $on, $jurisdiction), 'inputs' => $evidence],
                $evidence,
            );
        }

        return $asked;
    }

    /**
     * Whether a version speaks of this. One that names a tax is about registrations for that tax.
     *
     * @param  array<string, mixed>  $outcome
     */
    private static function isAbout(array $outcome, Happening $one): bool
    {
        return ($outcome['on_event'] ?? null) === $one->event
            && (! isset($outcome['tax']) || $one->tax === $outcome['tax'] || ! str_starts_with($one->event, DutyEvent::REGISTRATION));
    }

    /**
     * What a duty this rule asks for is recorded under, or null where it has no usable name.
     *
     * @param  array<string, mixed>  $summary
     */
    private function keyOf(LegalEntity $entity, int $jurisdictionId, CountryPack $pack, LegalRule $rule, array &$summary): ?string
    {
        $key = self::keyFor($pack, $rule);

        /*
         * §15's R15.12, lazily. A rule whose declared identity is not its own key used to produce an
         * obligation under `topic:key`, and that row is now nobody's: the merged obligation under
         * `topic:identity` is what the next scan refreshes, and the old one would sit open for ever
         * as a draft the Control Tower counts.
         *
         * Closed with a reason, not deleted and not re-keyed: §9 provides for closure and requires
         * the status to be reproducible, a deleted row reproduces nothing, and re-keying one would
         * say it had always belonged to the other rule. A filed one is left exactly as it is — it
         * was owed when it was filed.
         *
         * Here rather than where the merge is approved, and per entity rather than across all of
         * them, because this walk is already authorised for this entity. Approving a merge is a
         * decision about rules; it does not come with access to every legal person's obligations.
         */
        if ($key !== $pack->topic.':'.$rule->key) {
            $this->closeSuperseded($entity, $jurisdictionId, $pack->topic.':'.$rule->key, $key, $summary);
        }

        if (mb_strlen($key) > self::KEY_LIMIT) {
            // Refused rather than truncated. Two obligations whose keys were cut to the same string
            // would become one row, and an entity would stop owing something without anybody
            // deciding that it should.
            $summary['declined'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => $jurisdictionId,
                'reason' => 'obligation_key_too_long',
            ];

            return null;
        }

        return $key;
    }

    /**
     * The name a rule's duty goes by: the filing a curator said it asks for, or the rule itself.
     *
     * §15's merge, and the whole of it. A trading-and-cosmetics business files one monthly VAT
     * return, not two — so a pack's general VAT rule and its cosmetics-sector rule reach the same
     * obligation when a curator has said they are the same filing, by giving both the same
     * `obligation_identity`. Two rules merge because a person said so; never because their titles
     * are close or a model scored them alike (§15, §35).
     *
     * A rule that declares nothing is its own identity, which is what every rule meant before this
     * existed, so no obligation already recorded changes key. Whoever adds a duty by hand asks here
     * too, so that it and the one the rule finds are one record.
     */
    public static function keyFor(CountryPack $pack, LegalRule $rule): string
    {
        $identity = is_string($rule->obligation_identity) && $rule->obligation_identity !== ''
            ? $rule->obligation_identity
            : $rule->key;

        return $pack->topic.':'.$identity;
    }

    /**
     * What the rule answers about this entity, or an unknown where the rule itself cannot be run.
     *
     * @param  array<string, mixed>  $evidence
     * @param  array<string, mixed>  $summary
     */
    private function answer(LegalEntity $entity, LegalRule $rule, LegalRuleVersion $version, array $evidence, int $jurisdictionId, array &$summary): RuleVerdict
    {
        /*
         * One corrupted rule makes one obligation unknown. It does not abort the entity's walk.
         *
         * `RuleEvaluator::evaluate()` throws when the stored expression or declarations no longer
         * validate — which means the row was changed outside the registry, and the engine's own
         * docblock calls that corruption rather than an unanswered question. Until this was fixed
         * there was no `catch` anywhere in this file, so that throw unwound `evaluateEntity()`
         * entirely: **every obligation after the corrupted rule, in every jurisdiction, was simply
         * never evaluated** — and because nothing was recorded for them, the entity's obligation
         * list came back shorter and cleaner than the truth. `FactEvidence` already states the
         * standard this did not meet: *"one corrupted input should make one obligation unknown, not
         * abort an entity's whole evaluation."*
         *
         * The obligation is still **recorded**, with `unknown` applicability and a named reason, and
         * not merely declined. A declined rule writes no row, and a row that is not there is an
         * obligation the Control Tower does not count — which is §4's false clean bill reached by
         * omission rather than by a wrong answer. By this point in `consider()` the period has been
         * placed, so a row is constructible; the earlier declines happen before that and have no row
         * to write.
         *
         * The reason recorded is a **fixed key and the exception's class**, never its message. That
         * message names the validation problems, and a future one could quote a value; a stored,
         * served trace is the last place to find out. Same for the log line.
         */
        try {
            return $version->evaluate($evidence);
        } catch (Throwable $corrupted) {
            $summary['incomplete'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => $jurisdictionId,
                'reason' => RuleVerdict::COULD_NOT_BE_EVALUATED,
                'exception' => $corrupted::class,
            ];

            Log::warning('A stored rule could not be evaluated and its obligation is unknown.', [
                'legal_entity_id' => (int) $entity->id,
                'legal_rule_id' => (int) $rule->id,
                'legal_rule_version_id' => (int) $version->id,
                'rule_key' => $rule->key,
                'jurisdiction_id' => $jurisdictionId,
                // The class, never the message: a message that quoted a value would put it in a log.
                'exception' => $corrupted::class,
            ]);

            return RuleVerdict::couldNotBeEvaluated();
        }
    }

    /**
     * Close this entity's obligations under a key a merge has superseded — §15's R15.12.
     *
     * @param  array<string, mixed>  $summary
     */
    private function closeSuperseded(
        LegalEntity $entity,
        int $jurisdictionId,
        string $supersededKey,
        string $mergedKey,
        array &$summary,
    ): void {
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $jurisdictionId)
            ->where('obligation_key', $supersededKey)
            ->whereNotIn('lifecycle_state', [...LegalObligation::FILED_STATES, LegalObligation::CLOSED])
            ->get();

        foreach ($rows as $row) {
            $this->registry->close($row, 'Merged into '.$mergedKey.'.');

            $summary['merged'][] = [
                'from' => $supersededKey,
                'into' => $mergedKey,
                'obligation_id' => (int) $row->id,
            ];
        }
    }

    /**
     * One approved exemption, against the obligation it names — §15's R15.11.
     *
     * An exemption rule declares, in `obligation_identity`, which filing it exempts — the same
     * declaration two rules use to say they ask for the same filing, read the other way round. A
     * rule that declares none exempts nothing in particular and is left to M4's calculations, which
     * is what every exemption rule did before this existed.
     *
     * Three things this will not do:
     *
     * 1. **Delete anything.** R15.11 is explicit, and §9 requires an obligation's status to be
     *    reproducible. The obligation stays and reads `exempt`, with the exception row beside it.
     * 2. **Act on an exemption it could not evaluate.** An `unknown` from an exemption rule is a
     *    rule whose own inputs are missing; treating that as an exemption would be inventing a
     *    permission not to file. Only a `yes` records anything.
     * 3. **Let a partial exemption suppress a filing.** An exemption that lowers a rate leaves a
     *    return to file. `is_full` is recorded as the rule states it and only a full one moves the
     *    applicability.
     *
     * @param  list<LegalObligation>  $asked  the duties its pack was just put to this entity for
     * @param  array<string, mixed>  $summary
     * @return string|null why it does not exempt this entity, or null where it does
     */
    private function considerExemption(
        LegalEntity $entity,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $version,
        CarbonImmutable $asOf,
        array $asked,
        array &$summary,
    ): ?string {
        [$relief, $whyNot, $gaps] = $this->exemption($entity, $pack, $rule, $version, $asOf, $summary);

        if ($relief === null) {
            return $whyNot;
        }

        $key = $pack->topic.':'.trim((string) $rule->obligation_identity);
        // The duties of the period it was asked about. One of an earlier period goes by the same name,
        // and whether it was excused is a matter of what held then.
        $excused = array_filter($asked, static fn (LegalObligation $row): bool => $row->obligation_key === $key);
        $results = $excused === [] ? [['declined', ['no_obligation_answers_to:'.$key]]] : [];

        foreach ($excused as $row) {
            [, $problems, $what] = $this->registry->exempt(
                $row->only(['legal_entity_id', 'jurisdiction_id', 'obligation_key', 'period_key', 'trigger_key']),
                $relief,
                $asOf->toDateString(),
                $this->cause,
            );
            $results[] = [$what, $problems];
        }

        foreach ($results as [$what, $problems]) {
            if ($problems !== []) {
                $summary['declined'][] = [
                    'rule' => $rule->key,
                    'jurisdiction_id' => (int) $pack->jurisdiction_id,
                    'reason' => $problems[0],
                ];
            } elseif ($what !== 'unchanged') {
                $summary['exempted']++;
            }
        }

        // An exemption whose inputs were not all answered still applied, because the expression
        // reached `yes` without them. Reported so a curator can see what it decided on.
        if ($gaps !== [] && array_any($results, static fn (array $one): bool => $one[1] === [])) {
            $summary['incomplete'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => (int) $pack->jurisdiction_id,
                'reason' => 'the_exemption_applied_with_gaps',
                'gaps' => array_keys($gaps),
            ];
        }

        return null;
    }

    /**
     * What a relief excuses this entity from on a day, in the columns an exemption is kept in, or null
     * with why it does not. Nothing is written.
     *
     * @param  array<string, mixed>  $summary
     * @return array{0: array<string, mixed>|null, 1: string|null, 2: array<string, string>} with what it was decided without
     */
    private function exemption(
        LegalEntity $entity,
        CountryPack $pack,
        LegalRule $rule,
        LegalRuleVersion $version,
        CarbonImmutable $asOf,
        array &$summary,
    ): array {
        $identity = is_string($rule->obligation_identity) ? trim($rule->obligation_identity) : '';

        if ($identity === '') {
            $summary['declined'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => (int) $pack->jurisdiction_id,
                'reason' => 'the_exemption_names_no_obligation',
            ];

            return [null, LegalObligationException::NO_LONGER_APPLIES, []];
        }

        /** @var array<string, mixed> $outcome */
        $outcome = is_array($version->outcome) ? $version->outcome : [];
        $scope = trim((string) ($outcome['scope'] ?? ''));

        if ($scope === '') {
            // `RuleOutcome` requires it, so this is a row changed outside the registry. Declined
            // rather than stored blank: the database refuses a blank scope, and an exemption whose
            // own statement of what it covers is empty is not one a reader can check.
            $summary['declined'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => (int) $pack->jurisdiction_id,
                'reason' => 'the_exemption_states_no_scope',
            ];

            return [null, LegalObligationException::CANNOT_BE_CONFIRMED, []];
        }

        [$evidence, $gaps] = FactEvidence::gather($entity, is_array($version->inputs) ? $version->inputs : [], $asOf, place: $version);

        try {
            $verdict = $version->evaluate($evidence);
        } catch (Throwable $corrupted) {
            /*
             * A corrupted exemption records nothing and is reported. It cannot be recorded as an
             * exemption — that would be a permission not to file, invented from a rule nobody can
             * read — and it cannot be ignored either, because the obligation it would have exempted
             * is about to look simply owed.
             */
            $summary['incomplete'][] = [
                'rule' => $rule->key,
                'jurisdiction_id' => (int) $pack->jurisdiction_id,
                'reason' => RuleVerdict::COULD_NOT_BE_EVALUATED,
                'exception' => $corrupted::class,
            ];

            Log::warning('A stored exemption could not be evaluated and was not applied.', [
                'legal_entity_id' => (int) $entity->id,
                'legal_rule_id' => (int) $rule->id,
                'legal_rule_version_id' => (int) $version->id,
                'rule_key' => $rule->key,
                // The class, never the message: a message that quoted a value would put it in a log.
                'exception' => $corrupted::class,
            ]);

            return [null, LegalObligationException::CANNOT_BE_CONFIRMED, []];
        }

        if (! $verdict->isYes()) {
            // Nothing to record, and nothing wrong. Most entities are not exempt from most things,
            // and an exemption that answered `no` has said so rather than failed.
            return [null, $verdict->isNo()
                ? LegalObligationException::NO_LONGER_APPLIES
                : LegalObligationException::CANNOT_BE_CONFIRMED, []];
        }

        return [[
            'legal_rule_id' => $rule->id,
            'legal_rule_version_id' => $version->id,
            'scope' => $scope,
            // Stated by the rule. Absent means partial: `RuleOutcome` has `full` as optional,
            // and a rule that did not say it removes the duty has not said it.
            'is_full' => ($outcome['full'] ?? null) === true,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'activity_code' => $this->activityRead($version, $evidence),
        ], null, FactEvidence::outstanding($verdict, $gaps, $evidence)];
    }

    /**
     * Which activity this rule's line is about — §15's R15.10.
     *
     * The one of the entity's that the rule **names**. A cosmetics importer that also runs a
     * warehouse owes the cosmetics return because of the first, and crediting it to whichever of
     * the two sorts first would send a reader to ask the wrong part of the business.
     *
     * Where the business is not known to do anything the rule names, the line is about the activity
     * asked for all the same: "undecided, for hosting" is a question somebody can answer, and the
     * empty code would say the duty is owed whatever the business does. A rule that asks nothing
     * about activity is the only one that says that.
     *
     * One code, because a rule gives one answer and keeps one line. Where it names several of the
     * entity's activities the line carries the first, and {@see RuleReach} tells a reader the rest.
     *
     * @param  array<string, mixed>  $evidence
     */
    private function activityRead(LegalRuleVersion $version, array $evidence): string
    {
        $inputs = is_array($version->inputs) ? $version->inputs : [];
        $held = [];

        foreach ($inputs as $name => $input) {
            if (! is_array($input) || ! in_array($input['fact_key'] ?? null, RuleReach::ACTIVITY_FACTS, true)) {
                continue;
            }

            $answered = $evidence[$name] ?? null;

            // A set read arrives as `HeldSet::toEvidence()`: members and a completeness claim.
            $members = is_array($answered) ? ($answered['members'] ?? []) : [$answered];

            foreach (is_array($members) ? $members : [] as $member) {
                if (is_string($member) && $member !== '') {
                    $held[] = $member;
                }
            }
        }

        sort($held);

        $named = RuleReach::activities($version);
        $both = array_values(array_intersect($held, $named));

        return mb_substr($both[0] ?? $named[0] ?? $held[0] ?? LegalObligationContribution::NO_ACTIVITY, 0, 64);
    }

    /** The word a row is inserted with, before the judge has looked at what it rests on. */
    private function statusFor(string $answer): string
    {
        // {@see ObligationMerge} owns the mapping, because §15's merge can change the answer after
        // this rule alone has implied a status and the two must not be able to disagree.
        return ObligationMerge::statusFor($answer);
    }

    /**
     * The period word this rule's outcome states, or null where it states none.
     *
     * A filing requirement declares its `frequency`; a registration threshold declares what it is
     * `measured_over`. A record-keeping duty declares neither — it runs continuously — so it is owed
     * once and {@see ObligationPeriod::ONCE} says so.
     *
     * @param  array<string, mixed>  $outcome
     */
    public static function frequencyOf(string $kind, array $outcome): ?string
    {
        $stated = match ($kind) {
            RuleOutcome::FILING_REQUIREMENT => $outcome['frequency'] ?? null,
            RuleOutcome::REGISTRATION_THRESHOLD => $outcome['measured_over'] ?? null,
            RuleOutcome::RECORD_KEEPING => 'since_inception',
            default => null,
        };

        return is_string($stated) && $stated !== '' ? $stated : null;
    }

    /**
     * The governing versions pack by pack, duties apart from exemptions.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<array{0: CountryPack, 1: list<array{0: LegalRule, 1: LegalRuleVersion}>, 2: list<array{0: LegalRule, 1: LegalRuleVersion}>}>
     */
    private static function byPack(array $governing): array
    {
        $packs = [];

        foreach ($governing as [$rule, $version]) {
            $pack = $version->packVersion?->pack;

            if (! $pack instanceof CountryPack) {
                continue;
            }

            $packs[(int) $pack->id] ??= [$pack, [], []];
            $packs[(int) $pack->id][$rule->kind === RuleOutcome::EXEMPTION ? 2 : 1][] = [$rule, $version];
        }

        ksort($packs);

        return array_values($packs);
    }
}
