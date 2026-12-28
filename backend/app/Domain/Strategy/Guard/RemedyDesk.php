<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What is done about an incident, from choosing a way to saying that it was done.
 *
 * A light way is work inside the house and begins when somebody takes it. A material one touches money,
 * prices or people and begins after its approval. Nothing here orders, pays, writes to anybody or changes
 * a price: the platform says what to do and keeps what was done.
 */
final readonly class RemedyDesk
{
    public const KIND = 'strategy.guard.remedy';

    /** Days for a remedy nobody set a day for. */
    private const DAYS = 14;

    public function __construct(private ApprovalOfARemedy $approval, private ApprovalGate $gate, private StrategyTasks $tasks, private FollowUp $follow, private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * Go on with one way. A material one is asked for first and is underway once it is approved.
     *
     * @return list<string> what stands in the way
     */
    public function choose(StrategyRemedy $remedy, User $by, ?User $holder, ?string $dueOn, string $because): array
    {
        $incident = $remedy->incident()->firstOrFail();
        $problems = array_values(array_filter([
            $remedy->state === StrategyRemedy::OFFERED ? null : 'not_in_this_state',
            in_array($incident->state, [StrategyIncident::CLOSED], true) ? 'incident_is_closed' : null,
            $holder === null || IncidentDesk::maySee($holder, $incident) ? null : 'may_not_see_it',
            $dueOn === null || $dueOn >= $this->today($incident)->toDateString() ? null : 'day_has_gone',
        ]));

        if ($problems !== []) {
            return $problems;
        }

        $chosen = ['because' => $because, 'asked_by' => $by->id, 'holder_id' => $holder?->id, 'due_on' => $dueOn ?? $this->today($incident)->addDays(self::DAYS)->toDateString()];

        if ($remedy->weight === StrategyRemedy::MATERIAL) {
            return $this->approval->ask($remedy, $chosen, $by);
        }

        return DB::transaction(function () use ($remedy, $chosen, $by): array {
            $incident = self::whileOpen($remedy);

            if ($incident === null) {
                return ['incident_is_closed'];
            }

            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);

            if ($held->state !== StrategyRemedy::OFFERED) {
                return ['not_in_this_state'];
            }

            $held->forceFill($chosen)->save();
            $problems = $held->weight === StrategyRemedy::NOTHING ? $this->leave($held, $incident, $by) : $this->begin($held, $incident, $by);
            $remedy->setRawAttributes($held->refresh()->getAttributes(), true);

            return $problems;
        });
    }

    /**
     * An approved way begins.
     *
     * @return list<string>
     */
    public function start(StrategyRemedy $remedy, User $by): array
    {
        return DB::transaction(function () use ($remedy, $by): array {
            $incident = self::whileOpen($remedy);
            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);
            $problems = $incident === null ? ['incident_is_closed'] : ($held->state === StrategyRemedy::APPROVED ? [] : ['not_in_this_state']);

            if ($problems !== []) {
                return $problems;
            }

            [$given, $problems] = $this->gate->consume(
                ApprovalOperation::STRATEGY_REMEDY_APPROVE, (int) $held->approval_id, $by, $this->approval->whatIsApproved($held)->payload(), 'strategy_remedy:'.$held->id,
            );

            if ($given === null) {
                return $problems;
            }

            $problems = $this->begin($held, $incident, $by);
            $remedy->setRawAttributes($held->refresh()->getAttributes(), true);

            return $problems;
        });
    }

    /**
     * It was done, in the words of whoever did it. The figure is measured after its days.
     *
     * @return list<string>
     */
    public function done(StrategyRemedy $remedy, User $by, string $note, string $on): array
    {
        return DB::transaction(function () use ($remedy, $by, $note, $on): array {
            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);
            $incident = $held->incident()->firstOrFail();
            $problems = array_values(array_filter([
                $held->state === StrategyRemedy::UNDERWAY ? null : 'not_in_this_state',
                $on > $this->today($incident)->toDateString() || ($held->started_on !== null && $on < $held->started_on->toDateString()) ? 'day_out_of_range' : null,
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $held->forceFill(['state' => StrategyRemedy::DONE, 'done_on' => $on, 'done_note' => $note]);
            $held->forceFill(['measure_on' => FollowUp::measureOn($held)?->toDateString()])->save();
            IncidentBook::step($incident, 'remedy_done', ['way' => GuardWords::way($held->way)], $by, $note);
            $this->audit->log('strategy.remedy.done', $held, ['state' => ['from' => StrategyRemedy::UNDERWAY, 'to' => StrategyRemedy::DONE]], actor: $by);
            $remedy->setRawAttributes($held->getAttributes(), true);

            return [];
        });
    }

    /** @return list<string> */
    public function drop(StrategyRemedy $remedy, User $by, string $because): array
    {
        return DB::transaction(function () use ($remedy, $by, $because): array {
            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);

            if ($held->weight === StrategyRemedy::NOTHING || ! in_array($held->state, [StrategyRemedy::OFFERED, StrategyRemedy::WAITING, StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY], true)) {
                return ['not_in_this_state'];
            }

            $was = $held->state;

            if (in_array($was, [StrategyRemedy::WAITING, StrategyRemedy::APPROVED], true)) {
                $this->gate->supersede((int) $held->approval_id, $by);
            }

            $held->refresh()->forceFill(['state' => StrategyRemedy::DROPPED, 'because' => $because])->save();
            IncidentBook::step($held->incident()->firstOrFail(), 'remedy_dropped', ['way' => GuardWords::way($held->way)], $by, $because);
            $this->audit->log('strategy.remedy.dropped', $held, ['state' => ['from' => $was, 'to' => StrategyRemedy::DROPPED]], actor: $by);
            $remedy->setRawAttributes($held->getAttributes(), true);

            return [];
        });
    }

    /**
     * Where the company said that a guardian may, the first light way is opened as a task nobody holds
     * yet. Once for an incident, and nothing that takes an approval.
     */
    public function openByItself(StrategyGuardian $guardian, StrategyIncident $incident): bool
    {
        $its = $incident->remedies()->withoutGlobalScopes()->orderBy('rank')->get();
        $first = $its->first(static fn (StrategyRemedy $one): bool => $one->weight === StrategyRemedy::LIGHT && $one->risk === 'low');

        if (! $guardian->opens_tasks || $first === null || ! ADay::mayOpenATask($guardian, $this->today($incident)->startOfDay()) || Watching::rank($incident->severity) > Watching::rank('medium')
            || $its->contains(static fn (StrategyRemedy $one): bool => $one->state !== StrategyRemedy::OFFERED)) {
            return false;
        }

        $first->forceFill(['due_on' => $this->today($incident)->addDays(self::DAYS)->toDateString()])->save();

        return $this->begin($first, $incident, null) === [];
    }

    /** @return list<string> */
    private function begin(StrategyRemedy $remedy, StrategyIncident $incident, ?User $by): array
    {
        $locale = app()->getLocale();
        $remedy->forceFill(['title' => $remedy->title ?? ApprovalOfARemedy::title($remedy, $incident)])->save();
        [$task, $problems] = $this->tasks->open($remedy, self::KIND, new TaskAsk(
            $remedy->title,
            $incident->told[$locale] ?? $incident->told['en'], $remedy->due_on?->toDateString(),
        ), $by !== null && $by->hasPermission(Permissions::STRATEGY_PREPARE) ? $by : null, $by === null ? null : $remedy->holder);

        if ($task === null) {
            return $problems;
        }

        $remedy->forceFill(['state' => StrategyRemedy::UNDERWAY, 'started_on' => $this->today($incident)->toDateString(), 'task_id' => $task])->save();
        $remedy->forceFill(['before' => $this->follow->before($remedy)?->toKept()])->save();

        if ($incident->state === StrategyIncident::OPEN && $remedy->holder_id !== null) {
            $incident->forceFill(['state' => StrategyIncident::TAKEN, 'holder_id' => $remedy->holder_id])->save();
        }

        IncidentBook::step($incident, 'remedy_started', ['way' => GuardWords::way($remedy->way)], $by, $remedy->because);
        $this->audit->log('strategy.remedy.started', $remedy, ['state' => ['from' => null, 'to' => StrategyRemedy::UNDERWAY]], actor: $by);

        return [];
    }

    /**
     * To leave it as it is, is a decision too, and it is written down with its reason.
     *
     * @return list<string>
     */
    private function leave(StrategyRemedy $remedy, StrategyIncident $incident, User $by): array
    {
        if ($incident->remedies()->withoutGlobalScopes()->whereIn('state', [StrategyRemedy::WAITING, StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY])->exists()) {
            return ['work_is_underway'];
        }

        $today = $this->today($incident)->toDateString();
        $remedy->forceFill(['state' => StrategyRemedy::DONE, 'started_on' => $today, 'done_on' => $today])->save();
        $incident->forceFill([
            'state' => StrategyIncident::CLOSED, 'closed_at' => now(), 'closed_why' => 'left_as_it_is', 'closed_by' => $by->id, 'verdict' => StrategyIncident::KNOWN,
            'verdict_by' => $by->id, 'verdict_at' => now(), 'news' => null,
        ])->save();
        IncidentBook::step($incident, 'left_as_it_is', [], $by, $remedy->because);
        $this->audit->log('strategy.incident.closed', $incident, ['state' => ['from' => null, 'to' => StrategyIncident::CLOSED]], actor: $by);

        return [];
    }

    /** The incident, held as it is until what is decided about it is written down, or null where it is closed. */
    public static function whileOpen(StrategyRemedy $remedy): ?StrategyIncident
    {
        $incident = StrategyIncident::query()->lockForUpdate()->findOrFail($remedy->incident_id);

        return $incident->state === StrategyIncident::CLOSED ? null : $incident;
    }

    private function today(StrategyIncident $incident): CarbonImmutable
    {
        return $this->clock->today(LegalEntity::query()->findOrFail($incident->legal_entity_id));
    }

    public static function mayPrepare(User $user, int $company): bool
    {
        return CompanyAuthority::holdsForEntity($user, Permissions::STRATEGY_PREPARE, $company);
    }
}
