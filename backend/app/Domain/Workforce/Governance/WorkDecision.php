<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\LooksAhead;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderMoves;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use RuntimeException;

/** A yes lets exactly this work go on, with this aim and in these hands. A no leaves it standing, with the reason. */
final readonly class WorkDecision implements DecisionRule, HoldsItsRecord, LooksAhead, NamesWhoPrepared, ToldOnlyToSome
{
    public const REFUSED = 'its_approval_was_refused';

    public function __construct(private OrderBoard $board, private AtTheGate $gate, private InItsOffice $inside, private OfficeTrail $trail) {}

    public function lookAhead(iterable $requests): void
    {
        WhatIsAsked::ahead($requests);
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $order = $this->order($request);

        return $order === null ? [] : array_values(array_unique(array_filter([(int) $order->asked_by_user_id, (int) $order->on_behalf_of])));
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $order = $this->order($request);

        return match (true) {
            $order === null => ['unknown:record'],
            // Nobody answers for work that is not open to them.
            WhatIsAsked::keepsFrom($order, $by) => ['not_permitted'],
            ! $this->isTheSame($order, $request) => ['state_moved'],
            default => $this->inside->whyNot($request, $by, static fn (WorkforceOffice $office): array => []),
        };
    }

    public function isKeptFrom(Approval $request, User $reader): bool
    {
        return WhatIsAsked::isKeptFrom($request, $reader);
    }

    public function hold(Approval $request): void
    {
        $order = $this->order($request);

        if ($order !== null) {
            OrderBoard::holdTheWorkOf((int) $order->office_id);
        }
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        $order = $this->order($request);

        return $order !== null && $this->isTheSame($order, $request) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by): void {
            $order = WorkforceOrder::query()->findOrFail($decided->subject_id);
            $yes = $decided->status === Approval::APPROVED;
            $problems = $order->stage !== Stage::NeedsApproval ? $this->board->answeredWhileItRests($order, $by, $yes, self::REFUSED, $decided->decision_note)
                : ($yes ? $this->board->move($order, Stage::Queued, Actor::person($by), facts: ['approval' => (int) $decided->id])
                : $this->board->move($order, Stage::Blocked, Actor::platform(), self::REFUSED, ['note' => $decided->decision_note]));

            // Kept: it was agreed to, and stands still for a reason that is on it.
            if ($problems !== [] && ! isset($problems['kept'])) {
                throw new RuntimeException('Work was decided at the gate and did not move: '.implode(', ', $problems));
            }

            $this->trail->write($yes ? 'workforce.work.approved' : 'workforce.work.refused', $office, $order, $by, ['approval' => (int) $decided->id, 'acts' => $decided->payload['acts'] ?? []]);
            $this->gate->answered($office, $decided, $by, ['deployment' => $order->deployment_id, 'order' => (int) $order->id]);
        });
    }

    private function isTheSame(WorkforceOrder $order, Approval $request): bool
    {
        // Laid by, it waits for the same yes as before.
        return ($order->stage === Stage::NeedsApproval || ($order->awaits === OrderMoves::APPROVAL && ! $order->stage->isSettled())) && (string) $order->plan_version === (string) $request->subject_version && ($request->payload['deployment'] ?? null) === $order->deployment_id
            && hash_equals((string) ($request->payload['aim'] ?? ''), trim((string) $order->input_digest));
    }

    /** Found whatever its reader holds: whether it is open to whoever answers is asked of that person. */
    private function order(Approval $request): ?WorkforceOrder
    {
        $order = WhatIsAsked::order((int) $request->subject_id);

        return $order !== null && (int) $order->office_id === (int) ($request->payload['office'] ?? 0) ? $order : null;
    }
}
