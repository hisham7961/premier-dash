<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Corrections;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Approval;
use App\Models\LegalObligation;
use App\Models\LegalPenaltyEstimate;
use App\Models\LegalRisk;
use App\Models\LegalRiskChange;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRiskFine;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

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
 * 2. **A closure needs every document it said it needed, and a second person.** R21.13: the
 *    required-closure-document list is on the row, and closing is refused until each kind on it is
 *    attached and somebody other than the asker has approved it. {@see RiskClosure} asks and
 *    checks; this writes it, and only against an approval that has just been spent. The digest of
 *    the evidence the approver was shown is recorded, so the closure can be checked against the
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
     * The actions this register writes to the audit log — R21.14.
     *
     * One per act rather than a single `risk_changed`, because the history is read by somebody
     * asking *what happened to this risk*, and "changed" answers nothing. The names are the family
     * both client dictionaries translate, held to this list by `RiskVocabularyCoverageTest`.
     */
    public const RECORDED = 'legal.risk_recorded';

    public const CORRECTED = 'legal.risk_corrected';

    public const EVIDENCE_ATTACHED = 'legal.risk_evidence_attached';

    public const PROMOTED = 'legal.risk_promoted';

    public const RULE_CHECKED = 'legal.risk_rule_checked';

    public const PENALTY_ESTIMATED = 'legal.risk_penalty_estimated';

    public const REMEDIATION_MOVED = 'legal.risk_remediation_moved';

    public const CLOSURE_REQUESTED = 'legal.risk_closure_requested';

    public const CLOSED = 'legal.risk_closed';

    /** What an authority decided about its fine, and what became of that. Written by {@see RiskFines}. */
    public const FINE_RECORDED = 'legal.risk_fine_recorded';

    public const FINE_LOWERING_ASKED = 'legal.risk_fine_lowering_asked';

    public const FINE_LOWERED = 'legal.risk_fine_lowered';

    public const FINE_LOWERING_REFUSED = 'legal.risk_fine_lowering_refused';

    public const FINE_TAKEN_BACK = 'legal.risk_fine_taken_back';

    public const FINE_ON_ITS_TAX = 'legal.risk_fine_on_its_tax';

    public const FINE_PAID = 'legal.risk_fine_paid';

    /** A payment turned out to have been of something else. */
    public const FINE_PAYMENT_LOOSENED = 'legal.risk_fine_payment_loosened';

    /** Every action above, for the dictionaries and for a reader filtering the history. */
    public const ACTIONS = [
        self::RECORDED,
        self::CORRECTED,
        self::EVIDENCE_ATTACHED,
        self::PROMOTED,
        self::RULE_CHECKED,
        self::PENALTY_ESTIMATED,
        self::REMEDIATION_MOVED,
        self::CLOSURE_REQUESTED,
        self::CLOSED,
        self::FINE_RECORDED,
        self::FINE_LOWERING_ASKED,
        self::FINE_LOWERED,
        self::FINE_LOWERING_REFUSED,
        self::FINE_TAKEN_BACK,
        self::FINE_ON_ITS_TAX,
        self::FINE_PAID,
        self::FINE_PAYMENT_LOOSENED,
    ];

    /** What somebody wrote about it. Named wherever a correction is told of, and never repeated there. */
    public const SENTENCES = ['title', 'title_ar', 'description', 'description_ar', 'remediation_plan'];

    private const PENALTY = ['penalty_basis', 'penalty_amount', 'penalty_low', 'penalty_high', 'penalty_currency'];

    /** Its money, which is read and corrected by whoever may see the exposure. */
    public const MONEY = ['financial_impact', 'financial_impact_currency', ...self::PENALTY];

    /** The rest of what is corrected while a risk is open. */
    public const PARTICULARS = [
        'severity', 'likelihood', 'confidence', 'statutory_deadline', 'responsible_user_id', 'legal_obligation_id', 'required_closure_documents',
    ];

    public function __construct(
        private readonly AuditLogger $audit = new AuditLogger,
        private readonly RiskConditions $conditions = new RiskConditions,
    ) {}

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

        if (filled($attributes['conditions'] ?? null) || filled($attributes['condition_trace'] ?? null)) {
            // Both are read off the approved rule and the company's own record. Taken from a caller,
            // a condition nobody could check would arrive marked as met.
            $problems[] = 'conditions_are_the_rules_own';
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

        /*
         * The deadline cannot precede the detection, said before the database says it.
         * `legal_risks_dates_are_ordered` refuses it and nothing in front of it did, so a writer
         * who typed the two dates the wrong way round met a `check_violation` and a 500 where a
         * named problem belonged. A register whose dates run backwards is one whose overdue count
         * means nothing, which is why the constraint exists — and the guard is what lets somebody
         * fix it.
         */
        $deadline = array_key_exists('statutory_deadline', $attributes)
            ? $attributes['statutory_deadline']
            : $existing?->statutory_deadline;

        if (filled($detected) && filled($deadline) && self::asDate($deadline) < self::asDate($detected)) {
            $problems[] = 'dates_are_ordered';
        }

        $problems = [
            ...$problems,
            ...$this->moneyProblems($attributes, $existing),
            ...$this->proposalProblems($attributes, $existing),
        ];

        return array_values(array_unique($problems));
    }

    /** A date as a comparable string, whatever shape it arrived in. */
    private static function asDate(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return CarbonImmutable::parse((string) $value)->toDateString();
    }

    /**
     * What a model may not write — §33, §35, R21.19 and R21.22, before the database sees it.
     *
     * A model may propose a risk. It may not say an authority imposed a penalty, it may not hand
     * over an authority's determining document, and it may not make a legal claim with nothing
     * behind it. Each of those is a CHECK as well; these are the named refusals in front of them,
     * so a writer reads why rather than meeting a constraint violation.
     *
     * A person's risk is held to none of this. A compliance officer who knows a return was filed
     * late does not need a citation to say so, and asking for one would get a placeholder typed.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function proposalProblems(array $attributes, ?LegalRisk $existing): array
    {
        $provenance = $attributes['provenance'] ?? $existing?->provenance;

        if ((string) $provenance !== 'ai_proposed') {
            return [];
        }

        $problems = [];

        $basis = array_key_exists('penalty_basis', $attributes)
            ? $attributes['penalty_basis']
            : $existing?->penalty_basis;

        if (is_string($basis) && ! in_array($basis, [RiskVocabulary::ESTIMATED_FROM_A_RULE, RiskVocabulary::ASSUMED], true)) {
            /*
             * §35 and R21.22 together. `actual` means an authority imposed the amount and
             * `confirmed` means the business agreed it; both are statements about what somebody
             * outside this platform did, and a model has not spoken to them. Without this, a figure
             * a model read out of a document could reach the one total in this module published as
             * a liability rather than an estimate.
             */
            $problems[] = 'a_proposal_is_never_an_imposed_penalty';
        }

        if (filled($attributes['determining_document'] ?? $existing?->determining_document)) {
            $problems[] = 'a_proposal_cites_no_determining_document';
        }

        $citesRule = filled($attributes['legal_rule_version_id'] ?? $existing?->legal_rule_version_id);
        $citesText = filled($attributes['legal_source_version_id'] ?? $existing?->legal_source_version_id);

        if (! $citesRule && ! $citesText) {
            // R21.22: a generated sentence carries its sources. A proposal that cites nothing is a
            // legal claim with no way to check it.
            $problems[] = 'a_proposal_says_what_it_read';
        }

        return $problems;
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

        // "Estimated from a rule" is a claim about the law. A draft is what somebody has written down
        // so far and an invented rule is nobody's law, and a figure resting on either would be read
        // as resting on the law.
        $cited = $basis === RiskVocabulary::ESTIMATED_FROM_A_RULE ? $this->ruleCitedBy($attributes, $existing) : null;

        if ($cited !== null && ! $cited->isReadable()) {
            $problems[] = 'a_draft_rule_prices_nothing';
        } elseif ($cited?->rule?->pack?->isSynthetic() === true) {
            $problems[] = 'an_invented_rule_prices_nothing';
        }

        return $problems;
    }

    /** @param  array<string, mixed>  $attributes */
    private function ruleCitedBy(array $attributes, ?LegalRisk $existing): ?LegalRuleVersion
    {
        $versionId = $attributes['legal_rule_version_id'] ?? $existing?->legal_rule_version_id;

        return is_numeric($versionId) ? LegalRuleVersion::query()->with('rule.pack')->find((int) $versionId) : null;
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
        $problems = [...$this->problemsWith($attributes), ...$this->problemsWithWhatItNames($attributes, (int) ($attributes['legal_entity_id'] ?? 0))];

        if ($problems !== []) {
            return [null, $problems];
        }

        $risk = new LegalRisk;
        $risk->forceFill([
            ...$this->writable($attributes),
            ...self::putInCharge($attributes['responsible_user_id'] ?? null, $by),
            'penalty_exclusivity_group' => $this->exclusivityGroup($attributes),
            'determination' => RiskVocabulary::POSSIBLE,
            'remediation_state' => RiskVocabulary::OPEN,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);
        $risk->forceFill($this->conditions->weighAgain($risk) ?? [])->save();

        /*
         * R21.14's append-only history starts here. What is written is deliberately the shape of
         * the claim and NOT its words: the title and description name people and are gated behind
         * `legal.view_sensitive_parties`, and the audit log has no notion of that grant — so
         * recording them here would make the history a side door around the masking. The same goes
         * for the money, which `legal.view_financial_exposure` gates. What a reader of the history
         * gets is which claim was made, how severe, how likely, and when it was found.
         */
        $this->audit->log(self::RECORDED, $risk, [
            'severity' => ['from' => null, 'to' => (string) $risk->severity],
            'likelihood' => ['from' => null, 'to' => (string) $risk->likelihood],
            'determination' => ['from' => null, 'to' => (string) $risk->determination],
            'provenance' => ['from' => null, 'to' => (string) $risk->provenance],
            'detected_on' => ['from' => null, 'to' => $risk->detected_on?->toDateString()],
        ], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'jurisdiction_id' => $risk->jurisdiction_id === null ? null : (int) $risk->jurisdiction_id,

            // Whether there is a penalty, never how much: the figure is gated and this log is not.
            'has_penalty' => $risk->hasPenalty(),
            'conditions' => self::answerOf($risk),
        ], $by);

        return [$risk, []];
    }

    /**
     * Correct or complete a risk that is still open, with why.
     *
     * What is left out stays as it was. What kind of claim it is, how it is being dealt with, its rule
     * and an amount an authority set have acts of their own and are not reached from here.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function correct(LegalRisk $risk, array $given, string $reason, User $by): array
    {
        $given = array_intersect_key($given, array_flip([...self::SENTENCES, ...self::PARTICULARS, ...self::MONEY]));

        if (blank($reason)) {
            return [null, ['missing:reason']];
        }

        return DB::transaction(function () use ($risk, $given, $reason, $by): array {
            // Two people correcting one risk are judged one after the other, each on what it then says.
            $held = LegalRisk::query()->whereKey($risk->getKey())->lockForUpdate()->firstOrFail();

            if ($held->isClosed()) {
                return [null, ['the_risk_is_closed']];
            }

            $given = self::settled($given, $held);
            $problems = [
                ...$this->problemsWith($given, $held),
                ...$this->problemsWithWhatItNames($given, (int) $held->legal_entity_id),
                ...self::problemsWithItsMoney($given, $held),
            ];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            $changes = Corrections::put($held, $given, self::SENTENCES);

            if ($changes === []) {
                return [null, ['nothing_was_changed']];
            }

            if (isset($changes['responsible_user_id'])) {
                $held->forceFill(self::putInCharge($given['responsible_user_id'], $by));
            }

            if (array_intersect_key($changes, array_flip(self::PENALTY)) !== []) {
                // No longer what a rule came to, and no longer nothing. What the rule came to stays among
                // the estimates.
                $held->forceFill([
                    'penalty_rule_version_id' => null,
                    'amount_unavailable_reason' => $held->hasPenalty() ? null : $held->amount_unavailable_reason,
                ]);
            }

            if (isset($changes['legal_obligation_id']) && (string) $held->determination === RiskVocabulary::POSSIBLE) {
                // The day a rule is read on can be the day that duty was due.
                $held->forceFill($this->conditions->weighAgain($held) ?? []);
            }

            $held->save();

            $change = LegalRiskChange::query()->create([
                'legal_risk_id' => $held->id,
                'legal_entity_id' => $held->legal_entity_id,
                'changes' => self::withWhatGoesTogether($changes, $held),
                'reason' => trim($reason),
                'left_critical' => ($changes['severity']['from'] ?? null) === RiskVocabulary::CRITICAL,
                'recorded_by' => $by->id,
                'recorded_at' => CarbonImmutable::now(),
            ]);

            Corrections::say($this->audit, self::CORRECTED, $held, $changes, self::MONEY, ['legal_risk_change_id' => (int) $change->id], $by);

            return [$held->fresh() ?? $held, []];
        });
    }

    /**
     * An amount is read with its currency and with what it rests on, so where one of them moved the
     * others are kept beside it as they stood.
     *
     * @param  array<string, array{from: mixed, to: mixed}|null>  $changes
     * @return array<string, array{from: mixed, to: mixed}|null>
     */
    private static function withWhatGoesTogether(array $changes, LegalRisk $risk): array
    {
        foreach ([self::PENALTY, ['financial_impact', 'financial_impact_currency']] as $together) {
            if (array_intersect_key($changes, array_flip($together)) !== []) {
                foreach ($together as $field) {
                    $changes[$field] ??= ['from' => $risk->{$field}, 'to' => $risk->{$field}];
                }
            }
        }

        return $changes;
    }

    /**
     * Whoever took a confirmed breach out of what is critical, while it still is.
     *
     * They do not close it as well: what nobody may do without is otherwise done in two steps by one
     * person.
     */
    public function whoLowered(LegalRisk $risk): ?int
    {
        if (! $risk->isSettled() || (string) $risk->severity === RiskVocabulary::CRITICAL) {
            return null;
        }

        $by = LegalRiskChange::query()->where('legal_risk_id', $risk->id)->where('left_critical', true)->latest('id')->value('recorded_by');

        return $by === null ? null : (int) $by;
    }

    /**
     * What is wrong with whom or what a risk names: a duty of this entity, and a person who can open it.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function problemsWithWhatItNames(array $attributes, int $entityId): array
    {
        $duty = $attributes['legal_obligation_id'] ?? null;

        return [
            ...($duty === null || LegalObligation::query()->whereKey((int) $duty)->where('legal_entity_id', $entityId)->exists()
                ? [] : ['unknown:legal_obligation_id']),
            ...WorkHolder::problemsWith($attributes['responsible_user_id'] ?? null, $entityId),
        ];
    }

    /**
     * What a correction does not do to an amount.
     *
     * An amount an authority set is kept with its paper and moves by a later decision. One a rule
     * came to is worked out again and not typed over as though it still were.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private static function problemsWithItsMoney(array $given, LegalRisk $risk): array
    {
        if (array_intersect_key($given, array_flip(self::PENALTY)) === []) {
            return [];
        }

        return match (true) {
            $risk->isImposedPenalty() => ['an_imposed_penalty_moves_by_a_decision'],
            $given['penalty_basis'] === RiskVocabulary::IMPOSED => ['an_imposed_penalty_has_its_paper'],
            $given['penalty_basis'] === RiskVocabulary::ESTIMATED_FROM_A_RULE => ['an_estimate_comes_from_its_rule'],
            default => [],
        };
    }

    /**
     * What was given, with what goes with it, and without what the risk says already.
     *
     * An amount taken out takes its currency along. A penalty is one amount or a range, so giving
     * either takes the other out, and giving neither leaves no penalty on record.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    private static function settled(array $given, LegalRisk $risk): array
    {
        foreach (['responsible_user_id', 'legal_obligation_id'] as $named) {
            if (array_key_exists($named, $given) && (int) $given[$named] === (int) $risk->{$named}) {
                // Whoever holds it already may have lost sight of it since. That is no reason to refuse
                // the correction of something else.
                unset($given[$named]);
            }
        }

        if (array_key_exists('required_closure_documents', $given)) {
            $given['required_closure_documents'] = array_values((array) $given['required_closure_documents']);
        }

        if (array_key_exists('financial_impact', $given) && blank($given['financial_impact'])) {
            $given['financial_impact_currency'] = null;
        }

        if (array_intersect_key($given, array_flip(self::PENALTY)) === []) {
            return $given;
        }

        $kept = array_combine(self::PENALTY, array_map(static fn (string $field): mixed => $risk->{$field}, self::PENALTY));
        $now = [...$kept, ...array_intersect_key($given, $kept)];
        $isPoint = filled($given['penalty_amount'] ?? null);
        $isRange = ! $isPoint && (filled($given['penalty_low'] ?? null) || filled($given['penalty_high'] ?? null));

        return [...$given, ...match (true) {
            $isPoint => [...$now, 'penalty_low' => null, 'penalty_high' => null],
            $isRange => [...$now, 'penalty_amount' => null],
            // Only its basis or its currency was given, and the amount stays.
            array_intersect_key($given, ['penalty_amount' => 0, 'penalty_low' => 0, 'penalty_high' => 0]) === [] => $now,
            default => array_fill_keys(self::PENALTY, null),
        }];
    }

    /** @return array<string, mixed> when and by whom somebody was put in charge, which is what they are told on */
    private static function putInCharge(mixed $person, ?User $by): array
    {
        return $person === null
            ? ['responsible_named_at' => null, 'responsible_named_by' => null]
            : ['responsible_named_at' => CarbonImmutable::now(), 'responsible_named_by' => $by?->id];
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
            'legal_document_id' => $attributes['legal_document_id'] ?? null,
            'reference' => trim((string) $attributes['reference']),
            'description' => $attributes['description'] ?? null,
            'content_digest' => $attributes['content_digest'] ?? null,
            'provenance' => trim((string) $attributes['provenance']),
            'affects' => $attributes['affects'] ?? [],
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);

        $this->audit->log(self::EVIDENCE_ATTACHED, $risk, [
            'evidence' => ['from' => null, 'to' => (string) $kind],
        ], [
            'legal_risk_evidence_id' => (int) $evidence->id,
            'legal_entity_id' => (int) $risk->legal_entity_id,

            // The digest, never the reference: a filing receipt's reference is an authority's own
            // file number and carries the parties gate, while a hash names nobody and is what
            // makes the set checkable a year later.
            'content_digest' => $evidence->content_digest,
            'provenance' => (string) $evidence->provenance,
            'document_id' => $evidence->legal_document_id === null ? null : (int) $evidence->legal_document_id,
        ], $by);

        return [$evidence, []];
    }

    /**
     * What a risk says of its penalty, as it is kept where a decision takes over from it.
     *
     * @return array<string, mixed>
     */
    public static function priced(LegalRisk $risk): array
    {
        return [
            'basis' => $risk->penalty_basis,
            'amount' => $risk->penalty_amount,
            'low' => $risk->penalty_low,
            'high' => $risk->penalty_high,
            'currency' => $risk->penalty_currency,
            'rule_version_id' => $risk->penalty_rule_version_id === null ? null : (int) $risk->penalty_rule_version_id,
            'unavailable_reason' => $risk->amount_unavailable_reason,
            'imposed_on' => $risk->penalty_imposed_on?->toDateString(),
        ];
    }

    /** Put on the risk what an authority decided. What it said before is on the decision. */
    public function impose(LegalRisk $risk, LegalRiskFine $fine): void
    {
        $this->price($risk, [
            'basis' => RiskVocabulary::IMPOSED,
            'amount' => $fine->amount,
            'currency' => $fine->currency,
            'imposed_on' => $fine->decided_on->toDateString(),
        ]);
    }

    /**
     * Leave the penalty as it was before a decision that turned out not to have been made.
     *
     * @param  array<string, mixed>  $was  as {@see self::priced()} gave it
     */
    public function putBack(LegalRisk $risk, array $was): void
    {
        $this->price($risk, $was);
    }

    /** @param  array<string, mixed>  $as */
    private function price(LegalRisk $risk, array $as): void
    {
        $risk->forceFill(self::pricedAs($as))->save();
    }

    /**
     * @param  array<string, mixed>  $as  as {@see self::priced()} gives it
     * @return array<string, mixed> the same on the columns of a risk
     */
    public static function pricedAs(array $as): array
    {
        return [
            'penalty_basis' => $as['basis'] ?? null,
            'penalty_amount' => $as['amount'] ?? null,
            'penalty_low' => $as['low'] ?? null,
            'penalty_high' => $as['high'] ?? null,
            'penalty_currency' => $as['currency'] ?? null,
            'penalty_rule_version_id' => $as['rule_version_id'] ?? null,
            'amount_unavailable_reason' => $as['unavailable_reason'] ?? null,
            'penalty_imposed_on' => $as['imposed_on'] ?? null,
        ];
    }

    /**
     * Put on the risk what an approved penalty rule came to.
     *
     * An estimate, whatever it replaces: the basis is written here and cannot be asked for. The
     * rule's own exclusivity comes with it where the risk names none, so that two rules a curator
     * declared to be alternatives are alternatives on every risk either of them prices.
     */
    public function priceFrom(LegalRisk $risk, LegalPenaltyEstimate $estimate, LegalRuleVersion $version, User $by): LegalRisk
    {
        $isRange = bccomp((string) $estimate->low, (string) $estimate->high, 6) !== 0;

        $risk->forceFill([
            'penalty_amount' => $isRange ? null : $estimate->low,
            'penalty_low' => $isRange ? $estimate->low : null,
            'penalty_high' => $isRange ? $estimate->high : null,
            'penalty_currency' => $estimate->currency,
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            'penalty_rule_version_id' => $version->id,
            'penalty_exclusivity_group' => $risk->penalty_exclusivity_group ?? $version->rule?->exclusivity_group,
            'amount_unavailable_reason' => null,
        ])->save();

        // Which rule and never how much: the figure is gated and this trail is not.
        $this->audit->log(self::PENALTY_ESTIMATED, $risk, [
            'penalty_basis' => ['from' => null, 'to' => RiskVocabulary::ESTIMATED_FROM_A_RULE],
        ], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'legal_penalty_estimate_id' => (int) $estimate->id,
            'legal_rule_version_id' => (int) $version->id,
        ], $by);

        return $risk;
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

        /*
         * A person confirms a breach on what is known, so a condition nobody can settle stops them
         * and so does one that does not hold. An authority's own decision does not wait for this
         * platform's record to catch up with it: the document is named instead, and the trace keeps
         * saying what could not be settled here.
         */
        $weighed = $to === RiskVocabulary::ESTABLISHED ? $this->conditions->weighAgain($risk) : null;
        $open = blank($determiningDocument) ? RiskConditions::problemsWithConfirming($weighed) : [];

        if ($open !== []) {
            return [null, $open];
        }

        // Read before the write, because the history's whole value is the pair.
        $was = (string) $risk->determination;

        $risk->forceFill(array_filter([
            'determination' => $to,
            'attested_by' => $by->id,
            'attested_at' => CarbonImmutable::now(),
            'determining_document' => filled($determiningDocument) ? $determiningDocument : null,
            ...($weighed ?? []),
        ], static fn (mixed $value): bool => $value !== null))->save();

        $this->audit->log(self::PROMOTED, $risk, [
            'determination' => ['from' => $was, 'to' => $to],
        ], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'attested_by' => (int) $by->id,

            // That a document was cited, not what it says — the citation may name a counterparty.
            'cites_a_determining_document' => filled($determiningDocument),
            'evidence_count' => $risk->evidence()->count(),
            'conditions' => self::answerOf($risk),
        ], $by);

        return [$risk->fresh(), []];
    }

    /**
     * Name the approved rule this breaks, and check its conditions against the company's record.
     *
     * What is left out stays as it was, so that the same act with nothing in it is a second look
     * after somebody has recorded what was missing. Only while the risk is a possibility: what a
     * reviewer confirmed stays as they saw it.
     *
     * @param  array{legal_rule_version_id?: int|null, jurisdiction_id?: int|null, happened_on?: string|null, answers?: array<array-key, mixed>}  $said  a day or an answer sent empty is taken back
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function nameRule(LegalRisk $risk, array $said, User $by): array
    {
        if ($risk->isClosed()) {
            return [null, ['the_risk_is_closed']];
        }

        if ((string) $risk->determination !== RiskVocabulary::POSSIBLE) {
            return [null, ['a_confirmed_risk_keeps_its_rule']];
        }

        $before = self::answerOf($risk);
        $was = $risk->legal_rule_version_id === null ? null : (int) $risk->legal_rule_version_id;
        $versionId = (int) ($said['legal_rule_version_id'] ?? $was);
        $version = $versionId === 0 ? null : RiskConditions::version($versionId);

        if ($version === null) {
            return [null, [$versionId === 0 ? 'missing:legal_rule_version_id' : 'unknown:legal_rule_version_id']];
        }

        // A place is only ever added. One already on the risk is what everything else on it was
        // recorded under, and moving it would move the penalty to another country's law.
        $risk->jurisdiction_id ??= $said['jurisdiction_id'] ?? null;

        $kept = is_array($risk->conditions) && $versionId === $was ? $risk->conditions : [];
        $happenedOn = $said['happened_on'] ?? null;

        if (array_key_exists('happened_on', $said) && blank($happenedOn)) {
            // Taken back, and not merely left alone: the day is worked out again from the risk.
            $risk->conditions = [];
        }

        $refused = $this->conditions->whyNotThisRule($risk, $version, $happenedOn);

        if ($refused !== []) {
            return [null, $refused];
        }

        // One at a time, like the rest: whoever may not read an answer must not wipe it by saving.
        [$answers, $problems] = RiskConditions::readAnswers($version, [...($kept['answers'] ?? []), ...($said['answers'] ?? [])]);

        if ($problems !== []) {
            return [null, $problems];
        }

        $risk->forceFill([
            'legal_rule_version_id' => $versionId,
            ...$this->conditions->weigh($risk, $version, $happenedOn, $answers),
        ])->save();

        // Which rule and how it came out. Never what was answered: that can name people.
        $this->audit->log(self::RULE_CHECKED, $risk, [
            'conditions' => ['from' => $before, 'to' => self::answerOf($risk)],
        ], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'legal_rule_version_id' => $versionId,
            'legal_rule_version_id_before' => $was,
        ], $by);

        return [$risk->fresh(), []];
    }

    /** What the conditions of the rule it names came to, or null where they were never checked. */
    private static function answerOf(LegalRisk $risk): ?string
    {
        $answer = is_array($risk->condition_trace) ? ($risk->condition_trace['answer'] ?? null) : null;

        return in_array($answer, RiskConditions::STATES, true) ? $answer : null;
    }

    /**
     * Move the remediation along a declared edge — R21.12.
     *
     * Never into a closed state. That takes a second person, and {@see RiskClosure} is the way.
     *
     * @return array{0: LegalRisk|null, 1: list<string>}
     */
    public function moveRemediation(LegalRisk $risk, string $to, User $by): array
    {
        $from = (string) $risk->remediation_state;

        if (! RiskVocabulary::mayMoveTo($from, $to)) {
            return [null, ['cannot_move:'.$from.':'.$to]];
        }

        if (in_array($to, RiskVocabulary::CLOSED_STATES, true)) {
            return [null, ['closing_needs_an_approval']];
        }

        $risk->forceFill(['remediation_state' => $to])->save();

        $this->audit->log(self::REMEDIATION_MOVED, $risk, [
            'remediation_state' => ['from' => $from, 'to' => $to],
        ], ['legal_entity_id' => (int) $risk->legal_entity_id], $by);

        return [$risk->fresh(), []];
    }

    /**
     * What still stands between this risk and being closed this way, whoever is asking.
     *
     * Asked when the approval is requested and again when it is used, because a document can be
     * added to the required list, or a state changed, in the days between the two.
     *
     * @return list<string>
     */
    public function problemsWithClosing(LegalRisk $risk, string $to, ?string $note): array
    {
        if (! in_array($to, RiskVocabulary::CLOSED_STATES, true)) {
            return ['not_a_closing_state'];
        }

        $from = (string) $risk->remediation_state;

        if (! RiskVocabulary::mayMoveTo($from, $to)) {
            return ['cannot_move:'.$from.':'.$to];
        }

        if ($to === RiskVocabulary::WITHDRAWN && LegalRiskFine::query()->standing()->where('legal_risk_id', $risk->id)->where('amount', '>', 0)->exists()) {
            // Withdrawn says that it was never a risk, and an authority has said otherwise.
            return ['a_fine_stands_on_it'];
        }

        $required = is_array($risk->required_closure_documents) ? $risk->required_closure_documents : [];
        $attached = $risk->evidence()->pluck('kind')->all();
        $missing = array_values(array_filter(
            array_map(static fn (mixed $kind): string => (string) $kind, $required),
            static fn (string $kind): bool => ! in_array($kind, $attached, true),
        ));

        if ($missing !== []) {
            return array_map(static fn (string $kind): string => 'missing_document:'.$kind, $missing);
        }

        /*
         * Why it is resolved, or why it is being accepted, is the most useful thing in the row a
         * year later. A withdrawal is exempt because its reason is the withdrawal — it was never a
         * risk — and demanding a sentence for that would get a full stop typed.
         */
        return $to !== RiskVocabulary::WITHDRAWN && blank($note) ? ['missing:closure_note'] : [];
    }

    /**
     * Write the closure a second person approved — R21.13.
     *
     * Takes the approval itself and refuses one that is not this risk's or was not spent for it, so
     * that no caller can reach the closed states by holding a different piece of paper.
     */
    public function closeOn(LegalRisk $risk, Approval $approval, string $to, ?string $note, User $by): LegalRisk
    {
        if ((string) $approval->operation !== ApprovalOperation::RISK_CLOSE
            || (string) $approval->subject_type !== LegalRisk::class
            || (int) $approval->subject_id !== (int) $risk->id
            || ! $approval->wasConsumed()) {
            throw new LogicException('A risk is closed on the approval given for closing it.');
        }

        $from = (string) $risk->remediation_state;
        $digest = $this->evidenceDigest($risk);

        $risk->forceFill([
            'remediation_state' => $to,
            'closed_by' => $by->id,
            'closed_at' => CarbonImmutable::now(),
            'closure_note' => $note,
            'closure_evidence_digest' => $digest,
            'closure_approval_id' => $approval->id,
        ])->save();

        // The note is not recorded: it is the one piece of free text a closer writes, and free text
        // about a dispute names people. The digest is, because it is what a later reader checks the
        // closure against.
        $this->audit->log(self::CLOSED, $risk, [
            'remediation_state' => ['from' => $from, 'to' => $to],
        ], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'closed_by' => (int) $by->id,
            'approval_id' => (int) $approval->id,
            'approved_by' => $approval->decided_by === null ? null : (int) $approval->decided_by,
            'closure_evidence_digest' => $digest,
            'evidence_count' => $risk->evidence()->count(),
            'has_closure_note' => filled($note),
        ], $by);

        return $risk->fresh() ?? $risk;
    }

    /** That closing it was asked for, on the risk's own trail and not only on the approval's. */
    public function recordClosureRequest(LegalRisk $risk, Approval $approval, string $to, User $by): void
    {
        $this->audit->log(self::CLOSURE_REQUESTED, $risk, [], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'approval_id' => (int) $approval->id,
            'close_as' => $to,
            'evidence_digest' => $this->evidenceDigest($risk),
        ], $by);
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
            'citations',
            'penalty_amount', 'penalty_low', 'penalty_high', 'penalty_currency', 'penalty_basis',
            'penalty_exclusivity_group', 'legal_obligation_id',
            'financial_impact', 'financial_impact_currency', 'amount_unavailable_reason',
            'detected_on', 'statutory_deadline',
            'responsible_user_id', 'remediation_plan', 'required_closure_documents',
        ];

        return array_intersect_key($attributes, array_flip($allowed));
    }
}
