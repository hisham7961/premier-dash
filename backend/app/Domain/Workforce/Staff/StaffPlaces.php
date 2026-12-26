<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where an employee stands in an office: department, manager, reviewer, and the person who answers for it. Manager
 * and reviewer are two lines that never meet: nobody reviews themselves, the one they work for or the one who
 * reviews them, and nobody ends up over themselves. A title or a place gives no right.
 */
final readonly class StaffPlaces
{
    /** What an employee can be given, as the columns are called. @var list<string> */
    public const KEYS = ['department_id', 'manager_user_id', 'manager_deployment_id', 'reviewer_user_id', 'reviewer_deployment_id', 'responsible_user_id', 'from_on', 'until_on'];

    public function __construct(private StillHere $here) {}

    /** @return array<string, mixed> the place of an employee as it stands, by {@see KEYS} */
    public static function of(WorkforceDeployment $row): array
    {
        return array_replace($row->only(self::KEYS), ['from_on' => $row->from_on?->toDateString(), 'until_on' => $row->until_on?->toDateString()]);
    }

    /**
     * Everything about who works in an office is decided one after the other, so that two at once cannot close a
     * circle that neither of them saw. Held until the transaction ends.
     */
    public static function oneAtATime(WorkforceOffice|int $office): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('workforce staff'), ?)", [$office instanceof WorkforceOffice ? (int) $office->id : $office]);
    }

    /**
     * The place as it will be. Naming a person as manager or reviewer takes an employee out of that place, and the
     * other way round.
     *
     * @param  array<string, mixed>  $now
     * @param  array<string, mixed>  $given  keys of {@see KEYS}
     * @return array<string, mixed>
     */
    public static function after(array $now, array $given): array
    {
        $given = array_intersect_key($given, array_flip(self::KEYS));

        foreach (['manager', 'reviewer'] as $line) {
            [$person, $employee] = [$line.'_user_id', $line.'_deployment_id'];

            if (($given[$person] ?? null) !== null && ! array_key_exists($employee, $given)) {
                $given[$employee] = null;
            } elseif (($given[$employee] ?? null) !== null && ! array_key_exists($person, $given)) {
                $given[$person] = null;
            }
        }

        return array_replace(array_fill_keys(self::KEYS, null), array_intersect_key($now, array_flip(self::KEYS)), $given);
    }

    /**
     * What is wrong with a place, in the keys of `workforce_staff.problems`. Somebody of another office is as nobody.
     *
     * @param  array<string, mixed>  $place  whole, as {@see after()} gives it
     * @param  int|null  $of  the deployment it is for, or null for one that is being made
     * @param  list<string>  $given  the keys somebody names now. A person who left since then stands in the way of nothing else
     * @return list<string>
     */
    public function problems(WorkforceOffice $office, array $place, ?int $of = null, array $given = self::KEYS): array
    {
        $person = fn (string $key): bool => $place[$key] === null || ! in_array($key, $given, true) || $this->here->named($place[$key], $office) !== null;
        $others = $this->others($office);
        $employee = static fn (string $key): bool => $place[$key] === null || $others->has((int) $place[$key]);
        [$manager, $reviewer] = [$place['manager_deployment_id'], $place['reviewer_deployment_id']];

        $problems = array_keys(array_filter([
            'department_is_not_here' => $place['department_id'] !== null && ! WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->whereKey($place['department_id'])->exists(),
            'person_is_not_here' => ! $person('manager_user_id') || ! $person('reviewer_user_id') || ! $person('responsible_user_id'),
            'employee_is_not_here' => ! $employee('manager_deployment_id') || ! $employee('reviewer_deployment_id'),
            'one_manager' => $place['manager_user_id'] !== null && $manager !== null,
            'one_reviewer' => $place['reviewer_user_id'] !== null && $reviewer !== null,
            'reviewer_is_the_manager' => ($place['reviewer_user_id'] !== null && (int) $place['reviewer_user_id'] === (int) $place['manager_user_id']) || ($reviewer !== null && (int) $reviewer === (int) $manager),
            'days_out_of_order' => $place['from_on'] !== null && $place['until_on'] !== null && (string) $place['until_on'] < (string) $place['from_on'],
        ]));

        if ($problems !== []) {
            return $problems;
        }

        $reviewing = $place['reviewer_user_id'] === null || ! in_array('reviewer_user_id', $given, true) ? null : $this->here->named($place['reviewer_user_id'], $office);
        $over = fn (?int $start, bool $itself = true): array => $this->over($others, $start, $of, $manager, $itself);

        return array_keys(array_filter([
            'reviewer_may_not_review' => $reviewing !== null && ! OfficesInReach::holdsFor($reviewing, Permissions::WORKFORCE_REVIEW, $office),
            'nobody_reviews_themselves' => $of !== null && (int) $reviewer === $of,
            'managers_go_round_in_a_circle' => $of !== null && in_array($of, $over($manager === null ? null : (int) $manager), true),
            'reviewer_works_for_it' => $of !== null && $reviewer !== null && (int) $reviewer !== $of && in_array($of, $over((int) $reviewer, false), true),
            'they_review_each_other' => $of !== null && $reviewer !== null && (int) $reviewer !== $of && (int) $others[(int) $reviewer]->reviewer_deployment_id === $of,
            // The same from the other side: whoever it reviews would now stand over it.
            'it_reviews_its_manager' => $of !== null && array_any($over($manager === null ? null : (int) $manager), static fn (int $one): bool => $one !== $of && (int) ($others[$one]->reviewer_deployment_id ?? 0) === $of),
        ]));
    }

    /**
     * Everybody over somebody, from the nearest up, with the place that is being asked about in force.
     *
     * @param  Collection<int, WorkforceDeployment>  $others
     * @return list<int>
     */
    private function over(Collection $others, ?int $start, ?int $of, mixed $manager, bool $itself): array
    {
        $found = [];
        $next = static fn (int $one): ?int => ($id = $one === $of ? $manager : $others->get($one)?->manager_deployment_id) === null ? null : (int) $id;
        $at = $start === null || $itself ? $start : $next($start);

        while ($at !== null && ! in_array($at, $found, true)) {
            $found[] = $at;
            $at = $next($at);
        }

        return $found;
    }

    /** @return Collection<int, WorkforceDeployment> everybody who has not retired, by number */
    private function others(WorkforceOffice $office): Collection
    {
        return ReadOnce::of('who stands over whom in the office '.$office->id, static fn (): Collection => WorkforceDeployment::query()->where('office_id', $office->id)->where('state', '<>', WorkforceDeployment::RETIRED)
            ->get(['id', 'office_id', 'manager_deployment_id', 'reviewer_deployment_id'])->keyBy('id'));
    }
}
