<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\Methods;
use App\Http\Support\Words;
use App\Models\StrategyIncident;
use App\Models\User;
use App\Models\WorkforceHeard;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use App\Models\WorkforceSchedule;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/** How what comes again and what was heard are told to one reader. */
final readonly class OpsAnswer
{
    public const WORDS = 'workforce_ops';

    public function __construct(private WaysOut $ways, private Triggers $triggers) {}

    /**
     * Of one office, each with its employee, its last work and whatever holds it, asked for all at once.
     *
     * @param  iterable<WorkforceSchedule>  $some
     * @return list<array<string, mixed>>
     */
    public function schedules(iterable $some, WorkforceOffice $office, User $reader): array
    {
        $all = (new Rows($some instanceof Collection ? $some->all() : [...$some]))->loadMissing(['deployment.employee', 'deployment.department', 'behalf:id,name', 'lastOrder.task' => self::anyTask(...), 'lastProject']);
        $holds = WorkforceHold::query()->where('office_id', $office->id)->where('scope', WorkforceHold::SCHEDULE)->whereNull('lifted_at')->whereIn('schedule_id', $all->modelKeys())->get()->keyBy('schedule_id');
        $about = WorkIsAbout::to($reader)->ahead($all->pluck('lastOrder.task'));

        return $all->map(fn (WorkforceSchedule $one): array => $this->line($one, $office, $reader, $one->state === WorkforceSchedule::ON ? $holds->get($one->id) : null, $about))->values()->all();
    }

    /** @return array<string, mixed> */
    private function line(WorkforceSchedule $one, WorkforceOffice $office, User $reader, ?WorkforceHold $hold, WorkIsAbout $about): array
    {
        // A time that was missed or refused became no work. The schedule still holds that of an earlier time.
        $cameToWork = ! in_array($one->last_came_to, ['missed', 'refused'], true);
        $order = $cameToWork ? $one->lastOrder : null;
        $next = $hold === null ? $one->next_at : null;

        return [
            'id' => (int) $one->id, 'does' => $one->does, 'names' => $one->names, 'purpose' => $one->purpose, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'for' => Who::person($one->behalf),
            'every' => $one->every, 'at' => $one->at, 'on_day' => $one->on_day, 'from_on' => $one->from_on?->toDateString(), 'zone' => $one->zone, 'clock' => Words::zone($one->zone),
            'skill' => $one->skill_key, 'method' => $one->method_key === null ? null : ['key' => $one->method_key, 'names' => Methods::all()[$one->method_key]?->names ?? null], 'question' => $one->input['question'] ?? null, 'priority' => $one->priority,
            // Named by the terms of the employee: its hour may be moved here, what it does is changed with the terms.
            'of_the_terms' => $one->version_id !== null, 'proposed_by_the_employee' => $one->proposed_by !== null,
            'state' => $one->state, 'state_why' => self::why($one->state_why), 'ways' => $this->waysOf($one, $one->state_why ?? $one->waits_why, $office, $reader), 'paused' => $hold === null ? null : ['since' => $hold->created_at?->toIso8601String(), 'there' => $hold->created_at === null ? null : OfficeHours::there($hold->created_at, $one->zone), 'why' => $hold->why],
            'next_at' => $next?->toIso8601String(), 'next_there' => $next === null ? null : OfficeHours::there($next, $one->zone), 'waits' => self::why($one->waits_why),
            'last' => $one->last_slot === null ? null : [
                'slot' => $one->last_slot, 'came_to' => $one->last_came_to, 'why' => self::why($one->last_why), 'ways' => $this->waysOf($one, $one->last_why, $office, $reader), 'at' => $one->last_at?->toIso8601String(),
                'order' => $order === null || $one->does === WorkforceSchedule::PROJECT ? null : self::orderOf($order, $about),
                'project' => $one->lastProject === null || ! $cameToWork ? null : self::projectOf($one->lastProject),
            ],
            'missed_in_a_row' => $one->missed_in_a_row, 'seen' => $one->lock_version, 'may' => $this->may($one, $office, $reader, $hold !== null),
        ];
    }

    /**
     * What it was about stays with the record it came from: which guardian, how grave, what was approved. That it is
     * critical is told to whoever may read that record, and to others it is null.
     *
     * @param  list<WorkforceHeard>  $some
     * @param  string  $zone  the clock of the office, by which it is told
     * @return list<array<string, mixed>>
     */
    public function heard(array $some, WorkforceOffice $office, User $reader, string $zone): array
    {
        $about = WorkIsAbout::to($reader);
        $numbers = array_values(array_unique(array_merge(...[[], ...array_map(static fn (WorkforceHeard $one): array => $one->orders ?? [], $some)])));
        $orders = $numbers === [] ? new Rows : WorkforceOrder::query()->whereKey($numbers)->with(['task' => self::anyTask(...)])->get();
        $about->ahead($orders->pluck('task'));

        $numbers = array_values(array_unique(array_merge(...[[], ...array_map(static fn (WorkforceHeard $one): array => $one->projects ?? [], $some)])));
        $projects = $numbers === [] ? new Rows : WorkforceProject::query()->whereKey($numbers)->get();

        $alerts = array_values(array_unique(array_map(static fn (WorkforceHeard $one): int => (int) $one->subject_id, array_filter($some, static fn (WorkforceHeard $one): bool => $one->subject_type === 'strategy_incident'))));
        $open = self::alertsOpenTo($reader, $alerts)->modelKeys();

        return array_map(fn (WorkforceHeard $one): array => [
            'id' => (int) $one->id, 'trigger' => ['key' => $one->trigger, 'names' => TriggerCatalogue::isKnown($one->trigger) ? TriggerCatalogue::names($one->trigger) : null], 'is_critical' => $one->trigger !== TriggerCatalogue::ALERT_RAISED || in_array($one->subject_id, $open, true) ? $one->is_critical : null,
            'happened_at' => $one->happened_at->toIso8601String(), 'happened_there' => OfficeHours::there($one->happened_at, $zone), 'heard_at' => $one->heard_at->toIso8601String(), 'state' => $one->state, 'why' => self::why($one->why), 'ways' => $this->waysOfWhatWasHeard($one, $office, $reader), 'of' => count($one->serves ?? []),
            'orders' => $orders->whereIn('id', $one->orders ?? [])->map(static fn (WorkforceOrder $order): array => self::orderOf($order, $about))->values()->all(),
            'projects' => $projects->whereIn('id', $one->projects ?? [])->map(self::projectOf(...))->values()->all(),
        ], $some);
    }

    /** What is missing by its name and where it is given, for a time that waits, was refused or ended the schedule. @return list<array<string, string|null>> */
    private function waysOf(WorkforceSchedule $one, ?string $why, WorkforceOffice $office, User $reader): array
    {
        $method = $one->method_key === null ? null : (Methods::all()[$one->method_key] ?? null);

        return $why === null ? [] : $this->ways->of($why, $office, $reader, $one->deployment, $one->person(), $method?->needs() ?? array_filter([$one->skill_key]));
    }

    /** The same of what was heard, over everybody who hears of it here. @return list<array<string, string|null>> */
    private function waysOfWhatWasHeard(WorkforceHeard $one, WorkforceOffice $office, User $reader): array
    {
        if ($one->why === null) {
            return [];
        }

        $found = ReadOnce::of('ways out of '.$one->trigger.' '.$one->is_critical.' '.$one->why.' in '.$office->id.' for '.$reader->id, function () use ($one, $office, $reader): array {
            $all = array_map(fn (array $who): array => $this->ways->of($one->why, $office, $reader, $who[0], $who[0]->responsible_user_id, $who[1]), $this->triggers->whoWouldDoIt($office, $one->trigger, (bool) $one->is_critical));

            return array_merge(...[[], ...$all]);
        });

        return array_values(array_column($found, null, 'text'));
    }

    /**
     * Where a project came from: the hour it was due at, or what was heard, with the way there. An alert is named to
     * whoever may read it; anybody else is led to what was heard, which says only that there was one.
     *
     * @return array{kind: string, names: array<string, string>|null, at: string|null, to: string}|null
     */
    public static function originOf(WorkforceProject $project, User $reader): ?array
    {
        if ($project->came_from === 'schedule') {
            $one = WorkforceSchedule::query()->find($project->came_from_id);

            return $one === null ? null : ['kind' => 'schedule', 'names' => $one->names, 'at' => $project->created_at?->toIso8601String(), 'to' => '/workforce/schedules/'.$one->id];
        }

        $one = $project->came_from === 'heard' ? WorkforceHeard::query()->find($project->came_from_id) : null;
        $alert = $one?->subject_type === 'strategy_incident' ? self::alertsOpenTo($reader, [(int) $one->subject_id])->first() : null;

        return $one === null ? null : [
            'kind' => 'heard', 'names' => TriggerCatalogue::isKnown($one->trigger) ? TriggerCatalogue::names($one->trigger) : null, 'at' => $one->happened_at->toIso8601String(),
            'to' => $alert === null ? '/workforce/schedules?show=heard' : (string) RecordPage::about($alert),
        ];
    }

    /** @param  list<int>  $alerts  @return Rows<int, StrategyIncident> those of them this reader may open */
    private static function alertsOpenTo(User $reader, array $alerts): Rows
    {
        return $alerts === [] || ! $reader->hasPermission(Permissions::STRATEGY_VIEW) ? new Rows : StrategyIncident::query()->whereKey($alerts)->get(['id', 'legal_entity_id', 'needs'])
            ->filter(static fn (StrategyIncident $one): bool => CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, (int) $one->legal_entity_id) && $one->mayBeReadBy($reader));
    }

    /** Its title is told or kept back by {@see self::orderOf()}. */
    public static function anyTask(Relation $task): Relation
    {
        return $task->withoutGlobalScopes();
    }

    /** @return array{key: string, en: string, ar: string}|null */
    public static function why(?string $key): ?array
    {
        return $key === null ? null : ['key' => $key, 'en' => WhyItStands::said($key, 'en') ?? (string) WhyItStands::said('another', 'en'), 'ar' => WhyItStands::said($key, 'ar') ?? (string) WhyItStands::said('another', 'ar')];
    }

    /** @return array{id: int, title: string|null, stage: string, to: string} */
    private static function orderOf(WorkforceOrder $order, WorkIsAbout $about): array
    {
        return ['id' => (int) $order->id, 'title' => $order->task === null || $about->isClosed($order->task) ? null : (string) $order->task->title, 'stage' => $order->stage->value, 'to' => Who::pageOfOrder($order)];
    }

    /** @return array{id: int, title: string, state: string, to: string} */
    public static function projectOf(WorkforceProject $one): array
    {
        return ['id' => (int) $one->id, 'title' => $one->title, 'state' => $one->state, 'to' => '/workforce/projects/'.$one->id];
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
