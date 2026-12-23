<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * Letting an adviser in, at the moment somebody says yes to the exact terms.
 *
 * The terms are looked at again then. Between the two whoever asked may have lost what they were
 * handing on, the last day may have passed, or the adviser may have been engaged another way.
 */
final class EngagementDecision implements DecisionRule
{
    public function __construct(
        private readonly EngagementDesk $desk,
        private readonly ApprovalGate $gate,
        private readonly AuditLogger $audit,
    ) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        $entity = LegalEntity::query()->find($request->legal_entity_id);
        $asked = User::query()->find($request->requested_by);
        $adviser = User::query()->find($request->subject_id);

        if ($entity === null || $adviser === null || ! $adviser->is_active || ! $adviser->isFromOutside()) {
            return ['unknown:subject'];
        }

        // Asked and approved by somebody who may no longer open it to anybody is approved by nobody.
        if ($asked === null) {
            return ['not_yours_to_hand_on'];
        }

        // Its first day may have come while it waited. It begins at the yes then, never before it.
        return array_values(array_diff(
            $this->desk->problems($asked, $entity, EngagementTerms::read((array) $request->payload)),
            ['begins_in_the_past'],
        ));
    }

    public function decided(Approval $decided, User $by): void
    {
        if (! $decided->isApproved()) {
            return;
        }

        $engagement = $this->desk->write($decided);
        $this->gate->consume(ApprovalOperation::ADVISER_ENGAGE, (int) $decided->id, $by, (array) $decided->payload, 'engagement:'.$engagement->id);

        $terms = EngagementTerms::read((array) $decided->payload);
        $this->audit->log(EngagementDesk::GIVEN, $engagement->user, [], $this->desk->said($engagement->legalEntity, $terms) + [
            'engagement_id' => (int) $engagement->id,
            'approval_id' => (int) $decided->id,
            'asked_by' => (int) $decided->requested_by,
            'replaces' => $engagement->replaces_id === null ? null : (int) $engagement->replaces_id,
        ], $by);
    }
}
