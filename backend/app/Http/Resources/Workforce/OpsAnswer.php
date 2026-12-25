<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\Methods;
use App\Models\User;
use App\Models\WorkforceHeard;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;

/** How what comes again and what was heard are told to one reader. */
final readonly class OpsAnswer
{
    public const WORDS = 'workforce_ops';

    public function __construct(private HoldBook $holds) {}

    /** @return array<string, mixed> */
    public function schedule(WorkforceSchedule $one, WorkforceOffice $office, User $reader): array
    {
        $hold = $one->state === WorkforceSchedule::ON ? $this->holds->standing($office, WorkforceHold::SCHEDULE, (int) $one->id) : null;
        $order = $one->lastOrder;

        return [
            'id' => (int) $one->id, 'does' => $one->does, 'names' => $one->names, 'purpose' => $one->purpose, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'for' => Who::person($one->behalf),
            'every' => $one->every, 'at' => $one->at, 'on_day' => $one->on_day, 'from_on' => $one->from_on?->toDateString(), 'zone' => $one->zone,
            'skill' => $one->skill_key, 'method' => $one->method_key === null ? null : ['key' => $one->method_key, 'names' => Methods::all()[$one->method_key]?->names ?? null], 'question' => $one->input['question'] ?? null, 'priority' => $one->priority,
            // Named by the terms of the employee: its hour may be moved here, what it does is changed with the terms.
            'of_the_terms' => $one->version_id !== null, 'proposed_by_the_employee' => $one->proposed_by !== null,
            'state' => $one->state, 'state_why' => self::why($one->state_why), 'paused' => $hold === null ? null : ['since' => $hold->created_at?->toIso8601String(), 'why' => $hold->reason],
            'next_at' => $hold === null ? $one->next_at?->toIso8601String() : null, 'waits' => self::why($one->waits_why),
            'last' => $one->last_slot === null ? null : [
                'slot' => $one->last_slot, 'came_to' => $one->last_came_to, 'why' => self::why($one->last_why), 'at' => $one->last_at?->toIso8601String(),
                'order' => $order === null ? null : self::orderOf($order, $reader),
            ],
            'missed_in_a_row' => $one->missed_in_a_row, 'seen' => $one->lock_version, 'may' => $this->may($one, $office, $reader, $hold !== null),
        ];
    }

    /** @return array<string, mixed> */
    public function heard(WorkforceHeard $one, User $reader): array
    {
        return [
            'id' => (int) $one->id, 'trigger' => ['key' => $one->trigger, 'names' => TriggerCatalogue::isKnown($one->trigger) ? TriggerCatalogue::names($one->trigger) : null], 'is_critical' => $one->is_critical,
            'happened_at' => $one->happened_at->toIso8601String(), 'heard_at' => $one->heard_at->toIso8601String(), 'state' => $one->state, 'why' => self::why($one->why), 'facts' => (object) $one->facts, 'of' => count($one->serves ?? []),
            'orders' => $one->orders === [] || $one->orders === null ? [] : WorkforceOrder::query()->whereKey($one->orders)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->get()->map(static fn (WorkforceOrder $order): array => self::orderOf($order, $reader))->all(),
        ];
    }

    /** @return array{key: string, en: string, ar: string}|null */
    public static function why(?string $key): ?array
    {
        return $key === null ? null : ['key' => $key, 'en' => WhyItStands::said($key, 'en') ?? (string) WhyItStands::said('another', 'en'), 'ar' => WhyItStands::said($key, 'ar') ?? (string) WhyItStands::said('another', 'ar')];
    }

    /** @return array{id: int, title: string|null, stage: string, to: string} */
    private static function orderOf(WorkforceOrder $order, User $reader): array
    {
        $task = $order->task()->withoutGlobalScopes()->first();

        return ['id' => (int) $order->id, 'title' => $task === null || WorkIsAbout::to($reader)->isClosed($task) ? null : (string) $task->title, 'stage' => $order->stage->value, 'to' => Who::pageOfOrder($order)];
    }

    /** @return list<string> */
    private function may(WorkforceSchedule $one, WorkforceOffice $office, User $reader, bool $isPaused): array
    {
        if (! OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_SCHEDULE, $office) || $one->state === WorkforceSchedule::ENDED) {
            return [];
        }

        return array_keys(array_filter([
            'change' => true, 'pause' => $one->state === WorkforceSchedule::ON && ! $isPaused, 'go_on' => $isPaused, 'turn_on' => $one->state !== WorkforceSchedule::ON, 'end' => $one->version_id === null,
        ]));
    }
}
