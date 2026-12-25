<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Contracts\StateMapping as Contract;
use App\Domain\Workforce\Orders\Stage;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceRun;
use DateTimeImmutable;

/**
 * Which row of {@see Seen} holds for somebody, out of {@see Records} and of nothing else: it asks no question of its
 * own and remembers nothing, so that the picture, the lists and the phone say the same.
 */
final readonly class StateMapping implements Contract
{
    /** Why somebody stands as they do, where no piece of work says it. Words in `workforce_office.why`. */
    public const A_LOOK_WAITS = 'a_look_waits_for_it';

    public const NOTHING_HEARD = 'nothing_heard';

    public const RESULT_IS_LOOKED_AT = 'its_result_is_looked_at';

    public function ofAnEmployee(WorkforceDeployment $deployment, User $reader): Stands
    {
        $records = OfficeRecords::of([WorkforceOffice::query()->with('members')->findOrFail($deployment->office_id)], $reader, (int) $deployment->id);
        $one = $records->employees->get($deployment->id);

        // One that is being prepared or was let go has no place in the house.
        return $one === null ? $this->stands(Seen::Suspended, 'employee_'.$deployment->state, $deployment->state_at) : $this->employee($one, $records);
    }

    public function ofAPerson(WorkforcePerson $person, User $reader): Stands
    {
        $records = OfficeRecords::of([WorkforceOffice::query()->with('members')->findOrFail($person->office_id)], $reader);

        return $this->person($person, $records);
    }

    public function employee(WorkforceDeployment $one, OfficeRecords $records): Stands
    {
        /** @var array<string, array{0: WorkforceOrder|null, 1: string|null}> $found */
        $found = [];

        foreach ($records->workOf($one) as $order) {
            [$seen, $why] = $this->ofWork($order, $one, $records);
            $before = $found[$seen->value][0] ?? null;

            // Of two that are alike the one that may be told of is told, and of these the later.
            if ($before === null || $records->isOpen($order) || ! $records->isOpen($before)) {
                $found[$seen->value] = [$order, $why];
            }
        }

        // It sits at the table while its part is worked on, and not because it was asked to come.
        if (($meeting = $records->meetingOf($one)) !== null && ($now = array_find([Seen::Works, Seen::ChecksItsResult, Seen::LooksAtAResult], static fn (Seen $seen): bool => isset($found[$seen->value]))) !== null) {
            return $this->withWork(Seen::InAMeeting, null, $found[$now->value][0], $records, new DateTimeImmutable($meeting['since']));
        }

        if (! $one->isSetToWork()) {
            $found[Seen::Suspended->value] = [null, 'employee_suspended'];
        } elseif (($why = $records->whyNotToday($one)) !== null) {
            $found[Seen::NotToday->value] = [null, $why];
        } elseif (($hold = $records->holdOver($one)) !== null) {
            // Whoever holds an employee holds all of its work: that is said, and none of the work.
            $found[Seen::Held->value] = [null, 'held_'.$hold->scope];
        }

        if ($records->hasToLook($one)) {
            $found[Seen::Queued->value] ??= [null, self::A_LOOK_WAITS];
        }

        foreach (Seen::cases() as $seen) {
            if (isset($found[$seen->value])) {
                [$order, $why] = $found[$seen->value];

                // A look at work that is closed to the reader is work like it, and no more is said of it.
                if ($why === self::A_LOOK_WAITS && ! $records->isLookOpen($one)) {
                    return new Stands($seen->state(), $seen->posture(), seen: $seen, isWithheld: true);
                }

                return $order === null
                    ? $this->stands($seen, $why, match ($seen) {
                        Seen::Suspended => $one->state_at,
                        Seen::Held => $records->holdOver($one)?->asked_at,
                        default => null,
                    })
                    : $this->withWork($seen, $why, $order, $records);
            }
        }

        return $this->stands(Seen::Free, null, null);
    }

    /**
     * Only what they set themselves, or what they began on the board. Whoever says that they are away is away,
     * whatever lies on their desk.
     */
    public function person(WorkforcePerson $one, OfficeRecords $records): Stands
    {
        if (($meeting = $records->meetingOf($one)) !== null) {
            return $this->stands(Seen::InAMeeting, null, new DateTimeImmutable($meeting['since']));
        }

        $said = $one->standsAs();
        $work = $records->doneByHand($one);

        return match (true) {
            $said === 'away' => $this->stands(Seen::PersonAway, 'says_away', $one->standing_at),
            $said === 'off' => $this->stands(Seen::PersonOff, 'says_off', $one->standing_at),
            $work !== [] => $this->withWork(Seen::PersonWorks, null, $work[array_key_last($work)], $records),
            $said === 'busy' => $this->stands(Seen::PersonBusy, 'says_busy', $one->standing_at),
            $said === 'available' => $this->stands(Seen::PersonFree, null, $one->standing_at),
            default => $this->stands(Seen::PersonNeverSaid, 'never_said', null),
        };
    }

    /** @return array{0: Seen, 1: string|null} what one piece of its work says of an employee, and why */
    private function ofWork(WorkforceOrder $order, WorkforceDeployment $one, OfficeRecords $records): array
    {
        $run = $records->runOf($order);
        $hold = $records->holdOver($one, $order);
        $reason = $order->stage_reason;

        if ($order->stage === Stage::Completed) {
            return [Seen::HandedIn, null];
        }

        if ($run !== null && in_array($run->state, [WorkforceRun::RUNNING, WorkforceRun::STOPPING], true)) {
            return match (true) {
                ! $run->isHeld() => [Seen::NothingHeard, self::NOTHING_HEARD],
                $run->state === WorkforceRun::STOPPING, $order->stage === Stage::Stopping, $hold !== null => [Seen::ComesToRest, $hold === null ? $reason : 'held_'.$hold->scope],
                $run->step_skill === 'review_work' => [Seen::LooksAtAResult, null],
                $run->step_kind === 'check' => [Seen::ChecksItsResult, null],
                default => [Seen::Works, null],
            };
        }

        return match (true) {
            $order->stage === Stage::InReview => [Seen::ResultIsLookedAt, self::RESULT_IS_LOOKED_AT],
            // The board says that it runs, and nobody holds it: there is no telling what became of it.
            in_array($order->stage, [Stage::Running, Stage::Stopping], true) => [Seen::NothingHeard, self::NOTHING_HEARD],
            $hold !== null => [in_array($hold->scope, [WorkforceHold::RUN, WorkforceHold::SCHEDULE], true) ? Seen::WorkIsHeld : Seen::Held, 'held_'.$hold->scope],
            $order->stage === Stage::NeedsApproval => [Seen::NeedsApproval, $reason],
            $order->stage === Stage::NeedsAnswer => [Seen::NeedsAnswer, $reason],
            $order->stage === Stage::Failed => [Seen::Failed, $reason],
            $order->stage === Stage::Blocked => [Seen::Blocked, $reason],
            $order->stage === Stage::Paused => [Seen::Paused, $reason],
            default => [Seen::Queued, $reason],
        };
    }

    private function withWork(Seen $seen, ?string $why, WorkforceOrder $order, OfficeRecords $records, ?DateTimeImmutable $since = null): Stands
    {
        // Work of which nothing may be told is shown as work, and not as somebody with nothing to do.
        if (! $records->isOpen($order)) {
            return new Stands($seen->state(), $seen->posture(), seen: $seen, isWithheld: true);
        }

        $run = $records->runOf($order);
        $isCounted = $run !== null && $run->steps_known !== null && $run->steps_known > 0;

        return new Stands(
            $seen->state(), $seen->posture(), $why, $since ?? ($run?->began_at !== null && $seen->isMoving() ? $run->began_at : $order->stage_at), (int) $order->id, $run?->step,
            $isCounted ? min($run->steps_done, $run->steps_known) : null, $isCounted ? $run->steps_known : null, $run?->heard_at, $seen,
        );
    }

    private function stands(Seen $seen, ?string $why, ?DateTimeImmutable $since): Stands
    {
        return new Stands($seen->state(), $seen->posture(), $why, $since, seen: $seen);
    }
}
