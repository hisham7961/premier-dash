<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\Sight;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Who;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What a message or a meeting points to instead of repeating it: a result, a piece of work, something the office knows,
 * a meeting. Whoever sends it has to be able to open it, and whoever opens it is asked again at that moment. Where
 * they may not, they are told that something is withheld, and not what.
 */
final readonly class WhatItPointsTo
{
    /** @var list<string> */
    public const KINDS = ['result', 'order', 'knowledge', 'meeting'];

    /**
     * Those of the list that whoever sends it cannot open. Of an employee it is asked under its own ceiling.
     *
     * @param  list<array{kind: string, id: int}>  $refs
     * @return list<string>
     */
    public function problems(array $refs, ActingFor $by): array
    {
        return match (true) {
            count($refs) > (int) config('premier.workforce.talk.references') => ['too_many_references'],
            array_any($refs, fn (array $one): bool => ! in_array($one['kind'] ?? null, self::KINDS, true) || ! $this->isOpen($one, $by->user, $by->deployment)) => ['reference_not_found'],
            default => [],
        };
    }

    /**
     * How many of them whoever receives it could not open today.
     *
     * @param  list<array{kind: string, id: int}>  $refs
     */
    public function withheldFrom(array $refs, User $person, ?WorkforceDeployment $employee): int
    {
        return count(array_filter($refs, fn (array $one): bool => ! $this->isOpen($one, $person, $employee)));
    }

    /**
     * @param  list<array{kind: string, id: int}>  $refs
     * @return list<array<string, mixed>> as this reader may be told of them
     */
    public function shown(array $refs, User $reader, ?WorkforceDeployment $employee = null): array
    {
        return array_map(function (array $one) use ($reader, $employee): array {
            $found = $this->isOpen($one, $reader, $employee) ? $this->find($one, $reader) : null;

            return $found === null ? ['kind' => 'withheld', 'id' => null, 'title' => null, 'state' => null, 'to' => null] : ['kind' => $one['kind'], 'id' => (int) $found->getKey()] + self::told($found);
        }, $refs);
    }

    /** @param  array{kind: string, id: int}  $one */
    private function isOpen(array $one, User $reader, ?WorkforceDeployment $employee): bool
    {
        $found = $this->find($one, $reader);

        return $found !== null && self::holds($reader, $employee, match (true) {
            $found instanceof WorkforceDeliverable => [...$found->needs, ...($found->order->needs ?? [])],
            $found instanceof WorkforceOrder, $found instanceof WorkforceKnowledge => $found->needs,
            default => [],
        });
    }

    /**
     * Whether a person, and the employee that works for them, hold these rights.
     *
     * @param  list<string>  $needs
     */
    public static function holds(User $person, ?WorkforceDeployment $employee, array $needs): bool
    {
        $office = $employee === null ? app(OfficeContext::class)->office() : $employee->office()->withoutGlobalScopes()->first();

        return $needs === [] || ($office instanceof WorkforceOffice && array_diff($needs, $person->actsAsOwner() ? $needs : OfficesInReach::heldAt($person, (int) $office->id)) === []
            && ($employee === null || array_diff($needs, $employee->allowed((array) ($employee->version?->terms['permissions'] ?? []))) === []));
    }

    /** @param  array{kind: string, id: int}  $one */
    private function find(array $one, User $reader): WorkforceDeliverable|WorkforceOrder|WorkforceKnowledge|WorkforceMeeting|null
    {
        $id = (int) $one['id'];

        return match ($one['kind']) {
            'result' => WorkforceDeliverable::query()->whateverItNeeds()->with(['order' => static fn ($order) => $order->withoutGlobalScope(OfficeNeedsScope::class)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])])
                ->where('state', '<>', WorkforceDeliverable::KEPT_BACK)->whereIn('order_id', WorkforceOrder::query()->whateverItNeeds()->seenBy($reader)->select('id'))->find($id),
            'order' => WorkforceOrder::query()->whateverItNeeds()->seenBy($reader)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->find($id),
            'knowledge' => Sight::here()?->find($id),
            'meeting' => WorkforceMeeting::query()->whereIn('id', MeetingRights::openTo($reader)->select('id'))->find($id),
            default => null,
        };
    }

    /** @return array{title: string|null, state: string|null, to: string|null} */
    private static function told(WorkforceDeliverable|WorkforceOrder|WorkforceKnowledge|WorkforceMeeting $one): array
    {
        return match (true) {
            $one instanceof WorkforceDeliverable => ['title' => $one->order?->task?->title, 'state' => $one->state, 'to' => '/workforce/results/'.$one->id.'?office='.$one->office_id],
            $one instanceof WorkforceOrder => ['title' => $one->task?->title, 'state' => $one->stage->value, 'to' => Who::pageOfOrder($one)],
            $one instanceof WorkforceKnowledge => ['title' => mb_substr((string) $one->text, 0, 120), 'state' => $one->state, 'to' => '/workforce/memory/'.$one->id.'?office='.$one->office_id],
            default => ['title' => $one->subject, 'state' => $one->state, 'to' => MeetingRights::page($one)],
        };
    }
}
