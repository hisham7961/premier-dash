<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Turn;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;
use App\Models\LegalStandingTask;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Work that comes round again, and the one task each turn of it opens.
 *
 * The person who set it is asked for again at every turn, from the database: an instruction outlives
 * the authority it was given on, and a turn that is no longer allowed is put on record as refused.
 */
final class StandingTasks
{
    public const NAMES_ANOTHER_COMPANY = 'the_company_is_not_one_of_this_entitys';

    public const NO_SUCH_COMPANY = 'the_company_was_not_found';

    public const OWNER_MAY_NOT = 'whoever_set_it_may_no_longer_give_out_work';

    public const ENTITY_IS_GONE = 'the_entity_is_no_longer_in_use';

    public function __construct(
        private readonly TaskBoard $board,
        private readonly AuditLogger $audit,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /**
     * What somebody may read, change and stop: of an entity they reach and, where it names one of its
     * companies, only with that company. Holding one of an entity's two is not holding the work of the other.
     *
     * @return Builder<LegalStandingTask>
     */
    public static function openTo(User $reader): Builder
    {
        return LegalStandingTask::query()->where(static fn (Builder $either): Builder => $either
            ->whereNull('company_id')->orWhereIn('company_id', CompanyContext::openTo($reader)));
    }

    /**
     * Set one up, or change it. Whoever saves it last is who it runs for.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalStandingTask, 1: list<string>}
     */
    public function save(LegalEntity $entity, array $attributes, User $by, ?LegalStandingTask $standing = null): array
    {
        $companyId = isset($attributes['company_id']) ? (int) $attributes['company_id'] : null;

        // Said alone: that the company is this entity's, or that somebody else may open it, would tell of it.
        if ($companyId !== null && ! in_array($companyId, CompanyContext::openTo($by), true)) {
            return [null, [self::NO_SUCH_COMPANY]];
        }

        $assignee = User::query()->find((int) $attributes['assigned_to']);
        $problems = [];

        if ($companyId !== null && ! in_array($companyId, EntityBooks::verifiedCompanies($entity), true)) {
            $problems[] = self::NAMES_ANOTHER_COMPANY;
        }

        $problems = [...$problems, ...($assignee instanceof User
            ? WorkHolder::problems($assignee, (int) $entity->id, $companyId)
            : ['the_person_was_not_found'])];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $cadence = (string) $attributes['cadence'];
        $byTheMonth = ! in_array($cadence, [Recurrence::DAILY, Recurrence::WEEKLY], true);
        $longer = in_array($cadence, [Recurrence::QUARTERLY, Recurrence::ANNUAL], true);

        $said = [
            'legal_entity_id' => (int) $entity->id,
            'company_id' => $companyId,
            'title' => trim((string) $attributes['title']),
            'detail' => $attributes['detail'] ?? null,
            'cadence' => $cadence,
            'hour' => (int) ($attributes['hour'] ?? 8),
            'weekday' => $cadence === Recurrence::WEEKLY ? (int) $attributes['weekday'] : null,
            'day_of_month' => $byTheMonth ? (int) $attributes['day_of_month'] : null,
            'month' => $longer ? (int) ($attributes['month'] ?? 1) : null,
            'days_to_do_it' => isset($attributes['days_to_do_it']) ? (int) $attributes['days_to_do_it'] : null,
            'assigned_to' => (int) $attributes['assigned_to'],
            'enabled' => (bool) ($attributes['enabled'] ?? true),
            'owner_id' => (int) $by->id,
        ];

        return DB::transaction(function () use ($standing, $said, $by): array {
            $before = $standing?->getAttributes() ?? [];
            $standing ??= new LegalStandingTask;
            $standing->forceFill($said)->save();

            // What the task is called and says is read where the task is, by whoever may open it.
            $this->audit->logChange(
                $before === [] ? 'legal.standing_task_set' : 'legal.standing_task_changed',
                $standing,
                $before,
                $by,
                unsaid: ['title', 'detail'],
            );

            return [$standing->refresh(), []];
        });
    }

    public function remove(LegalStandingTask $standing, User $by): void
    {
        DB::transaction(function () use ($standing, $by): void {
            $this->audit->log('legal.standing_task_removed', $standing, context: [
                'cadence' => $standing->cadence, 'assigned_to' => $standing->assigned_to,
            ], actor: $by);

            $standing->delete();
        });
    }

    /** Whether its moment has come, on the entity's own clock. */
    public function isDue(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $now): bool
    {
        return $this->turn($standing, $entity, $now) !== null;
    }

    /** The turn to be made now: today's, or the last one where nobody was there to make it. */
    public function turn(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $now): ?Turn
    {
        return Recurrence::turn(
            (string) $standing->cadence,
            $now->setTimezone($this->clock->zoneOf($entity)['zone']),
            $standing->waits_since,
            (int) $standing->hour,
            $standing->weekday,
            $standing->day_of_month,
            $standing->month,
        );
    }

    /** The day its next turn falls on, where the entity is, or null where it never comes round. */
    public function nextOn(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $now): ?string
    {
        $day = $now->setTimezone($this->clock->zoneOf($entity)['zone'])->startOfDay();

        for ($ahead = 0; $ahead <= 366; $ahead++) {
            $asked = $day->addDays($ahead)->setTime((int) $standing->hour, 0);

            if (Recurrence::isDue((string) $standing->cadence, $asked, (int) $standing->hour, $standing->weekday, $standing->day_of_month, $standing->month)
                && Recurrence::slot((string) $standing->cadence, $asked) !== $standing->last_slot) {
                return $asked->toDateString();
            }
        }

        return null;
    }

    /** The name of the turn a moment belongs to, on the entity's own clock. */
    public function slotOf(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $at): string
    {
        return Recurrence::slot((string) $standing->cadence, $at->setTimezone($this->clock->zoneOf($entity)['zone']));
    }

    /**
     * Take this turn, or null where somebody else already has it.
     *
     * One conditional update and nothing before it. Of two runs started in the same minute one
     * changes a row and the other changes none. The caller has been handed the entity and has lifted
     * the scope around it, because a schedule runs as nobody.
     */
    public function claim(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $now): ?string
    {
        $turn = $this->turn($standing, $entity, $now);
        $slot = $turn->slot ?? $this->slotOf($standing, $entity, $now);

        $claimed = LegalStandingTask::query()
            ->whereKey($standing->id)
            ->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('last_slot')->orWhere('last_slot', '!=', $slot))
            ->update(['last_slot' => $slot, 'last_due_on' => $turn?->dueOn(), 'last_fired_at' => $now, 'last_outcome' => null, 'last_why' => null, 'updated_at' => $now]);

        return $claimed === 1 ? $slot : null;
    }

    /**
     * Do the turn that was claimed: ask again who may, then open one task.
     *
     * @return array{outcome: string, why: ?string, task: ?Task}
     */
    public function carryOut(LegalStandingTask $standing, LegalEntity $entity, CarbonImmutable $now): array
    {
        $owner = User::query()->find($standing->owner_id);
        $assignee = User::query()->find($standing->assigned_to);
        $companyId = $standing->company_id === null ? null : (int) $standing->company_id;

        $why = $this->whyNot($standing, $entity, $owner, $assignee, $companyId);

        if ($why !== null) {
            return $this->conclude($standing, LegalStandingTask::REFUSED, $why, null);
        }

        $today = $now->setTimezone($this->clock->zoneOf($entity)['zone']);

        [$task, $problems] = $this->board->openFor($standing, Task::GENERAL, [
            'title' => $standing->title,
            'detail' => $standing->detail,
            'target_on' => $standing->days_to_do_it === null ? null : $today->addDays((int) $standing->days_to_do_it)->toDateString(),
            'origin' => Task::BY_A_SCHEDULE,
        ], $owner, $assignee);

        if (! $task instanceof Task) {
            return $this->conclude($standing, LegalStandingTask::REFUSED, $problems[0] ?? 'something_else', null);
        }

        return $this->conclude($standing, $task->wasRecentlyCreated ? LegalStandingTask::OPENED : LegalStandingTask::STILL_OPEN, null, $task);
    }

    /** A turn that was taken and cut off. */
    public function failed(LegalStandingTask $standing): void
    {
        $this->conclude($standing, LegalStandingTask::FAILED, 'it_did_not_finish', null);
    }

    private function whyNot(LegalStandingTask $standing, LegalEntity $entity, ?User $owner, ?User $assignee, ?int $companyId): ?string
    {
        if (! $owner instanceof User || ! $owner->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS)
            || WorkHolder::problems($owner, (int) $entity->id, $companyId) !== []) {
            return self::OWNER_MAY_NOT;
        }

        // The company may have been unlinked from this entity, or its connection closed, since.
        if ($companyId !== null && ! in_array($companyId, EntityBooks::verifiedCompanies($entity), true)) {
            return self::NAMES_ANOTHER_COMPANY;
        }

        if ((int) $standing->legal_entity_id !== (int) $entity->id || ! $entity->isRegisteredAndLive()) {
            return self::ENTITY_IS_GONE;
        }

        return $assignee instanceof User
            ? (WorkHolder::problems($assignee, (int) $entity->id, $companyId)[0] ?? null)
            : 'the_person_was_not_found';
    }

    /** @return array{outcome: string, why: ?string, task: ?Task} */
    private function conclude(LegalStandingTask $standing, string $outcome, ?string $why, ?Task $task): array
    {
        LegalStandingTask::query()->whereKey($standing->id)->update([
            'last_outcome' => $outcome, 'last_why' => $why, 'last_task_id' => $task?->id, 'updated_at' => CarbonImmutable::now(),
        ]);

        return ['outcome' => $outcome, 'why' => $why, 'task' => $task];
    }
}
