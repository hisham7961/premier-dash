<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;

/**
 * Asks the Chief of Staff for a plan where nobody asks at that moment: an hour came, or something was heard. The
 * planning, the board and the yes are those of every other project. What is routine may begin; the rest waits for a
 * person, who is told.
 */
final readonly class BeginsAProject
{
    /** Work that has not begun yet: what is new is still in time for it. */
    private const NOT_BEGUN = [Stage::Requested, Stage::Draft, Stage::Planned, Stage::Queued, Stage::Waiting, Stage::RetryScheduled];

    public function __construct(private OfficeContext $offices, private ProjectDesk $desk) {}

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

    /** The project that came of something heard and has not begun, so that what is heard now is still in time for it. */
    public function notBegun(WorkforceOffice $office): ?WorkforceProject
    {
        return WorkforceProject::query()->where(['office_id' => $office->id, 'came_from' => Waking::HEARD])->whereIn('state', [WorkforceProject::PLANNING, WorkforceProject::PROPOSED, WorkforceProject::RUNNING])->orderByDesc('id')->get()
            ->first(static fn (WorkforceProject $one): bool => $one->state !== WorkforceProject::RUNNING || WorkforceOrder::query()->whateverItNeeds()->where('project_id', $one->id)->whereNotIn('stage', self::NOT_BEGUN)->doesntExist());
    }
}
