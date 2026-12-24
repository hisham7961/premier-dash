<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;

/**
 * "Which obligations are upcoming and which are overdue?" — read off the engine's own rows.
 *
 * §27's R27.8 asks for each obligation instance with its due date, status, governing rule version
 * and the evidence that would close it, *"for the legal entities in scope only"*, and for the one
 * negative that makes the answer worth having: *"an obligation whose applicability could not be
 * evaluated is reported as unknown rather than omitted or marked satisfied."*
 *
 * ## Three buckets, and the third is the one that matters
 *
 * `overdue`, `upcoming` and `undecided`. A reader shown the first two and not the third has been
 * shown a shorter list and told it is the whole list, which is the precise failure §33's M3
 * acceptance forbids — *"fake compliant statuses"* arrived at by omission rather than by
 * assertion. `LegalObligation::STATUSES_WITHOUT_AN_ANSWER` already names the three statuses that
 * belong in the third bucket (`unknown`, `under_review`, `pending`), so there is no second
 * opinion about what counts as undecided.
 *
 * An obligation with no `due_on` is in `undecided` too, not dropped. A duty whose deadline this
 * platform could not resolve is still a duty, and `DeadlineResolver` leaving the date null is a
 * fact about this platform's research, not about the law.
 *
 * ## Why this does no arithmetic
 *
 * `ObligationEngine::evaluateEntity()` decided applicability, `DeadlineResolver` decided the date
 * and `ObligationRegistry` wrote both down with the rule version that governed them. This reading
 * compares `due_on` to a date and sorts. Anything more would be a second engine, and the rule the
 * house keeps is that the assistant and the module can never report different numbers because
 * there is only one place the number comes from.
 */
final class ObligationReading
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly RulesInForce $rules,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * @return array{as_of: string, horizon_days: int, overdue: list<array<string, mixed>>,
     *               upcoming: list<array<string, mixed>>, undecided: list<array<string, mixed>>,
     *               counts: array<string, int>, evidence_complete: bool, reason: ?string}
     */
    public function read(int $horizonDays = 90, ?CarbonImmutable $asOf = null): array
    {
        $date = ($asOf ?? BusinessTime::today())->toDateString();

        if ($this->entities->ids() === []) {
            return [
                'as_of' => $date,
                'horizon_days' => $horizonDays,
                'overdue' => [],
                'upcoming' => [],
                'undecided' => [],
                'counts' => ['overdue' => 0, 'upcoming' => 0, 'undecided' => 0],
                'evidence_complete' => false,
                'reason' => 'no_legal_entity_in_scope',
            ];
        }

        /*
         * The scope is applied by `LegalEntityScoped`'s global scope on the model, not by a
         * `whereIn` written here. That is deliberate: a filter written at each call site is a
         * filter somebody eventually forgets, and the acceptance for this requirement is that
         * another entity's obligation never appears. The explicit `whereIn` below is a second
         * belt on the same trousers — it costs one indexed condition and it means a future
         * refactor that loosens the global scope does not silently widen this reading.
         */
        /** @var list<LegalObligation> $rows */
        $rows = LegalObligation::query()
            ->with(['jurisdiction', 'determinedByVersion.rule', 'evidence'])
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->whereNotIn('lifecycle_state', [LegalObligation::CLOSED, LegalObligation::ACCEPTED])
            ->orderByRaw('due_on IS NULL')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get()
            ->all();

        $overdue = [];
        $upcoming = [];
        $undecided = [];
        $untold = 0;
        $inForce = $this->versionsInForce($rows, $date);

        foreach ($rows as $row) {
            /*
             * An obligation the engine decided does NOT apply is left out of all three lists, and
             * that is not the same as hiding it. `applicability = 'no'` is a determination
             * somebody can point at — `legal_obligations_not_applicable_rests_on_a_no` makes the
             * row unwritable otherwise — so reporting it as a duty would be reporting a duty that
             * was established not to exist.
             *
             * The trap this avoids is the one `LegalObligation`'s own docblock names:
             * `! $obligation->appliesTo()` reads an UNKNOWN as a no. So the test is on the word
             * `no` itself, and everything that is not `yes` and not `no` falls through to
             * `undecided` below.
             */
            if ((string) $row->applicability === 'no') {
                continue;
            }

            // Of periods that were over before anybody looked. That nothing is recorded is one thing to
            // say of all of them together, and none of them is late or waits for a rule to be answered.
            if ($row->isUntold()) {
                $untold++;

                continue;
            }

            $read = $this->oneObligation($row, $inForce);

            /*
             * Undecided, and the list of statuses is deliberately NOT
             * `STATUSES_WITHOUT_AN_ANSWER`. That constant answers a different question — which
             * statuses an obligation may legitimately *hold* while its applicability is unknown —
             * and it includes `pending`, which is the ordinary state of a filing that is simply
             * not due yet. Bucketing on it would put every upcoming return in the undecided list
             * and make the honest count meaningless, which is its own kind of dishonesty.
             *
             * What belongs here is a duty nobody has settled: applicability not determined,
             * compliance explicitly unknown or still under review, or a deadline this platform
             * could not resolve. A date on an undecided duty invites a reader to treat the duty
             * as established, so the date never promotes a row out of this bucket.
             */
            if (! $row->appliesTo()
                || in_array((string) $row->compliance_status, [LegalObligation::UNKNOWN, LegalObligation::UNDER_REVIEW], true)
                || $row->due_on === null) {
                $undecided[] = $read;

                continue;
            }

            // Late by the day it is where the duty is owed, where nobody asked about one.
            $today = $asOf === null ? $this->clock->dayFor($row) : $date;
            $due = $row->due_on->toDateString();

            if ($due < $today) {
                $overdue[] = $read;

                continue;
            }

            if ($due <= CarbonImmutable::parse($today)->addDays($horizonDays)->toDateString()) {
                $upcoming[] = $read;
            }
        }

        return [
            'as_of' => $date,
            'horizon_days' => $horizonDays,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'undecided' => $undecided,
            'counts' => [
                'overdue' => count($overdue),
                'upcoming' => count($upcoming),
                'undecided' => count($undecided),
                ...($untold === 0 ? [] : ['nothing_recorded' => $untold]),
            ],
            // Nothing undecided is the only state in which this list is the whole truth about
            // what the entity owes. `GroundingGate` turns that into `uncertain` rather than
            // `grounded`, which is what a reader is owed when a duty could not be evaluated.
            'evidence_complete' => $undecided === [] && $untold === 0,
            'reason' => match (true) {
                $undecided !== [] => 'some_obligations_could_not_be_evaluated',
                $untold > 0 => 'nothing_is_recorded_about_earlier_periods',
                default => null,
            },
        ];
    }

    /**
     * One row, with the rule version that governs it and the evidence that would close it.
     *
     * The evidence list is *kinds and references*, never the document itself and never a free
     * description a curator typed: a reference is what a reader needs to go and look, and a
     * description can hold anything, including a counterparty's name.
     *
     * @param  array<int, true>  $inForce
     * @return array<string, mixed>
     */
    private function oneObligation(LegalObligation $row, array $inForce): array
    {
        $version = $row->determinedByVersion;

        return [
            'obligation_id' => (int) $row->id,
            'legal_entity_id' => (int) $row->legal_entity_id,
            'obligation_key' => (string) $row->obligation_key,
            'topic' => (string) $row->topic,
            'jurisdiction' => $row->jurisdiction?->code,
            'period_key' => (string) $row->period_key,
            'due_on' => $row->due_on?->toDateString(),
            'due_timezone' => $row->due_timezone === null ? null : (string) $row->due_timezone,
            'due_basis' => $row->due_basis === null ? null : (string) $row->due_basis,
            'applicability' => (string) $row->applicability,
            'compliance_status' => (string) $row->compliance_status,
            'lifecycle_state' => (string) $row->lifecycle_state,
            'rule_version' => $version === null ? null : [
                'rule_key' => $version->rule?->key === null ? null : (string) $version->rule->key,
                'version_id' => (int) $version->id,
                // The registry's word for a version whose replacement is approved and starts later is
                // `superseded`, and it is still the law until then.
                'status' => isset($inForce[(int) $version->id]) ? 'in_force' : (string) $version->status,
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
            ],
            // Named so the reader knows what the determination could not see. The values are not
            // here: `unreadInputs()` returns input names, which is what a curator needs, and
            // `ProtectedEvidence` already decided that an input's value does not travel.
            'inputs_not_read' => $row->unreadInputs(),
            'evidence_held' => array_map(static fn ($evidence): array => [
                'kind' => (string) $evidence->kind,
                'reference' => $evidence->reference === null ? null : (string) $evidence->reference,
                'occurred_on' => $evidence->occurred_on?->toDateString(),
            ], $row->evidence->all()),
        ];
    }

    /**
     * The rule versions that are the law today, in the jurisdictions these obligations are owed in.
     *
     * @param  list<LegalObligation>  $rows
     * @return array<int, true>
     */
    private function versionsInForce(array $rows, string $date): array
    {
        $jurisdictions = array_unique(array_filter(array_map(
            static fn (LegalObligation $row): int => (int) $row->jurisdiction_id,
            $rows,
        )));

        $found = [];

        foreach ($jurisdictions as $jurisdiction) {
            foreach ($this->rules->governingOn($jurisdiction, $date, RuleOutcome::KINDS)['governing'] as [, $version]) {
                $found[(int) $version->id] = true;
            }
        }

        return $found;
    }
}
