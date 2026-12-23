<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Status\RuleStanding;
use App\Models\Invoice;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalRule;
use App\Models\LegalSourceVersion;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only thing that writes an obligation or its evidence.
 *
 * Every other class asks this one, for the same reason {@see SourceRegistry} exists:
 * the rules about what an obligation may say are not expressible in a controller, and a second writer
 * is a second place for them to be forgotten. The database holds the rules it can — thirteen CHECKs
 * and a trigger — and this holds the rest.
 *
 * ## What a re-run may and may not change
 *
 * {@see self::deriveOrRefresh} is called by a nightly scan, so it must be safe to call for ever. Three
 * rules make it so:
 *
 * 1. **A filed obligation's determination is frozen.** Once its lifecycle reaches submitted,
 *    accepted, rejected, remedied or closed, the engine will not touch what it rests on — not its
 *    applicability, not its deadline, not its rule version. §9 requires that obligations "already
 *    filed under historical versions" be preserved, and an engine that refreshed a filed row against
 *    today's rule version would rewrite history to say the filing was made under a law that did not
 *    yet exist.
 * 2. **The status is never written here.** It follows from the evidence, the dates and the standing
 *    of the rule, and {@see ObligationJudge} is the one place that says how. A person who disagrees
 *    records an override with a reason and has it approved, and that survives a re-run because it is
 *    a record of its own rather than a word typed over the answer.
 * 3. **An unchanged obligation is not written.** The derived columns are compared before saving, so a
 *    second run reports `unchanged` and leaves `updated_at` alone. That is what makes "scheduled
 *    evaluations are idempotent" checkable rather than asserted.
 *
 * ## Compliant takes a person
 *
 * §9: "Compliant requires evidence and applicable approved rule coverage; pending approval is not
 * proof of fulfillment." A trigger refuses `compliant` on an obligation with no accepted evidence,
 * and nothing derived accepts any. A machine that read the law and found it applies has established
 * that something is owed, not that it was done.
 */
final class ObligationRegistry
{
    /** Why this platform closes a duty itself. {@see LegalObligation::closedBecause()} says it to a reader. */
    public const DID_NOT_HAPPEN = 'The record it began with was replaced or taken back.';

    public const OTHER_PERIODS = 'Its return is asked for in other periods now.';

    public const NOT_ASKED_THEN = 'By the law and the records as they stand now, it was not asked for then.';

    /** Closed by the platform because something else is right now, so that nobody dealt with it. */
    public const GAVE_WAY = [self::DID_NOT_HAPPEN, self::OTHER_PERIODS, self::NOT_ASKED_THEN];

    public function __construct(
        private readonly ObligationJudge $judge,
        private readonly EvidenceRegister $evidence,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The columns a re-run may refresh on an obligation nobody has filed.
     *
     * Written out rather than inferred from the payload, so that adding a column to the table does
     * not silently add it to what a nightly job may overwrite.
     *
     * @var list<string>
     */
    private const REFRESHABLE = [
        // Only ever towards the rule: one somebody added is taken over by the rule that finds it.
        'origin',
        'legal_rule_id',
        'recurrence',
        'period_start',
        'period_end',
        'applicability',
        'applicability_reason',
        'determined_rule_version_id',
        'due_on',
        'due_moved_from',
        'due_timezone',
        'due_basis',
        'due_rule_version_id',
    ];

    /**
     * Record what a rule says this entity owes, or refresh what was recorded before.
     *
     * The five identity columns — entity, jurisdiction, obligation key, period and trigger — are
     * §9's deduplication key, and the unique index over them is what makes this idempotent rather
     * than merely careful.
     *
     * ## When several rules ask for the same thing
     *
     * §15's merge. `$contribution` is this rule's own line — its version, its answer, the activity
     * it read — and when one is given, the obligation's applicability is **not** this rule's answer
     * but the combination of every line recorded against the row, by {@see ObligationMerge}. The
     * line is written and the combination taken inside the same transaction, so the moment where
     * the row says only what the last rule said is never visible to a reader.
     *
     * Without a `$contribution` the method behaves as it always did, which is what a manual
     * obligation needs: nobody's rule produced it, so there is no line to record and no merge to
     * take.
     *
     * @param  array<string, mixed>  $identity  the five identity columns
     * @param  array<string, mixed>  $derived  the columns a re-run may refresh
     * @param  array<string, mixed>  $onCreate  columns set once, at creation
     * @param  array<string, mixed>|null  $contribution  this rule's own line, for a merged obligation
     * @param  string|null  $on  the calendar day it is judged for, the entity's own today when null
     * @param  string  $cause  why this ran, for the history
     * @return array{0: LegalObligation|null, 1: list<string>, 2: string} the row, any problems, and
     *                                                                    what happened to it
     */
    public function deriveOrRefresh(
        array $identity,
        array $derived,
        array $onCreate = [],
        ?array $contribution = null,
        ?string $on = null,
        string $cause = LegalObligationEvaluation::SCHEDULED,
    ): array {
        return DB::transaction(function () use ($identity, $derived, $onCreate, $contribution, $on, $cause): array {
            $existing = LegalObligation::query()
                ->where($identity)
                ->lockForUpdate()
                ->first();

            if (! $existing instanceof LegalObligation) {
                $obligation = new LegalObligation;
                $obligation->forceFill([...$identity, ...$derived, ...$onCreate]);
                $obligation->origin = LegalObligation::DERIVED;
                $obligation->determined_at = CarbonImmutable::now();
                $obligation->save();

                // One rule so far, so the merge cannot change the answer — but the line still has
                // to exist, or the second rule to arrive would merge against nothing and the first
                // rule's provenance would be lost the moment it stopped being the only one.
                if ($contribution !== null) {
                    $this->contribute($obligation, $contribution);
                }

                return [$this->judge->judge($obligation, LegalObligationEvaluation::FIRST, on: $on), [], 'recorded'];
            }

            $isBack = in_array($existing->closure_reason, [self::OTHER_PERIODS, self::NOT_ASKED_THEN], true);

            if ($this->mayNotStayClosed($existing, $contribution)) {
                $this->openAgain($existing);
            }

            if (in_array($existing->lifecycle_state, LegalObligation::FILED_STATES, true)) {
                /*
                 * Frozen, and the line is not written either. §9 preserves an obligation filed
                 * under a historical version, and a new contribution would change what the filed
                 * row rests on — which is the same rewriting of history by another door. The caller
                 * reports this as a skip and names the state.
                 *
                 * What it rests on is frozen; how it stands is not. A return that was submitted
                 * and whose receipt has since been withdrawn no longer has anything showing it was
                 * filed. A closed one is left alone altogether, because nobody is tracking it.
                 */
                $filed = $existing->lifecycle_state === LegalObligation::CLOSED
                    ? $existing
                    : $this->judge->judge($existing, $cause, on: $on);

                return [$filed, ['already_filed:'.$existing->lifecycle_state], 'left_as_filed'];
            }

            if ($contribution !== null) {
                $this->contribute($existing, $contribution);
                $derived = $this->answeredByItsLines($existing, $derived);
            }

            $judged = $this->refresh($existing, $derived, $cause, $on);

            // A period that is asked for again is new to the list, whatever the row was before.
            return [$judged, [], match (true) {
                $isBack => 'recorded',
                $judged->wasChanged() => 'refreshed',
                default => 'unchanged',
            }];
        });
    }

    /**
     * What an obligation's own lines come to: the combined answer and the rule whose answer it is.
     *
     * @param  array<string, mixed>  $derived
     * @return array<string, mixed>
     */
    private function answeredByItsLines(LegalObligation $existing, array $derived): array
    {
        [$answer, $deciding] = ObligationMerge::decide(
            LegalObligationContribution::query()
                ->where('legal_obligation_id', $existing->id)
                ->get(),
        );

        /*
         * §15's exceptions, applied here rather than only where they are written.
         *
         * The duty rule still says the filing is required, and on the next nightly scan it
         * would say so again — so without this the merge would quietly refresh an exempt
         * obligation back to `yes` and the exemption would last exactly until the next run.
         * Deciding it in the one place that writes the applicability also means the order
         * the engine walks rules in cannot change the answer.
         */
        if ($this->standsFullyExempt($existing)) {
            $answer = 'exempt';
        }

        $derived['applicability'] = $answer;

        if ($deciding instanceof LegalObligationContribution) {
            // The row cites the rule whose answer it actually is. An obligation reading
            // `yes` whose cited version answered `no` would be unexplainable.
            $derived['legal_rule_id'] = $deciding->legal_rule_id;
            $derived['determined_rule_version_id'] = $deciding->legal_rule_version_id;

            /*
             * And the reason is that rule's reason — except for why there is no deadline,
             * which is a property of the obligation rather than of anybody's verdict. A
             * record-keeping duty has no date because of what kind of duty it is, and the
             * rule that decided it applies has nothing to say about that.
             *
             * Keeping the caller's value for that one key is also what makes a re-run
             * idempotent: drop it and every scan would find the stored reason and the
             * merged reason differing by exactly this, and report a refresh for ever.
             */
            $reason = is_array($deciding->applicability_reason) ? $deciding->applicability_reason : [];
            $caller = is_array($derived['applicability_reason'] ?? null) ? $derived['applicability_reason'] : [];

            if (array_key_exists('deadline', $caller)) {
                $reason['deadline'] = $caller['deadline'];
            }

            $derived['applicability_reason'] = $reason;
        }

        return $existing->origin === LegalObligation::DERIVED ? $derived : self::besideWhatSomebodySaid($derived);
    }

    /**
     * What the rules' answer makes of a duty somebody put on the register first.
     *
     * A rule that finds it takes it over: from then on it stands on the law, and who added it and on
     * what basis stays beside it. A rule that says otherwise, or cannot tell, does not undo the word
     * of a person who can be asked. The duty applies on that word still, the row says what the rule
     * answered, and which of the two is right is for somebody to settle.
     *
     * @param  array<string, mixed>  $derived
     * @return array<string, mixed>
     */
    private static function besideWhatSomebodySaid(array $derived): array
    {
        if (in_array($derived['applicability'], ['yes', 'exempt'], true)) {
            return ['origin' => LegalObligation::DERIVED] + $derived;
        }

        return [
            'applicability' => 'yes',
            'applicability_reason' => [
                ...(is_array($derived['applicability_reason'] ?? null) ? $derived['applicability_reason'] : []),
                ...LegalObligation::SAID_BY_A_PERSON,
                LegalObligation::RULE_ANSWERED => $derived['applicability'],
            ],
            // No version answered `yes`, and one that did not may not be cited for it.
            'determined_rule_version_id' => null,
        ] + $derived;
    }

    /**
     * Whether a rule has just found a duty that somebody added and then took off the list again, or
     * asks once more for a period that had given way to another.
     *
     * Closing it was a word about their own entry. No rule had found it then, so it may not keep out
     * of sight what one finds now.
     *
     * @param  array<string, mixed>|null  $contribution
     */
    private function mayNotStayClosed(LegalObligation $existing, ?array $contribution): bool
    {
        return $existing->lifecycle_state === LegalObligation::CLOSED && ($existing->closure_reason === self::OTHER_PERIODS
            || (($existing->origin !== LegalObligation::DERIVED || $existing->closure_reason === self::NOT_ASKED_THEN)
                && ($contribution['applicability'] ?? null) === 'yes'));
    }

    private function openAgain(LegalObligation $duty): void
    {
        $duty->forceFill(['lifecycle_state' => LegalObligation::DRAFT, 'closure_reason' => null])->save();

        $this->audit->log(
            'legal.obligation.opened_again',
            $duty,
            ['lifecycle_state' => ['from' => LegalObligation::CLOSED, 'to' => LegalObligation::DRAFT]],
            ['legal_entity_id' => (int) $duty->legal_entity_id, 'because' => 'a_rule_found_it'],
            companyId: ObligationJudge::companyOf($duty),
        );
    }

    /**
     * Write what changed, and have the status worked out from what is written.
     *
     * @param  array<string, mixed>  $derived
     */
    private function refresh(LegalObligation $existing, array $derived, string $cause, ?string $on): LegalObligation
    {
        $changes = [];

        foreach (self::REFRESHABLE as $column) {
            if (! array_key_exists($column, $derived)) {
                continue;
            }

            if (! self::sameValue($existing->getAttribute($column), $derived[$column])) {
                $changes[$column] = $derived[$column];
            }
        }

        if ($changes !== []) {
            $changes['determined_at'] = CarbonImmutable::now();
        }

        return $this->judge->judge($existing, $cause, on: $on, determined: $changes);
    }

    /**
     * End every exemption this scan did not find standing, and put the duty back.
     *
     * An exemption rests on an activity, a rule and a date, and each of them can stop. The row
     * stays and says when it ended and why; what it no longer does is excuse anything.
     *
     * @param  array<int, string>  $notFound  rule id => why this scan did not find its exemption
     * @param  list<int>  $found  the rules whose exemption it did find
     */
    public function endExemptions(
        LegalObligation $obligation,
        array $found,
        array $notFound,
        CarbonImmutable $asOf,
        string $cause = LegalObligationEvaluation::SCHEDULED,
    ): bool {
        return DB::transaction(function () use ($obligation, $found, $notFound, $asOf, $cause): bool {
            $row = LegalObligation::query()->whereKey($obligation->id)->lockForUpdate()->first();

            if (! $row instanceof LegalObligation || in_array($row->lifecycle_state, LegalObligation::FILED_STATES, true)) {
                return false;
            }

            $standing = LegalObligationException::query()
                ->where('legal_obligation_id', $row->id)
                ->whereNull('ended_on')
                ->whereNotIn('legal_rule_id', $found)
                ->get();

            foreach ($standing as $exception) {
                $exception->forceFill([
                    'ended_on' => $asOf->toDateString(),
                    'ended_because' => $notFound[(int) $exception->legal_rule_id] ?? LegalObligationException::RULE_NOT_IN_FORCE,
                ])->save();
            }

            if (! $standing->contains('is_full', true)) {
                return $standing->isNotEmpty();
            }

            $reason = is_array($row->applicability_reason) ? $row->applicability_reason : [];

            $this->refresh(
                $row,
                $this->answeredByItsLines($row, ['applicability_reason' => $reason]),
                $cause,
                $asOf->toDateString(),
            );

            return true;
        });
    }

    /**
     * A duty read off a dated record of the entity itself: a licence that ends on the day somebody wrote.
     *
     * No rule says so and nobody typed the duty, so it stands on the record and names it. It is judged
     * like any other from its first day. Found by its identity, so asking again makes no second one.
     *
     * @param  array<string, mixed>  $identity
     * @param  array<string, mixed>  $duty  its topic, its day, and what it was read off
     */
    public function recordFromARecord(array $identity, array $duty): bool
    {
        return DB::transaction(function () use ($identity, $duty): bool {
            if (LegalObligation::query()->where($identity)->lockForUpdate()->exists()) {
                return false;
            }

            $obligation = new LegalObligation;
            $obligation->forceFill([
                ...$identity,
                ...$duty,
                'recurrence' => 'one_off',
                'origin' => LegalObligation::MANUAL,
                'applicability' => 'yes',
                'compliance_status' => LegalObligation::PENDING,
                'lifecycle_state' => LegalObligation::DRAFT,
                'determined_at' => CarbonImmutable::now(),
            ]);
            $obligation->save();
            $this->judge->judge($obligation, LegalObligationEvaluation::FIRST);

            return true;
        });
    }

    /**
     * Close the open duties of one rule that began with something the record no longer says happened.
     *
     * They stay readable, with why. One that was filed is left as it is: it was owed when it was.
     *
     * @param  list<string>  $happened  what is still on record, by the key a duty was made under
     */
    public function closeWhatDidNotHappen(LegalEntity $entity, int $jurisdictionId, string $key, array $happened): int
    {
        $closed = 0;
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)->where('jurisdiction_id', $jurisdictionId)
            ->where('obligation_key', $key)->where('recurrence', 'event_driven')
            ->whereNotIn('trigger_key', ['', ...$happened])
            ->whereNotIn('lifecycle_state', [...LegalObligation::FILED_STATES, LegalObligation::CLOSED])
            ->get();

        foreach ($rows as $row) {
            [, $problems] = $this->close($row, self::DID_NOT_HAPPEN);
            $closed += $problems === [] ? 1 : 0;
        }

        return $closed;
    }

    /**
     * Close the open returns for periods that have given way to others: an authority gave the
     * registration its own, or the law changed how often it asks.
     *
     * Each is asked about on its own last day, or on today where that has not come, so a month that ended
     * before the change stays a month. One that was filed keeps its period, and so does one with
     * anything on file about it. Where several rules ask for one return, it stays while one of them
     * still asks for it by this period.
     */
    public function closeOtherPeriods(LegalEntity $entity, int $jurisdictionId, string $key, FilingCycles $cycles, CarbonImmutable $today): int
    {
        $closed = 0;
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)->where('jurisdiction_id', $jurisdictionId)
            ->where('obligation_key', $key)->where('trigger_key', '')->where('origin', LegalObligation::DERIVED)
            ->whereNotNull('period_end')
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->whereDoesntHave('evidence')
            ->with('contributions.rule')
            ->orderBy('id')->get();

        foreach ($rows as $row) {
            $day = CarbonImmutable::parse(min($row->period_end->toDateString(), $today->toDateString()));
            $rules = $row->contributions->pluck('rule')->filter();

            if ($rules->isNotEmpty() && $rules->every(static fn (LegalRule $rule): bool => $cycles->hasAnother($rule, $jurisdictionId, $day, (string) $row->period_key))) {
                [, $problems] = $this->close($row, self::OTHER_PERIODS);
                $closed += $problems === [] ? 1 : 0;
            }
        }

        return $closed;
    }

    /**
     * Close what an earlier look back put on the list and the last one, over the same days, did not ask
     * for again.
     *
     * Only where nobody has taken it up. What rests on a rule nothing could be concluded from, or on a
     * place that is switched off, stays as it is: that it was not asked for now says nothing about it.
     *
     * @param  list<int>  $seen  duties the look came to
     * @param  list<int>  $unsettled  rules it could conclude nothing from
     * @param  list<int>  $switchedOff  places it passed over
     */
    public function closeWhatWasNotAskedThen(LegalEntity $entity, CarbonImmutable $from, array $seen, array $unsettled, array $switchedOff): int
    {
        $closed = 0;
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)->whereNotNull('looked_back_on')->untold()
            ->whereNull('owner_id')->where('lifecycle_state', LegalObligation::DRAFT)
            ->whereRaw('coalesce(period_end, due_on) >= ?', [$from->toDateString()])
            ->whereNotIn('id', $seen)
            ->whereNotIn('jurisdiction_id', $switchedOff)
            ->whereDoesntHave('contributions', static fn (Builder $line): Builder => $line->whereIn('legal_rule_id', $unsettled))
            ->orderBy('id')->get();

        foreach ($rows as $row) {
            [, $problems] = $this->close($row, self::NOT_ASKED_THEN);
            $closed += $problems === [] ? 1 : 0;
        }

        return $closed;
    }

    /**
     * Put on the register a duty somebody says the company has.
     *
     * It goes by the same five columns as one a rule finds, so the two are one record: one that is
     * here already is given back and not written again, and one that was added first is what the
     * engine finds when it looks. {@see self::besideWhatSomebodySaid()} says what happens then.
     *
     * The caller has established that the person holds the entity, and what they say has been read.
     *
     * @param  array<string, mixed>  $identity  the five identity columns
     * @param  array<string, mixed>  $duty  its origin, subject, basis, name, period and date
     * @return array{0: LegalObligation, 1: bool} the duty, and whether it was written just now
     */
    public function bring(array $identity, array $duty, User $by): array
    {
        return DB::transaction(function () use ($identity, $duty, $by): array {
            $existing = LegalObligation::query()->where($identity)->lockForUpdate()->first();

            if ($existing instanceof LegalObligation) {
                return [$existing, false];
            }

            $obligation = new LegalObligation;
            $obligation->forceFill([
                ...$identity,
                ...$duty,
                'applicability' => 'yes',
                'applicability_reason' => [...LegalObligation::SAID_BY_A_PERSON, ...($duty['applicability_reason'] ?? [])],
                'compliance_status' => LegalObligation::PENDING,
                'lifecycle_state' => LegalObligation::DRAFT,
                'determined_at' => CarbonImmutable::now(),
                'owner_id' => $by->id,
                'recorded_by' => $by->id,
            ]);
            $obligation->save();

            return [$this->judge->judge($obligation, LegalObligationEvaluation::FIRST, $by), true];
        });
    }

    /**
     * Record a duty a person took on, which no rule produced.
     *
     * Stands on its provenance and on the document that states its date, as a derived one stands on
     * its rule versions, so both are required here as well as by the table. It applies, because somebody says so
     * who can be asked; how it stands is judged like any other, because recording a duty is not
     * doing it; and the engine never touches it, because the engine finds its rows by a rule and
     * this has none.
     *
     * The caller has established that the person holds the entity. Everything that calls this starts
     * from a record of that entity, read through the scope.
     *
     * @param  array<string, mixed>  $duty  the identity columns, the date and the provenance
     * @return array{0: LegalObligation|null, 1: list<string>}
     */
    public function recordManual(array $duty, User $by): array
    {
        $problems = [];

        foreach (['obligation_key', 'topic', 'manual_provenance', 'due_on', 'due_timezone', 'due_document_id'] as $required) {
            if (trim((string) ($duty[$required] ?? '')) === '') {
                $problems[] = 'required:'.$required;
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $identity = [
            'legal_entity_id' => (int) $duty['legal_entity_id'],
            'jurisdiction_id' => (int) $duty['jurisdiction_id'],
            'obligation_key' => (string) $duty['obligation_key'],
            'period_key' => 'once',
            'trigger_key' => (string) ($duty['trigger_key'] ?? ''),
        ];

        return DB::transaction(function () use ($identity, $duty, $by): array {
            if (LegalObligation::query()->where($identity)->lockForUpdate()->exists()) {
                return [null, ['already_recorded:obligation']];
            }

            $obligation = new LegalObligation;
            $obligation->forceFill([
                ...$identity,
                'topic' => (string) $duty['topic'],
                'recurrence' => 'one_off',
                'origin' => LegalObligation::MANUAL,
                'manual_provenance' => trim((string) $duty['manual_provenance']),
                'applicability' => 'yes',
                'applicability_reason' => LegalObligation::SAID_BY_A_PERSON,
                'compliance_status' => LegalObligation::PENDING,
                'lifecycle_state' => LegalObligation::DRAFT,
                'determined_at' => CarbonImmutable::now(),
                'due_on' => (string) $duty['due_on'],
                'due_timezone' => (string) $duty['due_timezone'],
                'due_basis' => $duty['due_basis'] ?? null,
                'due_document_id' => (int) $duty['due_document_id'],
                'owner_id' => $by->id,
                'recorded_by' => $by->id,
            ]);
            $obligation->save();

            return [$this->judge->judge($obligation, LegalObligationEvaluation::FIRST, $by), []];
        });
    }

    /**
     * Judge again every duty of an entity that a walk did not come to.
     *
     * A walk asks what is owed for the period today falls in, by the rules in force today. Last
     * month's return is not among those, nor is a duty whose rule was taken back, and their dates
     * pass and their evidence expires all the same.
     *
     * One of an earlier period that nothing is recorded about has no date left to pass, and is judged
     * again when somebody takes it up or puts evidence to it.
     *
     * @param  list<int>  $seen
     * @return int how many of them read differently now
     */
    public function judgeTheRest(LegalEntity $entity, array $seen, string $on, string $cause): int
    {
        $moved = 0;

        LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            ->whereNotIn('id', $seen)
            ->where(static fn (Builder $one): Builder => $one->exceptUntold()->orWhereNotNull('owner_id')->orWhere('lifecycle_state', '!=', LegalObligation::DRAFT))
            ->chunkById(200, function (Collection $duties) use (&$moved, $on, $cause): void {
                foreach ($duties as $duty) {
                    $moved += $this->judge->judge($duty, $cause, on: $on)->wasChanged() ? 1 : 0;
                }
            });

        return $moved;
    }

    /**
     * Record an approved exemption against the obligation it names — §15's R15.11.
     *
     * The obligation is looked up rather than created: an exemption from a filing nothing requires
     * is not an obligation, and writing one so that there is something to exempt would put a duty
     * on screen that no rule asked for.
     *
     * A **full** exemption moves the applicability to `exempt` and the status to `not_applicable`.
     * Deliberately not to `no`: `no` means the law does not reach this entity, `exempt` means it
     * does and then lets it go, and an auditor asks about the second. A **partial** one is recorded
     * and changes nothing — an exemption that lowers a rate still leaves a return to file.
     *
     * The row is never deleted and the obligation never is either. R15.11 says so outright, and §9
     * requires the status to be reproducible from what is stored.
     *
     * @param  array<string, mixed>  $identity  entity, jurisdiction and obligation key, with the period and what set it off
     * @param  array<string, mixed>  $exemption  the rule, its version, scope, fullness and period
     * @return array{0: LegalObligation|null, 1: list<string>, 2: string}
     */
    public function exempt(
        array $identity,
        array $exemption,
        ?string $on = null,
        string $cause = LegalObligationEvaluation::SCHEDULED,
    ): array {
        return DB::transaction(function () use ($identity, $exemption, $on, $cause): array {
            $obligation = LegalObligation::query()
                ->where($identity)
                // Of several periods of one duty, the latest: an older one was excused by what held then.
                ->orderByDesc('period_start')->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $obligation instanceof LegalObligation) {
                // Reported, not invented. A curator who wrote an exemption against an identity no
                // rule produces has made a typo, and the honest answer is to say which.
                return [null, ['no_obligation_answers_to:'.($identity['obligation_key'] ?? '')], 'declined'];
            }

            if (in_array($obligation->lifecycle_state, LegalObligation::FILED_STATES, true)) {
                /*
                 * A return that has been filed was owed when it was filed. An exemption arriving
                 * afterwards does not unfile it, and rewriting the row would say the filing had
                 * never been due — §9's preserved history, broken from the other direction.
                 */
                return [$obligation, ['already_filed:'.$obligation->lifecycle_state], 'left_as_filed'];
            }

            $row = $this->oneLinePerRule(
                LegalObligationException::class,
                $obligation,
                (int) $exemption['legal_rule_id'],
                $exemption['activity_code'] ?? LegalObligationException::NO_ACTIVITY,
                [
                    'legal_rule_version_id' => $exemption['legal_rule_version_id'],
                    'scope' => $exemption['scope'],
                    'is_full' => $exemption['is_full'],
                    'effective_from' => $exemption['effective_from'],
                    'effective_to' => $exemption['effective_to'],
                    // It holds again, whatever ended it before.
                    'ended_on' => null,
                    'ended_because' => null,
                ],
            );

            if (! $row->is_full) {
                // Recorded, and the duty stays exactly where it was. Nothing anywhere lets a
                // partial exemption suppress a filing.
                return [$obligation->fresh(), [], $row->wasRecentlyCreated ? 'recorded' : 'unchanged'];
            }

            $judged = $this->judge->judge(
                $obligation,
                $cause,
                on: $on,
                determined: $obligation->applicability === 'exempt'
                    ? []
                    : ['applicability' => 'exempt', 'determined_at' => CarbonImmutable::now()],
            );

            return [$judged, [], $judged->wasChanged() ? 'refreshed' : 'unchanged'];
        });
    }

    /**
     * Whether a full exemption stands against this obligation — §15's R15.11.
     *
     * Asked of the database rather than of a column, because the trigger
     * `legal_obligations_exempt_rests_on_an_exception` asks the same question and the two must not
     * be able to disagree: a cached flag that said yes where the trigger said no would turn every
     * refresh of that obligation into a 500.
     */
    private function standsFullyExempt(LegalObligation $obligation): bool
    {
        return LegalObligationException::query()
            ->where('legal_obligation_id', $obligation->id)
            ->where('is_full', true)
            ->whereNull('ended_on')
            ->exists();
    }

    /**
     * Write or refresh one rule's line against an obligation — §15's R15.10.
     *
     * @param  array<string, mixed>  $contribution
     */
    private function contribute(LegalObligation $obligation, array $contribution): void
    {
        $this->oneLinePerRule(
            LegalObligationContribution::class,
            $obligation,
            (int) $contribution['legal_rule_id'],
            $contribution['activity_code'] ?? LegalObligationContribution::NO_ACTIVITY,
            [
                'legal_rule_version_id' => (int) $contribution['legal_rule_version_id'],
                'applicability' => $contribution['applicability'],
                'applicability_reason' => $contribution['applicability_reason'] ?? [],
                'facts_read' => $contribution['facts_read'] ?? [],
            ],
            $contribution['inputs'] ?? null,
        );
    }

    /**
     * Write a rule's line on an obligation, replacing the one it wrote before.
     *
     * A rule gives one answer, so it keeps one line. The activity it is credited to can change: the
     * business takes one up or gives one up. Left behind under the old activity, yesterday's answer
     * would stand beside today's and go on deciding what is owed.
     *
     * A line that says what it said before is not written, so `determined_at` is when it last
     * changed rather than when a schedule last looked.
     *
     * @template TLine of LegalObligationContribution|LegalObligationException
     *
     * @param  class-string<TLine>  $kind
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>|null  $read  what the rule read, kept sealed beside its answer
     * @return TLine
     */
    private function oneLinePerRule(
        string $kind,
        LegalObligation $obligation,
        int $ruleId,
        string $activity,
        array $values,
        ?array $read = null,
    ): LegalObligationContribution|LegalObligationException {
        $lines = $kind::query()
            ->where('legal_obligation_id', $obligation->id)
            ->where('legal_rule_id', $ruleId)
            ->orderBy('id')
            ->get();

        $line = $lines->firstWhere('activity_code', $activity) ?? $lines->first() ?? new $kind;

        $lines->where('id', '<>', $line->id)->each->delete();

        // Sealed text differs every time it is made, so what is inside is compared and not the seal.
        if ($line instanceof LegalObligationContribution
            && ! self::sameValue(ObligationJudge::open($line->inputs_sealed), $read)) {
            $values['inputs_sealed'] = $read === null ? null : ObligationJudge::close($read);
        }

        $line->forceFill([
            'legal_obligation_id' => $obligation->id,
            'legal_rule_id' => $ruleId,
            // Denormalised for the scope, and the composite foreign key refuses a value that
            // disagrees with the obligation's own.
            'legal_entity_id' => $obligation->legal_entity_id,
            'activity_code' => $activity,
        ]);

        $changed = array_filter(
            $values,
            static fn (mixed $value, string $column): bool => ! self::sameValue($line->getAttribute($column), $value),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($line->exists && ! $line->isDirty() && $changed === []) {
            return $line;
        }

        $line->forceFill([...$changed, 'determined_at' => CarbonImmutable::now()])->save();

        return $line;
    }

    /**
     * Put on record that something may be about to happen, or that it no longer may.
     *
     * @param  string|null  $indication  one of `LegalObligation::INDICATIONS`, or null to clear it
     */
    public function indicate(LegalObligation $obligation, ?string $indication, ?string $for = null): LegalObligation
    {
        return $this->judge->judge($obligation, LegalObligationEvaluation::SCHEDULED, determined: [
            'indication' => $indication,
            'indicated_for' => $indication === null ? null : $for,
        ]);
    }

    /**
     * Mark an obligation compliant, which only a person acting on evidence may do.
     *
     * It is not a status somebody sets: it accepts the evidence, and compliant is what follows.
     * What would stop it from following is checked first and named, because a refusal from the
     * database tells the caller that something is wrong and nothing about what:
     *
     * - the obligation must actually apply. An `unknown` applicability compliant would be a clean
     *   bill on a duty nobody has established exists;
     * - it must rest on a rule version, or on a stated provenance where it was recorded by hand;
     * - that rule version must be approved and cover the period;
     * - there must be evidence that it was met.
     *
     * The engine never calls this. Nothing derived is ever compliant.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function markCompliant(
        LegalObligation $obligation,
        ?User $by = null,
        ?LegalObligationEvidence $evidence = null,
    ): array {
        if ($obligation->compliance_status === LegalObligation::COMPLIANT) {
            return [false, ['already_compliant']];
        }

        if ($obligation->applicability !== 'yes') {
            // Including `no`: an obligation that does not apply is not met, it is absent, and
            // `not_applicable` is the status that says so.
            return [false, ['compliance_needs_an_applicable_duty:'.(string) $obligation->applicability]];
        }

        $standing = RuleStanding::of($obligation, $obligation->determinedByVersion);

        if ($standing === RuleStanding::NAMES_NO_RULE) {
            return [false, ['compliance_rests_on_a_rule_version_or_a_stated_provenance']];
        }

        if (! in_array($standing, RuleStanding::SUPPORTS, true)) {
            return [false, ['compliance_needs_an_approved_rule:'.$standing]];
        }

        $evidence ??= $obligation->evidence()
            ->where('review_state', LegalObligationEvidence::AWAITING)
            ->where('shows', LegalObligationEvidence::FULFILMENT)
            ->latest('id')
            ->first();

        if (! $evidence instanceof LegalObligationEvidence || $evidence->shows !== LegalObligationEvidence::FULFILMENT) {
            return [false, ['compliance_needs_evidence']];
        }

        if (! $by instanceof User) {
            return [false, ['compliance_needs_a_person']];
        }

        [$accepted, $problems] = $this->evidence->accept($evidence, $by);

        if (! $accepted instanceof LegalObligationEvidence) {
            return [false, $problems];
        }

        $row = LegalObligation::query()->whereKey($obligation->id)->first();

        if ($row?->compliance_status !== LegalObligation::COMPLIANT) {
            // Accepted, and something stronger stands against it: a later notice, or an override.
            return [false, ['compliance_did_not_follow:'.(string) $row?->status_because]];
        }

        if ($row->owner_id === null) {
            $row->forceFill(['owner_id' => $by->id])->save();
        }

        return [true, []];
    }

    /**
     * Close an obligation, with the reason it is being closed.
     *
     * §9 asks for "reasons for closure", and the database holds that to its word:
     * `legal_obligations_closure_states_its_reason` refuses a closed obligation whose reason is
     * blank. So this is the only way to close one, and a caller with nothing to say cannot.
     *
     * Closing is not the same as discharging. A closed obligation may have been met, withdrawn,
     * superseded or decided never to have applied, and the compliance status is left exactly as it
     * was: "closed" says nothing about whether the duty was performed, and writing `compliant` here
     * would be the unevidenced clean bill §9 forbids.
     *
     * @return array{0: LegalObligation|null, 1: list<string>}
     */
    public function close(LegalObligation $obligation, string $reason, ?User $by = null): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return [null, ['closure_states_no_reason']];
        }

        if ($obligation->lifecycle_state === LegalObligation::CLOSED) {
            return [$obligation, ['already_closed']];
        }

        return DB::transaction(function () use ($obligation, $reason, $by): array {
            $before = (string) $obligation->lifecycle_state;

            $obligation->forceFill([
                'lifecycle_state' => LegalObligation::CLOSED,
                'closure_reason' => $reason,
                'owner_id' => $obligation->owner_id ?? $by?->id,
            ]);
            $obligation->save();

            $this->audit->log(
                'legal.obligation_closed',
                $obligation,
                ['lifecycle_state' => ['from' => $before, 'to' => LegalObligation::CLOSED]],
                [
                    'reason' => $reason,
                    'compliance_status' => $obligation->compliance_status,
                    'legal_entity_id' => (int) $obligation->legal_entity_id,
                ],
                $by,
                ObligationJudge::companyOf($obligation),
            );

            return [$obligation, []];
        });
    }

    /**
     * Attach a piece of evidence to an obligation. It proves nothing until somebody accepts it.
     *
     * The entity id is copied from the obligation rather than taken from the caller: the composite
     * foreign key onto `legal_obligations (id, legal_entity_id)` means a mismatched pair is refused
     * by the database, and copying it means a caller cannot file one entity's receipt against
     * another's obligation even by accident. A document is looked up under the same entity for the
     * same reason, and its digest is copied so that a file replaced later can be told from the one
     * somebody read.
     *
     * An entry of the books is taken as the entry and never as a number, because which books belong to
     * this entity and to whoever is asking is settled where it is looked up ({@see DutyTransactions::find()}).
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalObligationEvidence|null, 1: list<string>}
     */
    public function recordEvidence(LegalObligation $obligation, array $attributes, ?User $by = null, Payment|Invoice|null $entry = null): array
    {
        $kind = (string) ($attributes['kind'] ?? '');
        $reference = trim((string) ($attributes['reference'] ?? ''));
        $provenance = (string) ($attributes['provenance'] ?? LegalObligationEvidence::ASSERTED);
        $shows = (string) ($attributes['shows'] ?? LegalObligationEvidence::FULFILMENT);
        $sourceVersionId = $attributes['legal_source_version_id'] ?? null;

        $problems = [];

        if (! in_array($kind, LegalObligationEvidence::KINDS, true)) {
            $problems[] = 'unknown_kind';
        }

        if ($reference === '') {
            $problems[] = 'reference_is_blank';
        }

        if (! in_array($provenance, LegalObligationEvidence::PROVENANCES, true)) {
            $problems[] = 'unknown_provenance';
        }

        if (! in_array($shows, LegalObligationEvidence::SHOWS, true)) {
            $problems[] = 'unknown_meaning';
        }

        if ($kind === LegalObligationEvidence::SOURCE_VERSION && $sourceVersionId === null) {
            $problems[] = 'source_evidence_cites_no_version';
        }

        if ($sourceVersionId !== null && ! LegalSourceVersion::query()->whereKey($sourceVersionId)->exists()) {
            $problems[] = 'source_version_not_found';
        }

        if ($entry !== null && $kind !== LegalObligationEvidence::TRANSACTION) {
            $problems[] = 'only_a_transaction_names_an_entry';
        }

        $occurred = $attributes['occurred_on'] ?? null;
        $until = $attributes['valid_until'] ?? null;

        if ($until !== null && $occurred !== null && (string) $until < (string) $occurred) {
            $problems[] = 'it_ends_before_it_starts';
        }

        [$document, $digest, $aboutTheFile] = $this->documentBehind($obligation, $attributes['legal_document_id'] ?? null);
        [$replaces, $aboutTheEarlier] = $this->versionReplaced($obligation, $attributes['replaces_id'] ?? null);

        $problems = [...$problems, ...$aboutTheFile, ...$aboutTheEarlier];

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use (
            $obligation, $attributes, $by, $kind, $reference, $provenance, $shows,
            $sourceVersionId, $occurred, $until, $document, $digest, $replaces, $entry,
        ): array {
            $evidence = new LegalObligationEvidence;
            $evidence->forceFill([
                'legal_obligation_id' => $obligation->id,
                'legal_entity_id' => $obligation->legal_entity_id,
                'kind' => $kind,
                'reference' => $reference,
                'description' => $attributes['description'] ?? null,
                'provenance' => $provenance,
                'shows' => $shows,
                'legal_source_version_id' => $sourceVersionId,
                'legal_document_id' => $document?->id,
                'payment_id' => $entry instanceof Payment ? $entry->id : null,
                'invoice_id' => $entry instanceof Invoice ? $entry->id : null,
                'sha256' => $digest,
                'occurred_on' => $occurred,
                'valid_until' => $until,
                'version' => $replaces instanceof LegalObligationEvidence ? $replaces->version + 1 : 1,
                'replaces_id' => $replaces?->id,
                'review_state' => LegalObligationEvidence::AWAITING,
                'recorded_at' => CarbonImmutable::now(),
                'recorded_by' => $by?->id,
            ]);
            $evidence->save();

            $this->judge->judge($obligation, LegalObligationEvaluation::EVIDENCE, $by);

            return [$evidence, []];
        });
    }

    /**
     * The document this evidence is, and the digest of its file as it stands now.
     *
     * @return array{0: ?LegalDocument, 1: ?string, 2: list<string>}
     */
    private function documentBehind(LegalObligation $obligation, mixed $id): array
    {
        if ($id === null) {
            return [null, null, []];
        }

        $document = LegalDocument::query()
            ->with('attachment')
            ->where('legal_entity_id', $obligation->legal_entity_id)
            ->whereKey((int) $id)
            ->first();

        if (! $document instanceof LegalDocument) {
            return [null, null, ['document_not_found']];
        }

        $digest = EvidenceStanding::digestOf($document);

        return $digest === null
            ? [null, null, ['the_document_has_no_file_any_more']]
            : [$document, $digest, []];
    }

    /**
     * The version a new one corrects. Only the newest may be corrected, so a history has one line.
     *
     * @return array{0: ?LegalObligationEvidence, 1: list<string>}
     */
    private function versionReplaced(LegalObligation $obligation, mixed $id): array
    {
        if ($id === null) {
            return [null, []];
        }

        $earlier = $obligation->evidence()->whereKey((int) $id)->first();

        if (! $earlier instanceof LegalObligationEvidence) {
            return [null, ['the_version_it_replaces_was_not_found']];
        }

        $superseded = $obligation->evidence()
            ->where('replaces_id', $earlier->id)
            ->whereNotIn('review_state', [LegalObligationEvidence::REJECTED, LegalObligationEvidence::WITHDRAWN])
            ->exists();

        return $superseded ? [null, ['a_later_version_already_replaces_it']] : [$earlier, []];
    }

    /**
     * Whether a stored value and a fresh one say the same thing.
     *
     * Two kinds of false difference have to be absorbed here, and either would otherwise make every
     * nightly run rewrite every obligation — leaving `updated_at` and `determined_at` meaning
     * nothing, and M3's "scheduled evaluations are idempotent" quietly false.
     *
     * **Dates.** They come back from the database as Carbon instances and go in as strings, and
     * `===` on those is false however equal the dates are.
     *
     * **`jsonb` key order.** PostgreSQL's `jsonb` does not preserve the order keys were written in —
     * it stores them sorted — so `applicability_reason` comes back rearranged and `json_encode()` of
     * the two differs on identical data. That was not foreseen: the first run of
     * `running_the_engine_again_changes_nothing` reported one refresh per run and named this column.
     * So both sides are canonicalised first — recursively, because the trace is nested, and with
     * `ksort` rather than `sort` so that a list (a branch's children, the names of the missing
     * inputs) keeps the order it was built in, that order being part of what it says.
     */
    private static function sameValue(mixed $stored, mixed $fresh): bool
    {
        if ($stored instanceof \DateTimeInterface || $fresh instanceof \DateTimeInterface) {
            if ($stored === null || $fresh === null) {
                return false;
            }

            return CarbonImmutable::parse($stored)->toDateTimeString()
                === CarbonImmutable::parse($fresh)->toDateTimeString();
        }

        if (is_array($stored) || is_array($fresh)) {
            return json_encode(self::canonical($stored)) === json_encode(self::canonical($fresh));
        }

        return $stored === $fresh;
    }

    /** The same structure with every array's keys in a settled order. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $canonical = [];

        foreach ($value as $key => $item) {
            $canonical[$key] = self::canonical($item);
        }

        ksort($canonical);

        return $canonical;
    }
}
