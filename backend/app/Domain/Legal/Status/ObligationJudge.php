<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\Rules\RuleExpression;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationException;
use App\Models\LegalObligationOverride;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Gathers what an obligation rests on, asks {@see StatusJudgement}, and writes down the answer.
 *
 * Every status an obligation has comes through here: after the engine evaluates it, after a piece of
 * evidence is recorded or decided, after an override, and once a day because dates pass and evidence
 * expires with nobody touching anything.
 *
 * It writes only when something changed. The status row, the history row and the audit row are one
 * transaction, so no reader can find a status whose grounds are not on record.
 */
final readonly class ObligationJudge
{
    /** Said by the platform. No law states how near is near, so the figure travels with the answer. */
    public static function nearDays(): int
    {
        return max(0, (int) config('premier.legal.at_risk_days', 14));
    }

    public function __construct(
        private AuditLogger $audit,
        private EntityClock $clock,
    ) {}

    /**
     * Work the status out again and record it where it changed.
     *
     * `$on` is the calendar day to judge for, and the entity's own today when none is given.
     * `$determined` is what the caller has just worked out about the obligation itself. It is
     * written in the same UPDATE as the status, because some pairs of the two are refused by the
     * database and there must be no moment in between. The row returned answers `wasChanged()`.
     *
     * @param  array<string, mixed>  $determined
     */
    public function judge(
        LegalObligation $obligation,
        string $cause,
        ?User $by = null,
        ?string $on = null,
        ?string $reason = null,
        array $determined = [],
    ): LegalObligation {
        return DB::transaction(function () use ($obligation, $cause, $by, $on, $reason, $determined): LegalObligation {
            $row = LegalObligation::query()->whereKey($obligation->id)->lockForUpdate()->first();

            if (! $row instanceof LegalObligation) {
                return $obligation;
            }

            $before = (string) $row->compliance_status;
            $wasComputed = $row->computed_status;

            $row->forceFill($determined);

            $today = $on ?? $this->clock->dayFor($row);
            $basis = $this->basisOf($row, $today);
            $judged = StatusJudgement::of($basis);
            $override = $this->standingOverride($row, $judged, $today);
            $status = $override instanceof LegalObligationOverride ? $override->status : $judged->status;

            $row->forceFill([
                'computed_status' => $judged->status,
                'compliance_status' => $status,
                'status_because' => $judged->because,
            ]);

            if ($status !== $before || $row->status_since === null) {
                $row->status_since = CarbonImmutable::now();
            }

            if ($row->isDirty()) {
                $row->save();
            }

            $this->keep($row, $basis, $judged, $override, $cause, $by);

            // The first answer an obligation is given is its first history row, not a transition.
            if ($status !== $before && ! ($cause === LegalObligationEvaluation::FIRST && $wasComputed === null)) {
                $this->audit->log(
                    'obligation.status_changed',
                    $row,
                    ['compliance_status' => ['from' => $before, 'to' => $status]],
                    array_filter([
                        'because' => $override instanceof LegalObligationOverride ? 'an_approved_override' : $judged->because,
                        'reason' => $reason ?? $override?->override_reason,
                        'cause' => $cause,
                        'worked_out' => $judged->status,
                        'legal_entity_id' => (int) $row->legal_entity_id,
                        'obligation_key' => $row->obligation_key,
                        'period_key' => $row->period_key,
                    ], static fn (mixed $value): bool => $value !== null),
                    $by,
                    self::companyOf($row),
                );
            }

            return $row;
        });
    }

    /** What the obligation rests on, as of a day. Read here and nowhere else. */
    public function basisOf(LegalObligation $obligation, string $today): StatusBasis
    {
        $obligation->loadMissing([
            'determinedByVersion.packVersion',
            'evidence.acceptedRuleVersion',
            'evidence.file.attachment',
        ]);

        return new StatusBasis(
            applicability: (string) $obligation->applicability,
            rule: RuleStanding::of($obligation, $obligation->determinedByVersion, $today),
            today: $today,
            dueOn: $obligation->due_on?->toDateString(),
            evidence: $obligation->evidence
                ->sortBy('id')
                ->map(static fn (LegalObligationEvidence $record): array => [
                    'id' => (int) $record->id,
                    'version' => (int) $record->version,
                    'shows' => (string) $record->shows,
                    'standing' => EvidenceStanding::of($record, $obligation, $today),
                    'on' => (string) ($record->occurred_on?->toDateString() ?? $record->recorded_at?->toDateString()),
                ])
                ->values()
                ->all(),
            indication: $obligation->indication === null ? null : (string) $obligation->indication,
            nearDays: self::nearDays(),
            isUntold: $obligation->looked_back_on !== null && $obligation->owner_id === null
                && $obligation->lifecycle_state === LegalObligation::DRAFT && $obligation->evidence->isEmpty(),
        );
    }

    /**
     * The company an audit row about this obligation belongs to: the entity's, where it has one.
     *
     * Null where it has several, since the row is about the entity and naming one of its companies
     * would file it under a business it is not especially about. The entity is always in the context.
     */
    public static function companyOf(LegalObligation $obligation): ?int
    {
        // A duty closed by a rule arrives without its entity, and asking for it unloaded is refused outside production.
        $companies = $obligation->loadMissing('legalEntity')->legalEntity?->linkedCompanyIds() ?? [];

        return count($companies) === 1 ? $companies[0] : null;
    }

    /**
     * The override that stands, having ended one whose moment has gone.
     *
     * It was a judgement about a particular worked-out status. When that status moves the situation
     * is a different one, and an old opinion must not sit on top of new evidence.
     */
    private function standingOverride(LegalObligation $row, StatusJudgement $judged, string $today): ?LegalObligationOverride
    {
        $override = LegalObligationOverride::query()
            ->where('legal_obligation_id', $row->id)
            ->where('state', LegalObligationOverride::IN_FORCE)
            ->first();

        if (! $override instanceof LegalObligationOverride) {
            return null;
        }

        $ended = match (true) {
            $override->until !== null && $override->until->toDateString() < $today => LegalObligationOverride::TIME_RAN_OUT,
            $override->overridden_from !== $judged->status => LegalObligationOverride::STATUS_MOVED,
            default => null,
        };

        if ($ended === null) {
            return $override;
        }

        $override->forceFill([
            'state' => LegalObligationOverride::ENDED,
            'ended_at' => CarbonImmutable::now(),
            'ended_because' => $ended,
        ])->save();

        return null;
    }

    /** One history row, where this answer or its grounds differ from the last one kept. */
    private function keep(
        LegalObligation $row,
        StatusBasis $basis,
        StatusJudgement $judged,
        ?LegalObligationOverride $override,
        string $cause,
        ?User $by,
    ): void {
        $lines = LegalObligationContribution::query()
            ->with('ruleVersion')
            ->where('legal_obligation_id', $row->id)
            ->orderBy('id')
            ->get();

        $rules = $lines->map(static fn (LegalObligationContribution $line): array => [
            'contribution_id' => (int) $line->id,
            'rule_version_id' => (int) $line->legal_rule_version_id,
            'says' => $line->ruleVersion?->saying(),
            'activity_code' => (string) $line->activity_code,
            'answered' => (string) $line->applicability,
            'reasoned' => EvaluationReplay::reasoning($line->applicability_reason ?? []),
            // What decided it beside the rule's own conditions is no answer of theirs: whether a thing
            // was the first of its kind, or whether a return had begun.
            ...array_filter([
                'doubt' => $line->applicability_reason['event']['doubt'] ?? $line->applicability_reason[LegalObligation::LEFT_OPEN_BY] ?? null,
                'not_asked' => $line->applicability_reason[LegalObligation::NOT_ASKED] ?? null,
            ]),
            'facts_read' => $line->facts_read ?? [],
        ])->values()->all();

        $exemptions = LegalObligationException::query()
            ->where('legal_obligation_id', $row->id)
            ->where('is_full', true)
            ->whereNull('ended_on')
            ->orderBy('id')
            ->get(['id', 'legal_rule_version_id'])
            ->map(static fn (LegalObligationException $exemption): array => [
                'id' => (int) $exemption->id,
                'rule_version_id' => (int) $exemption->legal_rule_version_id,
            ])->all();

        // Everything that would make this a different answer or the same answer on different
        // grounds. The day is left out, or every day would be a new row, and so are the steps: a
        // turnover that moved by one invoice walks the same path to the same answer.
        $digest = RuleExpression::digest([
            'edition' => StatusJudgement::EDITION,
            'judged' => [$judged->status, $judged->because, $row->compliance_status],
            'basis' => array_diff_key($basis->toArray(), ['today' => 1, 'near_days' => 1]),
            'rule_version_id' => $row->determined_rule_version_id,
            'rules' => array_map(static fn (array $rule): array => array_diff_key($rule, ['reasoned' => 1]), $rules),
            'exemptions' => $exemptions,
            'override_id' => $override?->id,
        ]);

        $last = LegalObligationEvaluation::query()
            ->where('legal_obligation_id', $row->id)
            ->orderByDesc('sequence')
            ->first(['id', 'sequence', 'basis_digest']);

        if ($last instanceof LegalObligationEvaluation && $last->basis_digest === $digest) {
            return;
        }

        LegalObligationEvaluation::query()->create([
            'legal_obligation_id' => $row->id,
            'legal_entity_id' => $row->legal_entity_id,
            'sequence' => ($last?->sequence ?? 0) + 1,
            'evaluated_at' => CarbonImmutable::now(),
            'judged_on' => $basis->today,
            'cause' => $last === null && $cause === LegalObligationEvaluation::SCHEDULED ? LegalObligationEvaluation::FIRST : $cause,
            'caused_by' => $by?->id,
            'applicability' => $row->applicability,
            'computed_status' => $judged->status,
            'compliance_status' => $row->compliance_status,
            'status_because' => $judged->because,
            'period_key' => $row->period_key,
            'due_on' => $row->due_on?->toDateString(),
            'rule_version_id' => $row->determined_rule_version_id,
            'basis' => [
                'edition' => StatusJudgement::EDITION,
                ...$basis->toArray(),
                'rules' => $rules,
                'exemptions' => $exemptions,
                'override_id' => $override?->id,
            ],
            'inputs_sealed' => self::seal($lines->all()),
            'basis_digest' => $digest,
        ]);
    }

    /**
     * What every contributing rule read, in one sealed box.
     *
     * @param  array<int, LegalObligationContribution>  $lines
     */
    private static function seal(array $lines): ?string
    {
        $inputs = [];

        foreach ($lines as $line) {
            $read = self::open($line->inputs_sealed);

            if ($read !== null) {
                $inputs[(string) $line->id] = $read;
            }
        }

        return $inputs === [] ? null : self::close($inputs);
    }

    /** @param  array<string, mixed>  $read */
    public static function close(array $read): string
    {
        return Crypt::encryptString((string) json_encode($read, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string, mixed>|null */
    public static function open(?string $sealed): ?array
    {
        if ($sealed === null) {
            return null;
        }

        try {
            $read = json_decode(Crypt::decryptString($sealed), true);
        } catch (DecryptException) {
            // Sealed under a key this installation no longer has. The history stands; only the
            // replay is lost, and it says so.
            return null;
        }

        return is_array($read) ? $read : null;
    }
}
