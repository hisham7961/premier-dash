<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Support\Collection;

/**
 * Who works for whom in an office: the owners at the top, then managers, whoever leads a department and whoever works
 * in it, people and employees in one tree. The line to a manager and the one to a reviewer are two and are told
 * apart. A line that nobody drew follows the department and says so; it never goes round in a circle.
 *
 * What is missing is told as well: a place nobody has, and somebody in one who no longer reaches the office or
 * whose last day there is over.
 */
final class Organisation
{
    /** How the line upwards came about. */
    public const NAMED = 'named';

    public const BY_THE_DEPARTMENT = 'by_the_department';

    public const TO_THE_TOP = 'to_the_top';

    /** @var array<string, array{being: string, record: WorkforceDeployment|User, colleague: WorkforcePerson|null, under: string|null, by: string, reviewer: string|null, department: int|null, here: bool}> */
    private array $nodes = [];

    /** @var list<array{what: string, department: int|null, who: string|null}> */
    private array $empty = [];

    /** @var array<int, bool> */
    private array $reaches = [];

    /** @param  Collection<int, WorkforceDepartment>  $departments */
    private function __construct(private readonly WorkforceOffice $office, public readonly Collection $departments, private readonly StillHere $still) {}

    public static function of(WorkforceOffice $office, OfficeClock $clock, Officers $officers, StillHere $still): self
    {
        $tree = new self($office, WorkforceDepartment::query()->with(self::whoIs('manager'))->where('office_id', $office->id)->whereNull('archived_at')->orderBy('position')->orderBy('id')->get()->keyBy('id'), $still);
        $day = $clock->today($office)->toDateString();
        $people = WorkforcePerson::query()->with(['department', ...self::whoIs('user'), ...self::whoIs('manager')])->orderBy('id')->get()->filter(static fn (WorkforcePerson $one): bool => ! $one->hasLeftBy($day));
        $employees = WorkforceDeployment::query()->with(['employee', 'department', ...self::whoIs('managerPerson'), ...self::whoIs('reviewerPerson'), ...self::whoIs('responsible')])->where('state', '<>', WorkforceDeployment::RETIRED)->orderBy('id')->get();

        OfficesInReach::ahead([...$people->pluck('user'), ...$employees->pluck('managerPerson'), ...$employees->pluck('reviewerPerson'), ...$employees->pluck('responsible')]);

        foreach ($people as $one) {
            $tree->person($one->user, $one);
        }

        foreach (User::query()->where('is_active', true)->where('is_owner', true)->with(OfficesInReach::BY_PERSON)->orderBy('id')->get() as $owner) {
            $tree->reachesIt($owner) && $tree->person($owner, null);
        }

        foreach ($employees as $one) {
            $tree->nodes['d'.$one->id] = ['being' => 'ai', 'record' => $one, 'colleague' => null, 'under' => null, 'by' => self::NAMED, 'reviewer' => null, 'department' => $tree->open($one->department_id), 'here' => true];
        }

        foreach ($employees as $one) {
            $tree->linesOf($one);
        }

        foreach ($people as $one) {
            $one->manager_user_id !== null && $tree->nodes['u'.$one->user_id]['under'] = $tree->person($one->manager, null);
        }

        foreach ($tree->nodes as $id => $node) {
            $node['under'] === null && $tree->followTheDepartment($id);
        }

        $tree->whatIsEmpty($officers->withoutAPlace($office));

        return $tree;
    }

    /** @return array<string, array<string, mixed>> */
    public function nodes(): array
    {
        return $this->nodes;
    }

    /** @return list<array{what: string, department: int|null, who: string|null}> */
    public function emptyPlaces(): array
    {
        return $this->empty;
    }

    /** @return list<string> a person and what says whether they reach the office */
    private static function whoIs(string $person): array
    {
        return array_map(static fn (string $of): string => $person.'.'.$of, OfficesInReach::BY_PERSON);
    }

    /** Somebody of flesh and blood, whether they are a colleague here or only named by one. */
    private function person(?User $person, ?WorkforcePerson $as): ?string
    {
        if ($person === null) {
            return null;
        }

        $id = 'u'.$person->id;
        $this->nodes[$id] ??= ['being' => 'human', 'record' => $person, 'colleague' => $as, 'under' => null, 'by' => self::NAMED, 'reviewer' => null, 'department' => $this->open($as?->department_id), 'here' => $this->reachesIt($person)];

        return $id;
    }

    private function reachesIt(User $person): bool
    {
        return $this->reaches[(int) $person->id] ??= $this->still->is($person, $this->office);
    }

    private function open(mixed $department): ?int
    {
        return $department !== null && $this->departments->has((int) $department) ? (int) $department : null;
    }

    private function linesOf(WorkforceDeployment $one): void
    {
        $id = 'd'.$one->id;
        $employee = fn (mixed $number): ?string => $number !== null && isset($this->nodes['d'.$number]) ? 'd'.$number : null;
        $this->nodes[$id]['under'] = $this->person($one->managerPerson, null) ?? $employee($one->manager_deployment_id);
        $this->nodes[$id]['reviewer'] = $this->person($one->reviewerPerson, null) ?? $employee($one->reviewer_deployment_id);
        $gone = fn (?User $person): bool => $person !== null && ! $this->reachesIt($person);

        foreach (['manager_is_gone' => $gone($one->managerPerson), 'reviewer_is_gone' => $gone($one->reviewerPerson), 'nobody_answers' => $one->responsible === null || $gone($one->responsible),
            'nobody_reviews' => $one->isSetToWork() && $this->nodes[$id]['reviewer'] === null] as $what => $isSo) {
            $isSo && $this->empty[] = ['what' => $what, 'department' => $this->open($one->department_id), 'who' => $id];
        }
    }

    /** Whoever leads the department or the one above it; nobody ends up over themselves. */
    private function followTheDepartment(string $id): void
    {
        $this->nodes[$id]['by'] = self::TO_THE_TOP;
        $at = $this->nodes[$id]['department'];

        if ($this->isAnOwner($id)) {
            return;
        }

        for ($steps = 0; $at !== null && $steps <= $this->departments->count(); $steps++) {
            $department = $this->departments->get($at);

            foreach (['d'.$department->lead_deployment_id, 'u'.$department->manager_user_id] as $over) {
                // Whoever leads the department stands under the person who manages it.
                if ($over !== $id && isset($this->nodes[$over]) && ! $this->isOver($id, $over)) {
                    $this->nodes[$id]['under'] = $over;
                    $this->nodes[$id]['by'] = self::BY_THE_DEPARTMENT;

                    return;
                }
            }

            $at = $this->open($department->parent_id);
        }
    }

    private function isAnOwner(string $id): bool
    {
        return $this->nodes[$id]['being'] === 'human' && $this->nodes[$id]['record']->is_owner;
    }

    /** Whether the first stands anywhere over the second. */
    private function isOver(string $one, string $other): bool
    {
        for ($seen = []; $other !== null && ! isset($seen[$other]); $other = $this->nodes[$other]['under'] ?? null) {
            if ($other === $one) {
                return true;
            }

            $seen[$other] = true;
        }

        return false;
    }

    /** @param  list<string>  $officers */
    private function whatIsEmpty(array $officers): void
    {
        $works = array_count_values(array_filter(array_column($this->nodes, 'department')));

        foreach ($this->departments as $one) {
            $leads = $one->lead_deployment_id !== null && isset($this->nodes['d'.$one->lead_deployment_id]);
            $manager = $one->manager;
            $isLed = $leads || ($manager !== null && $this->reachesIt($manager));
            $isLed || $this->empty[] = ['what' => 'nobody_leads', 'department' => (int) $one->id, 'who' => null];
            isset($works[(int) $one->id]) || $this->empty[] = ['what' => 'nobody_works_there', 'department' => (int) $one->id, 'who' => null];
        }

        foreach ($officers as $one) {
            $this->empty[] = ['what' => 'officer_without_a_place_'.$one, 'department' => null, 'who' => null];
        }
    }
}
