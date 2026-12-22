<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\User;

/**
 * Puts a wanted act to somebody who may say yes to it, on the one gate.
 *
 * A yes takes the act up: it opens the work for a person. It does not send, file, pay or sign, and it
 * is no approval of a letter, a sum or a file. Each of those is put together and approved by itself.
 */
final readonly class ActProposals
{
    public const ASKED = 'asked';

    /** The same request is waiting already. */
    public const WAITING = 'waiting';

    /** Somebody decided on exactly this before, and nothing about it has changed since. */
    public const DECIDED = 'decided';

    public const REFUSED = 'refused';

    public function __construct(private ApprovalGate $gate) {}

    /** @return array{state: string, approval_id: int|null, problems: list<string>} */
    public function put(WantedAct $act, User $by): array
    {
        $payload = $act->payload();
        $digest = ApprovalDigest::of($payload);
        $last = Approval::query()->where('idempotency_key', $act->key())->latest('id')->first();

        if ($last instanceof Approval && $last->payload_digest === $digest) {
            if ($last->isPending()) {
                return self::answer(self::WAITING, $last);
            }

            // Withdrawn is nobody's answer, so it may be asked again.
            if (in_array($last->status, Approval::DECIDED, true)) {
                return self::answer(self::DECIDED, $last);
            }
        } elseif ($last instanceof Approval && $last->isPending()) {
            // The day or the rule moved while it waited. What is on the table is not true any more.
            $this->gate->supersede((int) $last->id, $by);
        }

        [$asked, $problems] = $this->gate->request(
            ApprovalOperation::AI_PROPOSAL_ACCEPT, $by, $payload,
            companyId: $act->legalEntityId === null ? $act->companyId : null,
            legalEntityId: $act->legalEntityId,
            jurisdictionId: $act->jurisdictionId,
            subjectType: $act->about::class,
            subjectId: (int) $act->about->getKey(),
            subjectVersion: $act->standsAt,
            idempotencyKey: $act->key(),
        );

        return $asked === null
            ? ['state' => self::REFUSED, 'approval_id' => null, 'problems' => $problems]
            : self::answer(self::ASKED, $asked);
    }

    /** @return array{state: string, approval_id: int, problems: list<string>} */
    private static function answer(string $state, Approval $approval): array
    {
        return ['state' => $state, 'approval_id' => (int) $approval->id, 'problems' => []];
    }
}
