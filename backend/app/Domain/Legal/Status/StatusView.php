<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Worded;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Closure;

/**
 * One obligation's status as a reader is owed it: the word, why, since when, and on what.
 *
 * Shared by every address that shows a status, so none of them can show the word on its own.
 */
final class StatusView
{
    /** Relations {@see self::summary()} reads, for a caller listing many. */
    public const LOADS = ['determinedByVersion.packVersion', 'liveOverride.requester:id,name', 'liveOverride.decider:id,name'];

    /** Relations {@see self::evidence()} reads. */
    public const EVIDENCE_LOADS = [
        'evidence.acceptedRuleVersion', 'evidence.file.attachment',
        'evidence.document:id,legal_entity_id,ai_attachment_id,classification,classification_method,title,title_ar,version,state',
        'evidence.recorder:id,name',
        'evidence.reviewer:id,name', 'evidence.holder:id,name', 'evidence.sourceVersion:id,legal_source_id,version_label,status',
    ];

    /** Nearer than this to its end, evidence is said to be running out. Chosen here, not by any law. */
    public const RUNNING_OUT_DAYS = 30;

    /** Why a rule's answer is what it is, in one sentence. The trace beside it holds every step. */
    public const APPLIES_BECAUSE = [
        'the_rule_names_everybody', 'its_conditions_are_met', 'its_conditions_are_not_met', FirstPeriod::OUTSIDE,
        'something_it_reads_is_missing', 'an_exemption_lets_it_go', 'recorded_by_hand', 'added_against_the_rule', 'added_where_the_rule_cannot_tell',
    ];

    /**
     * @param  array<string, mixed>|null  $trace  the stored reason: which step answered what
     * @return array{code: string, en: string, ar: string}
     */
    public static function appliesBecause(?string $applicability, ?array $trace, bool $byHand = false): array
    {
        return Worded::of('applies_because', match (true) {
            // On somebody's word. Where a rule describes the duty and answered otherwise, that is said too.
            $byHand && $applicability === 'yes' => match ($trace[LegalObligation::RULE_ANSWERED] ?? null) {
                'no' => 'added_against_the_rule',
                'unknown' => 'added_where_the_rule_cannot_tell',
                default => 'recorded_by_hand',
            },
            $applicability === 'yes' => ($trace['trace']['reason'] ?? null) === 'always' ? 'the_rule_names_everybody' : 'its_conditions_are_met',
            $applicability === 'no' => ($trace[LegalObligation::NOT_ASKED] ?? null) === FirstPeriod::OUTSIDE ? FirstPeriod::OUTSIDE : 'its_conditions_are_not_met',
            $applicability === 'exempt' => 'an_exemption_lets_it_go',
            default => 'something_it_reads_is_missing',
        });
    }

    /**
     * @param  string|null  $today  the day it is where the duty is owed, where the caller has it already
     * @return array<string, mixed>
     */
    public static function summary(LegalObligation $obligation, ?string $today = null): array
    {
        $version = $obligation->determinedByVersion;
        $standing = RuleStanding::of($obligation, $version, $today);
        $override = $obligation->liveOverride;

        return [
            'status' => (string) $obligation->compliance_status,
            'label' => LegalObligation::LABELS[$obligation->compliance_status],
            'because' => StatusJudgement::explain($obligation->saysWhy()),
            'since' => $obligation->status_since?->toIso8601String(),
            // Beside the status and not instead of it, so an opinion can never pass for a result.
            'worked_out_status' => $obligation->computed_status,
            'worked_out_because' => $obligation->status_because === null ? null : StatusJudgement::explain((string) $obligation->status_because),
            'override' => $override === null ? null : self::override($override),
            'rule_version' => $version === null ? null : self::version($version),
            'rule_approval_state' => ['code' => $standing] + RuleStanding::describe($standing),
        ];
    }

    /**
     * Every piece of evidence, with whether it still proves anything today.
     *
     * @param  Closure(LegalObligationEvidence): array<string, mixed>  $opens  what the piece leads to, as this reader may be told
     * @return list<array<string, mixed>>
     */
    public static function evidence(LegalObligation $obligation, string $today, Closure $opens): array
    {
        return $obligation->evidence
            ->sortByDesc(static fn (LegalObligationEvidence $record): array => [
                $record->occurred_on?->toDateString() ?? $record->recorded_at?->toDateString(), $record->id,
            ])
            ->map(static fn (LegalObligationEvidence $record): array => self::proof($record, $obligation, $today) + ($to = $opens($record)) + [
                'reference' => $record->reference,
                'description' => $record->description,
                'recorded_at' => $record->recorded_at?->toJSON(),
                'recorded_by' => $record->recorder?->name,
                'review_note' => $record->review_note,
                'version' => (int) $record->version,
                'replaces_id' => $record->replaces_id === null ? null : (int) $record->replaces_id,
                'accepted_rule_version_id' => $record->accepted_rule_version_id === null ? null : (int) $record->accepted_rule_version_id,
                // Not for a reader who is not told that this paper exists.
                'legal_document_id' => $record->document === null ? null : (int) $record->document->id,
                // By it somebody with a file in hand could tell that this is the paper, so it goes with the paper.
                'sha256' => $record->legal_document_id !== null && ($to['document']['withheld'] ?? true) ? null : $record->sha256,
                'source_version' => $record->sourceVersion === null ? null : [
                    'id' => (int) $record->sourceVersion->id,
                    'version_label' => $record->sourceVersion->version_label,
                    'status' => $record->sourceVersion->status,
                ],
                // Whether it comes from outside this platform. A receipt from an authority and a
                // note somebody typed are both evidence, and a reader is owed the difference.
                'is_independent' => $record->isIndependent(),
                'legal_hold' => $record->legal_hold,
                'legal_hold_reason' => $record->legal_hold ? $record->legal_hold_reason : null,
                'legal_hold_by' => $record->legal_hold ? $record->holder?->name : null,
            ])
            ->values()
            ->all();
    }

    /**
     * The one piece the status rests on, or the one that would have carried it and no longer does.
     *
     * Its dates, its origin and its standing. What it says is read on the obligation itself.
     *
     * @return array<string, mixed>|null
     */
    public static function restsOn(LegalObligation $obligation, string $today): ?array
    {
        $accepted = $obligation->evidence
            ->where('review_state', LegalObligationEvidence::ACCEPTED)
            ->sortBy(static fn (LegalObligationEvidence $record): array => [
                EvidenceStanding::of($record, $obligation, $today) === EvidenceStanding::STANDS,
                $record->occurred_on?->toDateString() ?? $record->recorded_at?->toDateString(),
                $record->id,
            ])
            ->last();

        return $accepted instanceof LegalObligationEvidence ? self::proof($accepted, $obligation, $today) : null;
    }

    /** @return array<string, mixed> */
    private static function proof(LegalObligationEvidence $record, LegalObligation $obligation, string $today): array
    {
        $standing = EvidenceStanding::of($record, $obligation, $today);
        $on = $record->occurred_on?->toDateString() ?? $record->recorded_at?->toDateString();
        $daysLeft = $record->valid_until === null
            ? null
            : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($record->valid_until->toDateString()), false);

        return [
            'id' => (int) $record->id,
            'kind' => (string) $record->kind,
            'shows' => (string) $record->shows,
            'provenance' => (string) $record->provenance,
            'occurred_on' => $record->occurred_on?->toDateString(),
            'valid_until' => $record->valid_until?->toDateString(),
            'standing' => ['code' => $standing] + EvidenceStanding::describe($standing),
            'freshness' => [
                'age_days' => $on === null ? null : max(0, (int) CarbonImmutable::parse($on)->diffInDays(CarbonImmutable::parse($today), false)),
                // Null where the evidence states no end: it was not said to last, or not to.
                'days_left' => $daysLeft,
                'running_out' => $daysLeft !== null && $daysLeft >= 0 && $daysLeft <= self::RUNNING_OUT_DAYS,
            ],
            'review_state' => (string) $record->review_state,
            'reviewed_by' => $record->reviewer?->name,
            'reviewed_at' => $record->reviewed_at?->toIso8601String(),
            'accepted_by_its_recorder' => $record->wasAcceptedByItsRecorder(),
        ];
    }

    /** @return array<string, mixed> */
    public static function override(LegalObligationOverride $override): array
    {
        return [
            'id' => (int) $override->id,
            'overridden_from' => (string) $override->overridden_from,
            'status' => (string) $override->status,
            'reason' => (string) $override->override_reason,
            'state' => (string) $override->state,
            'requested_by' => $override->requester?->name,
            'requested_at' => $override->created_at?->toIso8601String(),
            'decided_by' => $override->decider?->name,
            'decided_at' => $override->decided_at?->toIso8601String(),
            'until' => $override->until?->toDateString(),
            'ended_at' => $override->ended_at?->toIso8601String(),
            'ended_because' => $override->ended_because,
            'approval_id' => $override->approval_id === null ? null : (int) $override->approval_id,
        ];
    }

    /** @return array<string, mixed> */
    public static function version(LegalRuleVersion $version): array
    {
        return [
            'id' => (int) $version->id,
            'legal_rule_id' => (int) $version->legal_rule_id,
            'version_label' => $version->version_label,
            'status' => $version->status,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
        ];
    }
}
