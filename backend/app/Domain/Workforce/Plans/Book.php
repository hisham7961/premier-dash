<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Writes how far a project is: one change at a time, all of it or none, and tells it in the office and on the trail. */
final readonly class Book
{
    public function __construct(private OfficeTrail $trail, private OfficeEvents $events, private ProjectNotices $notices) {}

    /**
     * One change to a project, with the work of its office held. What names a problem leaves nothing behind.
     *
     * @param  Closure(WorkforceOffice): list<string>  $change
     * @param  int|null  $seen  the version whoever changes it looked at
     * @return list<string>
     */
    public function turn(WorkforceProject $project, ?int $seen, Closure $change): array
    {
        DB::beginTransaction();

        try {
            // In the order the work itself is held in, so that neither waits for the other.
            OrderBoard::holdTheWorkOf((int) $project->office_id);
            $now = WorkforceProject::query()->lockForUpdate()->findOrFail($project->id);
            $project->setRawAttributes($now->getAttributes(), true)->setRelations([]);
            $problems = $seen !== null && $seen !== $project->lock_version ? ['changed_meanwhile'] : $change(WorkforceOffice::query()->findOrFail($project->office_id));
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }

        $problems === [] ? DB::commit() : DB::rollBack();

        return $problems;
    }

    /** @param  array<string, mixed>  $with  what is written beside the state */
    public function put(WorkforceProject $project, WorkforceOffice $office, string $state, ?User $by, ?string $why = null, array $with = []): void
    {
        [$from, $before] = [$project->state, $project->why];
        $isOver = ! in_array($state, WorkforceProject::OPEN, true);
        // The same words may be asked for again once this is over.
        $project->fill($with + ['state' => $state, 'why' => $why, 'state_at' => $from === $state ? $project->state_at : now(), 'lock_version' => $project->lock_version + 1] + ($isOver ? ['dedupe_key' => null] : []))->save();

        if ($from !== $state || $before !== $why) {
            $actor = $by === null ? Actor::platform() : Actor::person($by);
            $this->events->tell($office, new OfficeEvent(EventType::ProjectStage, $actor, deployment: $project->chief_id, order: $project->whole_id, facts: ['project' => (int) $project->id, 'from' => $from, 'to' => $state, 'why' => $why]));
            $this->trail->write('workforce.project.moved', $office, $project, $by, ['state' => ['before' => $from, 'after' => $state], 'why' => $why]);
            $this->notices->moved($project, $office, $by);
        }
    }

    /** That a project nobody asked for at that moment waits for an answer or for a yes. */
    public function waits(WorkforceProject $project, WorkforceOffice $office, ?string $because = null): void
    {
        $this->notices->waits($project, $office, $because);
    }

    /** @param  array<string, mixed>  $changes */
    public function write(string $action, WorkforceProject $project, WorkforceOffice $office, ?User $by, array $changes = []): void
    {
        $this->trail->write($action, $office, $project, $by, $changes);
    }
}
