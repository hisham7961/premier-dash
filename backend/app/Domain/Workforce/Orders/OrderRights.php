<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What one person may do with one piece of work, and what of it can be done as it stands: whoever gives work in the
 * office, whoever answers for it, and whoever has it. A page offers the acts and every address asks the same again.
 */
final readonly class OrderRights
{
    public const NOT_YOURS = 'not_yours_to_do';

    public const NOT_NOW = 'this_cannot_happen_now';

    /** @param  array<string, array{0: bool, 1: bool}>  $acts  whether it is theirs to do, and whether it can happen now */
    private function __construct(private array $acts) {}

    public static function of(WorkforceOrder $order, User $reader, WorkforceOffice $office): self
    {
        $stage = $order->stage;
        $open = ! $stage->isSettled();
        $me = (int) $reader->id;
        $task = $order->task;
        // Work of another center is told and changed by whoever that center tells it to and lets change it. To halt an
        // employee stays with whoever may halt one here.
        $isOlder = $task !== null && $task->kind !== OrderWork::KIND;
        $isOpen = ! $isOlder || ! WorkIsAbout::to($reader)->isClosed($task);
        $isLet = $isOpen && (! $isOlder || WorkHolder::mayHandOn($reader, (string) $task->kind));
        $gives = $isLet && OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_ASSIGN, $office);
        $stops = $gives || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_STOP, $office);
        $isAnswerable = in_array($me, [$order->responsible_user_id, $order->on_behalf_of], true);
        $answersForIt = $isLet && $isAnswerable;
        $isTheirs = (int) $order->task?->assigned_to === $me;
        $byHand = $order->deployment_id === null && $order->task?->assigned_to !== null;
        $waitsForReview = $byHand && $stage === Stage::InReview && $order->reviewer_user_id !== null;
        $reviews = $waitsForReview && ! $isTheirs && $order->reviewer_user_id === $me;
        $isApproved = $order->awaits !== OrderMoves::APPROVAL;
        $isToConfirm = $stage === Stage::InReview && $order->stage_reason === OrderBoard::CONFIRMED_OUTSIDE;
        $can = static fn (Stage $to): bool => OrderMoves::may($stage, $to, Actor::person($reader));

        return new self([
            'answer' => [$gives || ($isOpen && ($isAnswerable || $order->asked_by_user_id === $me)), $open && $order->awaits === OrderMoves::ANSWER],
            'redirect' => [$gives || $answersForIt, $open],
            'reassign' => [$gives, $open],
            'pause' => [$stops || $answersForIt || $isTheirs, $can(Stage::Paused) || ($stage === Stage::Running && ! $byHand)],
            // With an approval still open it goes back to where that is asked. The reviewer sends back what was handed in.
            'go_on' => [$gives || $answersForIt || $isTheirs || $reviews, $reviews || ($order->awaits !== OrderMoves::ANSWER && in_array($stage, [Stage::Draft, Stage::Planned, Stage::Paused, Stage::Blocked, Stage::Failed, Stage::Reopened], true))],
            'start' => [$isTheirs, $byHand && $stage === Stage::Queued],
            'finish' => [$waitsForReview ? $reviews : ($isTheirs || $gives), $byHand && $open && $isApproved && $can(Stage::Closed) && ($order->reviewer_user_id === null || in_array($stage, [Stage::Queued, Stage::Running, Stage::InReview], true))],
            // Whoever was given it by somebody else says whether they do it, and asks.
            'accept' => [$isTheirs && ! $isAnswerable, $byHand && in_array($stage, [Stage::Queued, Stage::Waiting, Stage::Planned], true) && $isTheirs && $order->acceptedAt() === null],
            'decline' => [$isTheirs && ! $isAnswerable, $byHand && $stage !== Stage::InReview && $order->stage_reason !== OrderBoard::DECLINED && $can(Stage::Blocked)],
            'ask_back' => [$isTheirs && ! $isAnswerable, $byHand && $stage !== Stage::InReview && $order->awaits === null && $can(Stage::NeedsAnswer)],
            'attach' => [$gives || $answersForIt || $isTheirs, $open],
            // Bought, filed, signed or paid outside: said and shown by a person, whoever prepared it.
            'done_outside' => $isToConfirm ? [$gives || $answersForIt, true]
                : [$waitsForReview ? false : ($isTheirs || $gives), $byHand && $open && $isApproved && $can(Stage::Closed) && in_array($stage, [Stage::Queued, Stage::Running], true)],
            'cancel' => [$isLet && ($stops || $answersForIt), $can(Stage::Cancelled) || in_array($stage, [Stage::Running, Stage::Stopping], true)],
            'reopen' => [$gives || $answersForIt, $can(Stage::Reopened) && app(TaskSubjects::class)->kind((string) $order->task?->kind)?->opensAgain === true],
            'close' => [$gives || $answersForIt, $stage === Stage::Completed],
            'add_part' => [$gives, $open && $order->depth < (int) config('premier.workforce.ceilings.depth')],
            'needs' => [$gives, $open],
        ]);
    }

    /** @return list<string> */
    public function acts(): array
    {
        return array_keys(array_filter($this->acts, static fn (array $one): bool => $one[0] && $one[1]));
    }

    public function whyNot(string $act): ?string
    {
        return match (true) {
            ! $this->acts[$act][0] => self::NOT_YOURS,
            ! $this->acts[$act][1] => self::NOT_NOW,
            default => null,
        };
    }
}
