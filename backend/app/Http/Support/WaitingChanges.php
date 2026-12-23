<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Approvals\ApprovalGate;
use App\Http\Support\Requests\RequestInWords;
use App\Http\Support\Requests\Said;
use App\Models\Approval;
use App\Models\User;

/**
 * Changes that were asked for and hold nothing yet, on the page of what they would change.
 *
 * Whoever opens the page reads what it says now and what it would say, and decides there where the
 * decision is theirs. It is the same request as on the approvals page, said in the same words.
 */
final readonly class WaitingChanges
{
    public function __construct(
        private ApprovalGate $gate,
        private RequestInWords $words,
    ) {}

    /**
     * @param  iterable<Approval>  $requests
     * @param  bool  $inWords  what is asked, line by line. A page that shows the thing itself beside it needs none
     * @return list<array<string, mixed>>
     */
    public function of(iterable $requests, User $reader, bool $inWords = true): array
    {
        $said = [];

        foreach ($requests as $one) {
            $mine = (int) $one->requested_by === (int) $reader->id;
            $mayDecide = $this->gate->mayAnswer($reader, $one);
            $said[] = [
                'id' => (int) $one->id,
                'operation' => (string) $one->operation,
                'operation_label' => Said::listed('legal.approval_operation', (string) $one->operation),
                'subject_id' => $one->subject_id === null ? null : (int) $one->subject_id,
                'status' => (string) $one->status,
                // What a decision is bound to: if the request says anything else by then, the decision is refused.
                'payload_digest' => (string) $one->payload_digest,
                'summary' => $inWords ? $this->words->of($one, (array) $one->payload, $reader) : null,
                'requested_by' => $one->requester?->name,
                'requested_at' => $one->requested_at?->toIso8601String(),
                'request_note' => $one->request_note,
                'is_mine' => $mine,
                'may_decide' => $mayDecide,
                'may_withdraw' => $one->isPending() && ($mine || $this->gate->holdsItsPermission($reader, $one)),
                // Said beside the button that is not there: their permission is not what stops them.
                'needs_somebody_else' => $mine && ! $mayDecide && $this->gate->holdsItsPermission($reader, $one),
                // And where it is, by its name, so that whoever waits knows whom to ask.
                'why_not_yours' => MissingPermission::field($this->gate->permissionMissingFor($reader, $one), $reader),
            ];
        }

        return $said;
    }
}
