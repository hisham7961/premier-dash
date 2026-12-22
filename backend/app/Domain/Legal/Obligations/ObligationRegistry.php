<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\SourceRegistry;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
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
 * 1. **A filed obligation is frozen.** Once its lifecycle reaches submitted, accepted, rejected,
 *    remedied or closed, the engine will not touch it — not its applicability, not its deadline, not
 *    its status. §9 requires that obligations "already filed under historical versions" be preserved,
 *    and an engine that refreshed a filed row against today's rule version would rewrite history to
 *    say the filing was made under a law that did not yet exist.
 * 2. **The engine owns the status only while nobody has picked the work up.** Applicability is a
 *    statement about law and facts and is always refreshed; compliance status is a statement about
 *    work, so once the lifecycle leaves `draft` the status belongs to whoever is doing it. A re-run
 *    that reset a reviewer's `under_review` back to `pending` every night would make the status
 *    useless.
 * 3. **An unchanged obligation is not written.** The derived columns are compared before saving, so a
 *    second run reports `unchanged` and leaves `updated_at` alone. That is what makes "scheduled
 *    evaluations are idempotent" checkable rather than asserted.
 *
 * ## Compliant is the one status this class will not set
 *
 * §9: "Compliant requires evidence and applicable approved rule coverage; pending approval is not
 * proof of fulfillment." The evidence half is the database's — a trigger refuses `compliant` on an
 * obligation with no evidence row — and the engine half is here: nothing derived ever sets
 * `compliant`. A machine that read the law and found it applies has established that something is
 * owed, not that it was done.
 */
final class ObligationRegistry
{
    /**
     * The columns a re-run may refresh on an obligation nobody has filed.
     *
     * Written out rather than inferred from the payload, so that adding a column to the table does
     * not silently add it to what a nightly job may overwrite.
     *
     * @var list<string>
     */
    private const REFRESHABLE = [
        'legal_rule_id',
        'recurrence',
        'period_start',
        'period_end',
        'applicability',
        'applicability_reason',
        'determined_rule_version_id',
        'due_on',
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
     * @return array{0: LegalObligation|null, 1: list<string>, 2: string} the row, any problems, and
     *                                                                    what happened to it
     */
    public function deriveOrRefresh(
        array $identity,
        array $derived,
        array $onCreate = [],
        ?array $contribution = null,
    ): array {
        return DB::transaction(function () use ($identity, $derived, $onCreate, $contribution): array {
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

                return [$obligation, [], 'recorded'];
            }

            if (in_array($existing->lifecycle_state, LegalObligation::FILED_STATES, true)) {
                /*
                 * Frozen, and the line is not written either. §9 preserves an obligation filed
                 * under a historical version, and a new contribution would change what the filed
                 * row rests on — which is the same rewriting of history by another door. The caller
                 * reports this as a skip and names the state.
                 */
                return [$existing, ['already_filed:'.$existing->lifecycle_state], 'left_as_filed'];
            }

            if ($contribution !== null) {
                $this->contribute($existing, $contribution);
                $derived = $this->answeredByItsLines($existing, $derived);
            }

            return [$existing, [], $this->refresh($existing, $derived) ? 'refreshed' : 'unchanged'];
        });
    }

    /**
     * What an obligation's own lines come to: the combined answer, the status that answer implies,
     * and the rule whose answer it is.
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
        $derived['compliance_status'] = $answer === 'exempt'
            ? LegalObligation::NOT_APPLICABLE
            : ObligationMerge::statusFor($answer);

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

        return $derived;
    }

    /**
     * Write what changed, and say whether anything did.
     *
     * @param  array<string, mixed>  $derived
     */
    private function refresh(LegalObligation $existing, array $derived): bool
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

        // The status follows the law only while the work has not been picked up. After that it
        // is the reviewer's, and a nightly job that overwrote it would be reporting its own
        // opinion as theirs. The exception is a status the new answer leaves nothing to stand on.
        if (array_key_exists('compliance_status', $derived)
            && ($existing->lifecycle_state === LegalObligation::DRAFT
                || self::cannotStandBeside($existing->compliance_status, (string) $derived['applicability']))
            && ! self::sameValue($existing->compliance_status, $derived['compliance_status'])) {
            $changes['compliance_status'] = $derived['compliance_status'];
        }

        if ($changes === []) {
            return false;
        }

        return $existing->forceFill([...$changes, 'determined_at' => CarbonImmutable::now()])->save();
    }

    /**
     * Whether the database would refuse this status beside this answer.
     *
     * "Not applicable" beside a duty that applies, or "compliant" beside one nobody can answer any
     * more, is not a reviewer's opinion worth keeping: its ground has gone. Keeping it would also
     * throw, and one obligation would stop everything else the entity owes from being worked out.
     */
    private static function cannotStandBeside(string $status, string $answer): bool
    {
        return match ($status) {
            LegalObligation::NOT_APPLICABLE => ! in_array($answer, ['no', 'exempt'], true),
            LegalObligation::COMPLIANT => $answer !== 'yes',
            LegalObligation::UNKNOWN, LegalObligation::UNDER_REVIEW, LegalObligation::PENDING => false,
            default => $answer === 'unknown',
        };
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
    public function endExemptions(LegalObligation $obligation, array $found, array $notFound, CarbonImmutable $asOf): bool
    {
        return DB::transaction(function () use ($obligation, $found, $notFound, $asOf): bool {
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

            $this->refresh($row, $this->answeredByItsLines($row, ['applicability_reason' => $reason]));

            return true;
        });
    }

    /**
     * Record a duty a person took on, which no rule produced.
     *
     * Stands on its provenance and on the document that states its date, as a derived one stands on
     * its rule versions, so both are required here as well as by the table. It applies, because somebody says so
     * who can be asked; it is pending, because recording a duty is not doing it; and the engine
     * never touches it, because the engine finds its rows by a rule and this has none.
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
                'applicability_reason' => ['recorded_by_a_person' => true],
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

            return [$obligation, []];
        });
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
     * was — there is no status this method sets, because "closed" says nothing about whether the
     * duty was performed, and writing `compliant` here would be the unevidenced clean bill §9
     * forbids.
     *
     * @return array{0: LegalObligation|null, 1: list<string>}
     */
    /**
     * Mark an obligation compliant, which only a person acting on evidence may do.
     *
     * §9: compliance "requires evidence and applicable approved rule coverage; pending approval is
     * not proof of fulfillment." Three things have to hold, and each is checked here with a reason
     * rather than left to the database trigger — a 500 from plpgsql tells the caller that something
     * is wrong and nothing about what:
     *
     * - the obligation must actually apply. An `unknown` applicability compliant would be a clean
     *   bill on a duty nobody has established exists;
     * - it must rest on a rule version, which `legal_obligations_compliant_rests_on_a_rule` also
     *   requires;
     * - at least one piece of evidence must exist, which the trigger requires too.
     *
     * The engine never calls this. Nothing derived is ever compliant.
     *
     * @return array{0: bool, 1: list<string>}
     */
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
     * @param  array<string, mixed>  $identity  entity, jurisdiction and obligation key
     * @param  array<string, mixed>  $exemption  the rule, its version, scope, fullness and period
     * @return array{0: LegalObligation|null, 1: list<string>, 2: string}
     */
    public function exempt(array $identity, array $exemption): array
    {
        return DB::transaction(function () use ($identity, $exemption): array {
            $obligation = LegalObligation::query()
                ->where($identity)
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

            if ($obligation->applicability === 'exempt'
                && $obligation->compliance_status === LegalObligation::NOT_APPLICABLE) {
                return [$obligation, [], 'unchanged'];
            }

            // The status follows the law only while nobody has picked the work up, exactly as in
            // `deriveOrRefresh`. A reviewer looking at this obligation keeps their own status; the
            // applicability is a statement about law and facts and is always current.
            $changes = ['applicability' => 'exempt', 'determined_at' => CarbonImmutable::now()];

            if ($obligation->lifecycle_state === LegalObligation::DRAFT) {
                $changes['compliance_status'] = LegalObligation::NOT_APPLICABLE;
            }

            $obligation->forceFill($changes)->save();

            return [$obligation->fresh(), [], 'refreshed'];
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
     * Keyed on obligation, rule and activity, which is the unique index: re-running the engine
     * refreshes the line rather than adding another, and a rule that reads two of the entity's
     * activities keeps one line per activity because each is a separate reason the filing is owed.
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
                'legal_rule_version_id' => $contribution['legal_rule_version_id'],
                'applicability' => $contribution['applicability'],
                'applicability_reason' => $contribution['applicability_reason'] ?? [],
            ],
        );
    }

    /**
     * Write a rule's line on an obligation, replacing the one it wrote before.
     *
     * A rule gives one answer, so it keeps one line. The activity it is credited to can change: the
     * business takes one up or gives one up. Left behind under the old activity, yesterday's answer
     * would stand beside today's and go on deciding what is owed.
     *
     * @template TLine of LegalObligationContribution|LegalObligationException
     *
     * @param  class-string<TLine>  $kind
     * @param  array<string, mixed>  $values
     * @return TLine
     */
    private function oneLinePerRule(
        string $kind,
        LegalObligation $obligation,
        int $ruleId,
        string $activity,
        array $values,
    ): LegalObligationContribution|LegalObligationException {
        $lines = $kind::query()
            ->where('legal_obligation_id', $obligation->id)
            ->where('legal_rule_id', $ruleId)
            ->orderBy('id')
            ->get();

        $line = $lines->firstWhere('activity_code', $activity) ?? $lines->first() ?? new $kind;

        $lines->where('id', '<>', $line->id)->each->delete();

        $line->forceFill([
            'legal_obligation_id' => $obligation->id,
            'legal_rule_id' => $ruleId,
            // Denormalised for the scope, and the composite foreign key refuses a value that
            // disagrees with the obligation's own.
            'legal_entity_id' => $obligation->legal_entity_id,
            'activity_code' => $activity,
            'determined_at' => CarbonImmutable::now(),
            ...$values,
        ])->save();

        return $line;
    }

    public function markCompliant(LegalObligation $obligation, ?User $by = null): array
    {
        if ($obligation->compliance_status === LegalObligation::COMPLIANT) {
            return [false, ['already_compliant']];
        }

        if ($obligation->applicability !== 'yes') {
            // Including `no`: an obligation that does not apply is not met, it is absent, and
            // `not_applicable` is the status that says so.
            return [false, ['compliance_needs_an_applicable_duty:'.(string) $obligation->applicability]];
        }

        // `legal_obligations_compliant_rests_on_a_rule` accepts either a rule version or a manual
        // origin, whose provenance stands in its place — and a manual obligation has no rule version
        // by definition. Requiring one here would have left every hand-recorded obligation
        // permanently non-compliant, with the API stricter than the database it is protecting.
        if ($obligation->determined_rule_version_id === null && $obligation->origin !== LegalObligation::MANUAL) {
            return [false, ['compliance_rests_on_a_rule_version_or_a_stated_provenance']];
        }

        if ($obligation->evidence()->count() === 0) {
            return [false, ['compliance_needs_evidence']];
        }

        $obligation->forceFill([
            'compliance_status' => LegalObligation::COMPLIANT,
            'owner_id' => $obligation->owner_id ?? $by?->id,
        ]);
        $obligation->save();

        return [true, []];
    }

    public function close(LegalObligation $obligation, string $reason, ?User $by = null): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return [null, ['closure_states_no_reason']];
        }

        if ($obligation->lifecycle_state === LegalObligation::CLOSED) {
            return [$obligation, ['already_closed']];
        }

        $obligation->forceFill([
            'lifecycle_state' => LegalObligation::CLOSED,
            'closure_reason' => $reason,
            'owner_id' => $obligation->owner_id ?? $by?->id,
        ]);
        $obligation->save();

        return [$obligation, []];
    }

    /**
     * Attach a piece of evidence to an obligation.
     *
     * The entity id is copied from the obligation rather than taken from the caller: the composite
     * foreign key onto `legal_obligations (id, legal_entity_id)` means a mismatched pair is refused
     * by the database, and copying it means a caller cannot file one entity's receipt against
     * another's obligation even by accident.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalObligationEvidence|null, 1: list<string>}
     */
    public function recordEvidence(LegalObligation $obligation, array $attributes, ?User $by = null): array
    {
        $kind = (string) ($attributes['kind'] ?? '');
        $reference = trim((string) ($attributes['reference'] ?? ''));

        $problems = [];

        if (! in_array($kind, LegalObligationEvidence::KINDS, true)) {
            $problems[] = 'unknown_kind';
        }

        if ($reference === '') {
            $problems[] = 'reference_is_blank';
        }

        $sourceVersionId = $attributes['legal_source_version_id'] ?? null;

        if ($kind === LegalObligationEvidence::SOURCE_VERSION && $sourceVersionId === null) {
            $problems[] = 'source_evidence_cites_no_version';
        }

        if ($sourceVersionId !== null && ! LegalSourceVersion::query()->whereKey($sourceVersionId)->exists()) {
            $problems[] = 'source_version_not_found';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $evidence = new LegalObligationEvidence;
        $evidence->forceFill([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'kind' => $kind,
            'reference' => $reference,
            'description' => $attributes['description'] ?? null,
            'legal_source_version_id' => $sourceVersionId,
            'occurred_on' => $attributes['occurred_on'] ?? null,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);
        $evidence->save();

        return [$evidence, []];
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
