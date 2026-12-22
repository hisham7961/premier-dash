<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Risk\RiskClosure;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Approval;
use App\Models\LegalRisk;
use App\Models\User;

/**
 * A risk closed the only way one can be: asked for by one person, agreed to by another, then closed.
 *
 * The caller resolves the legal-entity scope first, as a request would have.
 */
trait ClosesARisk
{
    private function closeRisk(
        LegalRisk $risk,
        User $asker,
        User $approver,
        string $as = RiskVocabulary::ACCEPTED,
        ?string $note = 'Looked at and closed.',
    ): LegalRisk {
        $approval = $this->approvedClosure($risk, $asker, $approver, $as, $note);

        [$closed, $problems] = app(RiskClosure::class)->close($risk, (int) $approval->id, $asker);
        self::assertSame([], $problems, 'the closure was refused');

        /** @var LegalRisk $closed */
        return $closed;
    }

    private function approvedClosure(
        LegalRisk $risk,
        User $asker,
        User $approver,
        string $as = RiskVocabulary::ACCEPTED,
        ?string $note = 'Looked at and closed.',
    ): Approval {
        [$approval, $problems] = app(RiskClosure::class)->request($risk, $as, $note, $asker);
        self::assertSame([], $problems, 'the closure could not be asked for');

        /** @var Approval $approval */
        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $approver,
            (string) $approval->payload_digest,
        );
        self::assertSame([], $problems, 'the closure was not approved');

        /** @var Approval $decided */
        return $decided;
    }

    /**
     * The spent approval a closed risk has to name, for a fixture that writes the row already
     * closed because closing is not what the test is about.
     */
    private function spentClosure(int $legalEntityId, User $approver): int
    {
        $payload = ['fixture' => 'closure'];

        return (int) Approval::query()->create([
            'operation' => ApprovalOperation::RISK_CLOSE,
            'scope_kind' => Approval::SCOPE_LEGAL_ENTITY,
            'legal_entity_id' => $legalEntityId,
            'payload' => $payload,
            'payload_digest' => ApprovalDigest::of($payload),
            'status' => Approval::APPROVED,
            'requested_at' => now(),
            'decided_by' => $approver->id,
            'decided_at' => now(),
            'consumed_by' => $approver->id,
            'consumed_at' => now(),
        ])->id;
    }
}
