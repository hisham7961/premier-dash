<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only thing that writes a legal risk — V4 §21.
 *
 * Every other class asks this one, for the reason `ObligationRegistry` exists: the rules about
 * what a risk may say are not expressible in a controller, and a second writer is a second place
 * for them to be forgotten. The database holds what it can — nineteen CHECKs — and this holds the
 * four things no constraint can ask.
 *
 * ## The four
 *
 * 1. **A promotion is one step and costs evidence.** R21.8: a risk moves `possible → established →
 *    determined`, never two at once, and never without evidence attached and a named reviewer. A
 *    CHECK can see that `attested_by` is filled; it cannot see that evidence exists, and it cannot
 *    see which state the row was in a moment ago.
 * 2. **A closure needs every document it said it needed.** R21.13: the required-closure-document
 *    list is on the row, and closing is refused until each kind on it is attached. The digest of
 *    the evidence set the closer saw is recorded, so the closure can be checked against the
 *    documents still attached a year later.
 * 3. **A remediation state moves only along a declared edge.** R21.12. The transitions are in
 *    {@see RiskVocabulary::TRANSITIONS} and the refusal names both ends, so an owner is told what
 *    they tried rather than that something was invalid.
 * 4. **Severity is never computed.** R21.17. Nothing here reads likelihood or impact to decide a
 *    severity, and `RiskVocabularyTest` proves it of the whole module from the other side.
 *
 * ## What it will not do
 *
 * It will not delete a risk. A risk that was never one is `withdrawn`, which is a thing somebody
 * decided and is recorded as one — and §21's own history requirement is unmeetable against a row
 * that is gone.
 */
final class RiskRegister
{
    /**
     * What is wrong with this risk, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, ?LegalRisk $existing = null): array
    {
        $problems = [];

        foreach (['title', 'title_ar', 'description', 'description_ar'] as $field) {
            $value = $attributes[$field] ?? $existing?->{$field};

            if (! is_string($value) || trim($value) === '') {
                // Both languages, both required. A register half of whose rows are readable is a
                // register the owner cannot use in their own language.
                $problems[] = 'missing:'.$field;
            }
        }

        $severity = $attributes['severity'] ?? $existing?->severity;

        if (! is_string($severity) || ! in_array($severity, RiskVocabulary::SEVERITIES, true)) {
            $problems[] = 'unknown:severity';
        }

        $likelihood = $attributes['likelihood'] ?? $existing?->likelihood;

        if (! is_string($likelihood) || ! in_array($likelihood, RiskVocabulary::LIKELIHOODS, true)) {
            $problems[] = 'unknown:likelihood';
        }

        $provenance = $attributes['provenance'] ?? $existing?->provenance;

        if (! is_string($provenance) || ! in_array($provenance, ['observed', 'asserted', 'ai_proposed', 'verified'], true)) {
            $problems[] = 'unknown:provenance';
        }

        $detected = $attributes['detected_on'] ?? $existing?->detected_on?->toDateString();

        if (! is_string($detected) && ! $detected instanceof \DateTimeInterface) {
            $problems[] = 'missing:detected_on';
        }

        $problems = [...$problems, ...$this->moneyProblems($attributes, $existing)];

        return array_values(array_unique($problems));
    }

    /**
     * What is wrong with the money — §35's line, before the database sees it.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function moneyProblems(array $attributes, ?LegalRisk $existing): array
    {
        $problems = [];

        $amount = array_key_exists('penalty_amount', $attributes)
            ? $attributes['penalty_amount']
            : $existing?->penalty_amount;

        $basis = array_key_exists('penalty_basis', $attributes)
            ? $attributes['penalty_basis']
            : $existing?->penalty_basis;

        if ($amount !== null && $amount !== '') {
            if (! is_string($basis) || ! in_array($basis, RiskVocabulary::PENALTY_BASES, true)) {
                /*
                 * §35: a potential penalty is not an imposed penalty. An amount with nothing
                 * saying what it rests on is exactly the shape of one presented as the other, and
                 * the register has no way to tell them apart afterwards.
                 */
                $problems[] = 'a_penalty_says_what_it_rests_on';
            }

            if (blank($attributes['penalty_currency'] ?? $existing?->penalty_currency)) {
                $problems[] = 'missing:penalty_currency';
            }

            if (filled($attributes['amount_unavailable_reason'] ?? null)) {
                // A reason beside a figure is a contradiction, and whichever a reader believed
                // would be the wrong one half the time.
                $problems[] = 'a_reason_replaces_a_figure';
            }
        }

        $low = array_key_exists('penalty_low', $attributes)
            ? $attributes['penalty_low']
            : $existing?->penalty_low;

        $high = array_key_exists('penalty_high', $attributes)
            ? $attributes['penalty_high']
            : $existing?->penalty_high;

        $hasLow = $low !== null && $low !== '';
        $hasHigh = $high !== null && $high !== '';

        /*
         * ── A band the rule gives (R4.13) ──
         *
         * A statute that reads "not less than 1,000 and not more than 5,000" gives no single
         * figure, and until M6b the register had to record one. The rules below are the same ones
         * the schema enforces, restated here so a writer gets a named problem rather than a
         * database error — the house rule throughout this module.
         */
        if ($hasLow !== $hasHigh) {
            // One end is not a band. Whichever end arrived alone, publishing it would be a bound
            // presented as the amount.
            $problems[] = 'a_band_has_two_ends';
        }

        if ($hasLow && $hasHigh && bccomp((string) $low, (string) $high, 6) > 0) {
            $problems[] = 'a_band_runs_low_to_high';
        }

        if ($hasLow && $amount !== null && $amount !== '') {
            // A point or a band, never both: a row carrying both leaves the reader to guess which
            // one the total used, and the two answers differ.
            $problems[] = 'a_penalty_is_a_point_or_a_band';
        }

        if ($hasLow) {
            if (! is_string($basis) || ! in_array($basis, RiskVocabulary::PENALTY_BASES, true)) {
                $problems[] = 'a_penalty_says_what_it_rests_on';
            }

            if (blank($attributes['penalty_currency'] ?? $existing?->penalty_currency)) {
                $problems[] = 'missing:penalty_currency';
            }

            if (filled($attributes['amount_unavailable_reason'] ?? null)) {
                $problems[] = 'a_reason_replaces_a_figure';
            }

            /*
             * §35 in its strictest form. An authority that imposed a penalty imposed a number, and
             * a business that agreed one agreed a number. A band means nobody has decided, so it
             * can never carry either basis — which is what keeps the roll-up's separation of
             * imposed from potential answerable for every row.
             */
            if (is_string($basis) && in_array($basis, [RiskVocabulary::IMPOSED, RiskVocabulary::AGREED], true)) {
                $problems[] = 'an_imposed_penalty_is_never_a_band';
            }
        }

        if (is_string($basis) && $basis !== '' && ($amount === null || $amount === '') && ! $hasLow) {
            $problems[] = 'a_penalty_basis_has_an_amount';
        }

        return $problems;
    }

    /**
     * Record a risk. It starts `possible`, whoever writes it.
     *
     * Deliberately not settable: a risk arrives as a suspicion and is promoted by the two acts
     * below, each of which costs evidence and a name. Letting a caller write `established`
     * directly would make the class mean "whatever the writer typed".
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function record(array $attributes, ?User $by): array
    {
        $problems = $this->problemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var LegalRisk $risk */
        $risk = LegalRisk::query()->create([
            ...$this->writable($attributes),
            'penalty_exclusivity_group' => $this->exclusivityGroup($attributes),
            'determination' => RiskVocabulary::POSSIBLE,
            'remediation_state' => RiskVocabulary::OPEN,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);

        return [$risk, []];
    }

    /**
     * Attach evidence.
     *
     * Its own act, before any promotion, because R21.8 asks for the evidence to be *linked* at the
     * moment a risk is promoted — and a promotion that attached its own evidence would be one
     * person writing both the finding and the proof of it in a single breath.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalRiskEvidence|null, 1: list<string>}
     */
    public function attachEvidence(LegalRisk $risk, array $attributes, ?User $by): array
    {
        $problems = [];

        $kind = $attributes['kind'] ?? null;

        if (! is_string($kind) || ! in_array($kind, LegalRiskEvidence::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        if (! is_string($attributes['reference'] ?? null) || trim((string) $attributes['reference']) === '') {
            $problems[] = 'missing:reference';
        }

        if (! is_string($attributes['provenance'] ?? null) || trim((string) $attributes['provenance']) === '') {
            $problems[] = 'missing:provenance';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var LegalRiskEvidence $evidence */
        $evidence = LegalRiskEvidence::query()->create([
            'legal_risk_id' => $risk->id,
            // From the risk, not from the caller: the composite foreign key refuses a mismatched
            // pair, and a fixture that passed it separately would be the first thing to work
            // around the protection it exists to give.
            'legal_entity_id' => $risk->legal_entity_id,
            'kind' => $kind,
            'reference' => trim((string) $attributes['reference']),
            'description' => $attributes['description'] ?? null,
            'content_digest' => $attributes['content_digest'] ?? null,
            'provenance' => trim((string) $attributes['provenance']),
            'affects' => $attributes['affects'] ?? [],
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);

        return [$evidence, []];
    }

    /**
     * Promote a risk one class — R21.8.
     *
     * One step, with evidence attached and a named reviewer. The reviewer is recorded on the row
     * because §21 asks who attested and when; what they attested *to* is the evidence set, which
     * is why the promotion is refused when there is none.
     *
     * A `determined` promotion needs the authority's own document as well. The database checks
     * that it is there; this checks it was supplied with the promotion rather than written onto
     * the row at some other time, which is the difference between a citation and a note.
     *
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function promote(
        LegalRisk $risk,
        string $to,
        User $by,
        ?string $determiningDocument = null,
    ): array {
        if (! RiskVocabulary::mayPromoteTo((string) $risk->determination, $to)) {
            // Named at both ends, so the owner is told what they tried rather than that something
            // was invalid. Two steps at once is refused here: skipping `established` would skip
            // the attestation that makes `determined` mean anything.
            return [null, ['cannot_promote:'.$risk->determination.':'.$to]];
        }

        if ((string) $risk->provenance === 'ai_proposed') {
            /*
             * §33: "AI reviewer roles are not human legal sign-off." The way past this is for a
             * person to record the risk themselves — which changes the provenance, because it
             * changes who is saying it.
             */
            return [null, ['a_proposal_is_never_promoted']];
        }

        if ($risk->evidence()->count() === 0) {
            return [null, ['nothing_evidences_this_risk']];
        }

        if ($to === RiskVocabulary::DETERMINED && blank($determiningDocument)) {
            return [null, ['missing:determining_document']];
        }

        $risk->forceFill(array_filter([
            'determination' => $to,
            'attested_by' => $by->id,
            'attested_at' => CarbonImmutable::now(),
            'determining_document' => $determiningDocument,
        ], static fn (mixed $value): bool => $value !== null))->save();

        return [$risk->fresh(), []];
    }

    /**
     * Move the remediation along a declared edge — R21.12.
     *
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function moveRemediation(LegalRisk $risk, string $to, User $by, ?string $note = null): array
    {
        $from = (string) $risk->remediation_state;

        if (! RiskVocabulary::mayMoveTo($from, $to)) {
            return [null, ['cannot_move:'.$from.':'.$to]];
        }

        if (in_array($to, RiskVocabulary::CLOSED_STATES, true)) {
            return $this->close($risk, $to, $by, $note);
        }

        $risk->forceFill(['remediation_state' => $to])->save();

        return [$risk->fresh(), []];
    }

    /**
     * Close a risk — R21.13.
     *
     * Every document kind on the required list has to be attached first, and the digest of the
     * evidence set the closer saw is recorded with the closure. That digest is what makes a
     * closure checkable later: a document quietly replaced stops matching it.
     *
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    private function close(LegalRisk $risk, string $to, User $by, ?string $note): array
    {
        $required = is_array($risk->required_closure_documents) ? $risk->required_closure_documents : [];

        $attached = $risk->evidence()->pluck('kind')->all();
        $missing = array_values(array_filter(
            array_map(static fn (mixed $kind): string => (string) $kind, $required),
            static fn (string $kind): bool => ! in_array($kind, $attached, true),
        ));

        if ($missing !== []) {
            return [null, array_map(static fn (string $kind): string => 'missing_document:'.$kind, $missing)];
        }

        if ($to !== RiskVocabulary::WITHDRAWN && blank($note)) {
            /*
             * Why it is resolved, or why it is being accepted, is the most useful thing in the
             * row a year later. A withdrawal is exempt because its reason is the withdrawal — it
             * was never a risk — and demanding a sentence for that would get a full stop typed.
             */
            return [null, ['missing:closure_note']];
        }

        return [
            DB::transaction(function () use ($risk, $to, $by, $note): LegalRisk {
                $risk->forceFill([
                    'remediation_state' => $to,
                    'closed_by' => $by->id,
                    'closed_at' => CarbonImmutable::now(),
                    'closure_note' => $note,
                    'closure_evidence_digest' => $this->evidenceDigest($risk),
                ])->save();

                return $risk->fresh() ?? $risk;
            }),
            [],
        ];
    }

    /**
     * A digest of the evidence set as it stands — R21.13's "the evidence they saw".
     *
     * Over each item's own digest where it has one and its reference where it does not, in id
     * order so the same set always hashes the same way. A document replaced in place changes its
     * own digest and so changes this one, which is the point: a closure that no longer matches
     * its evidence is a closure worth looking at again.
     */
    public function evidenceDigest(LegalRisk $risk): string
    {
        $parts = $risk->evidence()
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalRiskEvidence $item): string => implode(':', [
                (string) $item->kind,
                (string) ($item->content_digest ?? $item->reference),
            ]))
            ->all();

        return hash('sha256', implode('|', $parts));
    }

    /**
     * The columns a caller may write.
     *
     * Written out rather than passed through, so adding a column to the table does not silently
     * add it to what a request may set. `determination`, `attested_by`, `closed_by` and the rest
     * of the decided fields are absent on purpose: each has an act of its own above.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    /**
     * Which alternatives this penalty competes with — R4.14's *"declared on the rule records"*.
     *
     * A curator declares the exclusion once, on the rule, and every risk that rule raises inherits
     * it. That is the whole point of declaring it there: a group typed afresh on each risk is a
     * group that will be spelled two ways within a month, and two spellings of one exclusion means
     * the alternatives are added together — which is the figure R4.14 exists to prevent.
     *
     * A group given explicitly wins, for the risk somebody records by hand against no rule at all.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function exclusivityGroup(array $attributes): ?string
    {
        $given = $attributes['penalty_exclusivity_group'] ?? null;

        if (is_string($given) && trim($given) !== '') {
            return trim($given);
        }

        $versionId = $attributes['legal_rule_version_id'] ?? null;

        if (! is_numeric($versionId)) {
            return null;
        }

        $declared = LegalRuleVersion::query()
            ->whereKey((int) $versionId)
            ->with('rule:id,exclusivity_group')
            ->first()
            ?->rule
            ?->exclusivity_group;

        return is_string($declared) && trim($declared) !== '' ? trim($declared) : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        $allowed = [
            'legal_entity_id', 'jurisdiction_id',
            'title', 'title_ar', 'description', 'description_ar',
            'severity', 'likelihood', 'confidence', 'provenance',
            'legal_rule_version_id', 'legal_source_version_id', 'source_locator',
            'conditions', 'condition_trace',
            'penalty_amount', 'penalty_low', 'penalty_high', 'penalty_currency', 'penalty_basis',
            'penalty_exclusivity_group', 'legal_obligation_id',
            'financial_impact', 'financial_impact_currency', 'amount_unavailable_reason',
            'detected_on', 'statutory_deadline',
            'responsible_user_id', 'remediation_plan', 'required_closure_documents',
        ];

        return array_intersect_key($attributes, array_flip($allowed));
    }
}
