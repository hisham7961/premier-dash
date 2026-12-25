<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskSubjects;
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
        $gives = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_ASSIGN, $office);
        $stops = $gives || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_STOP, $office);
        $answersForIt = in_array($me, [$order->responsible_user_id, $order->on_behalf_of], true);
        $isTheirs = (int) $order->task?->assigned_to === $me;
        $byHand = $order->deployment_id === null && $order->task?->assigned_to !== null;
        $can = static fn (Stage $to): bool => OrderMoves::may($stage, $to, Actor::person($reader));

        return new self([
            'answer' => [$gives || $answersForIt || $order->asked_by_user_id === $me, $order->awaits === OrderMoves::ANSWER],
            'redirect' => [$gives || $answersForIt, $open],
            'reassign' => [$gives, $open],
            'pause' => [$stops || $answersForIt || $isTheirs, $can(Stage::Paused) || ($stage === Stage::Running && ! $byHand)],
            'go_on' => [$gives || $answersForIt || $isTheirs, $order->awaits === null && in_array($stage, [Stage::Draft, Stage::Planned, Stage::Paused, Stage::Blocked, Stage::Failed, Stage::Reopened], true)],
            'start' => [$isTheirs, $byHand && $stage === Stage::Queued],
            'finish' => [$isTheirs || $gives, $byHand && $open && $can(Stage::Closed)],
            'cancel' => [$stops || $answersForIt, $can(Stage::Cancelled) || in_array($stage, [Stage::Running, Stage::Stopping], true)],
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
