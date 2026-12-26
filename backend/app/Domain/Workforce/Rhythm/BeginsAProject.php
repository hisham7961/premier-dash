<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\Book;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use App\Models\WorkforceSchedule;

/**
 * Asks the Chief of Staff for a plan where nobody asks at that moment: an hour came, or something was heard. The
 * planning, the board and the yes are those of every other project. What is routine may begin; the rest waits for a
 * person, who is told.
 */
final readonly class BeginsAProject
{
    /** Work that has not begun yet: what is new is still in time for it. */
    private const NOT_BEGUN = [Stage::Requested, Stage::Draft, Stage::Planned, Stage::Queued, Stage::Waiting, Stage::RetryScheduled];

    public function __construct(private OfficeContext $offices, private ProjectDesk $desk, private Book $book) {}

    /**
     * Called once {@see Waking::whyNot()} said nothing.
     *
     * @param  string  $once  the hour or the change, by which it is one project however often it is told
     * @param  array<string, mixed>  $about  as {@see ProjectDesk::open()} takes it
     * @return array{0: WorkforceProject|null, 1: list<string>, 2: bool} whether it is new
     */
    public function ask(WorkforceOffice $office, WorkforceDeployment $chief, int $person, string $request, string $cameFrom, int $id, string $once, array $about = []): array
    {
        return $this->offices->within((int) $office->id, $person, fn (WorkforceOffice $office, User $for): array => $this->desk->open(
            $request, ActingFor::person($for, $office), ['chief' => 'd'.$chief->id], ['came_from' => $cameFrom, 'came_from_id' => $id, 'once' => $once] + $about, true,
        ));
    }

    /**
     * The project that came of something heard and has not begun, so that what is heard now is still in time for it. One
     * that waited until its reason was old, or that nobody can say yes to any more, takes nothing new in.
     */
    public function notBegun(WorkforceOffice $office): ?WorkforceProject
    {
        return WorkforceProject::query()->where(['office_id' => $office->id, 'came_from' => Waking::HEARD])->whereIn('state', [WorkforceProject::PLANNING, WorkforceProject::PROPOSED, WorkforceProject::RUNNING])
            ->where('created_at', '>=', now()->subDays((int) config('premier.workforce.heard.old_after_days'))->utc())->orderByDesc('id')->get()
            ->first(static fn (WorkforceProject $one): bool => ProjectDesk::isStillAskedFor($one, $office) && ($one->state !== WorkforceProject::RUNNING || WorkforceOrder::query()->whateverItNeeds()->where('project_id', $one->id)->whereNotIn('stage', self::NOT_BEGUN)->doesntExist()));
    }

    /** More was heard that belongs to a plan which waits for its yes: the person is told again, once for each time. */
    public function takesIn(WorkforceProject $project, WorkforceOffice $office, int $heard): void
    {
        $project->state === WorkforceProject::RUNNING || $this->book->waits($project, $office, 'heard:'.$heard);
    }

    /** The project an earlier hour asked for, while it is open and is still what the schedule asks for, for the same person. */
    public function stillOpen(WorkforceSchedule $one): ?WorkforceProject
    {
        $last = $one->last_project_id === null ? null : WorkforceProject::query()->find($one->last_project_id);

        if ($last?->isOpen() !== true || (int) $last->asked_by !== $one->person()) {
            return null;
        }

        // Its words may have been made better since by a person. What the hour asked for stands in its first plan.
        $asked = $last->plans()->oldest('number')->first()?->draft()->understood['request'] ?? $last->request;

        return $asked === trim((string) $one->input['question']) ? $last : null;
    }
}
