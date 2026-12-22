<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * What one reader may do to a period as it stands, and what is waiting for a decision.
 *
 * Told to the page rather than worked out there: who may review depends on who was named, and what
 * may be asked depends on what already stands. Every act is checked again when it is done.
 */
final readonly class ClosingOffers
{
    public function __construct(private ApprovalGate $gate) {}

    /**
     * @param  array<string, mixed>  $readiness
     * @return array{waiting: array<string, mixed>|null, may: array<string, mixed>}
     */
    public function for(ClosingPeriod $period, array $readiness, User $reader): array
    {
        $waiting = Approval::query()
            ->forSubject($period->approvalSubjectType(), (int) $period->id)
            ->pending()
            ->with('requester')
            ->orderByDesc('id')
            ->first();

        $signed = $readiness['state'] === ClosingReadiness::APPROVAL_RECORDED;
        $reviewed = $readiness['state'] === ClosingReadiness::REVIEW_RECORDED;
        $works = ! $signed && $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);

        return [
            'waiting' => $waiting === null ? null : [
                'id' => (int) $waiting->id,
                'stage' => $waiting->operation === ClosingApproval::APPROVE ? 'approval' : 'review',
                'digest' => (string) $waiting->payload_digest,
                'requested_by' => $waiting->requester?->signInLabel(),
                'requested_at' => $waiting->requested_at?->toIso8601String(),
                // The period has moved since it was asked about: it can be sent back and not signed.
                'overtaken' => ! hash_equals((string) $waiting->subject_version, (string) $readiness['source_fingerprint']),
                'may_decide' => $this->gate->mayDecideThis($reader, $waiting),
            ],
            'may' => [
                'work' => $works,
                // Each step costs what the figure behind it costs, and nothing else.
                'steps' => $signed ? [] : array_keys(array_filter(
                    ChecklistRegistry::forScope((string) $period->scope),
                    static fn (ChecklistItem $item): bool => ChecklistRegistry::mayComplete($reader, $item),
                )),
                'request_review' => $works && $waiting === null && ! $reviewed,
                'request_approval' => $works && $waiting === null && $reviewed
                    && in_array((string) $period->status, ClosingLifecycle::approvable(), true),
                'reopen' => $period->isApproved() && $reader->hasPermission(Permissions::LEGAL_APPROVE_CLOSING),
            ],
        ];
    }
}
