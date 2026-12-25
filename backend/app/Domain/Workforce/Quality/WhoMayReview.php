<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use Illuminate\Support\Collection;

/**
 * Who may look at a result, and who is asked. Nobody looks at what they made, at a part of what they made, at what
 * they asked for, or at the work of whoever stands over or under them. Where an office has one person and nobody
 * else, that person may look at what they asked for, and the review says so.
 */
final readonly class WhoMayReview
{
    /** What the platform asks of somebody who states a qualification, by the kind of work. One of them is enough. */
    private const QUALIFIED = [
        KindOfWork::LAW => [Permissions::LEGAL_APPROVE_RULES, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_APPROVE_CLOSING, Permissions::TAX_APPROVE_RETURNS],
        KindOfWork::FINANCE => [Permissions::FINANCE_APPROVE_CLASSIFICATION, Permissions::FINANCE_APPROVE_CONSOLIDATION, Permissions::LEGAL_APPROVE_CLOSING, Permissions::TAX_APPROVE_RETURNS],
    ];

    public function __construct(private OfficeClock $clock) {}

    /**
     * What keeps a person from it.
     *
     * @return list<string>
     */
    public function keepsPerson(User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level = 'person', string $kind = KindOfWork::OTHER, bool $evenIfAlone = false): array
    {
        $holds = OfficesInReach::whyNot($person, (int) $office->id) === null ? OfficesInReach::heldAt($person, (int) $office->id) : [];
        $has = static fn (string $one): bool => $person->actsAsOwner() || in_array($one, $holds, true);
        $worker = $made->deployment;
        $wrote = $worker === null ? $order->task()->withoutGlobalScopes()->value('assigned_to') : null;

        $problems = array_keys(array_filter([
            'may_not_review' => $holds === [] && ! $person->actsAsOwner() || ! $has(Permissions::WORKFORCE_REVIEW),
            'may_not_see_it' => array_any($made->needs, static fn (string $one): bool => ! $has($one)),
            'made_it_themselves' => $wrote !== null && (int) $wrote === (int) $person->id,
            'stands_over_whoever_made_it' => $worker?->manager_user_id !== null && (int) $worker->manager_user_id === (int) $person->id,
            'is_not_qualified_for_it' => $level === 'qualified' && ! array_any(self::QUALIFIED[$kind] ?? array_merge(...array_values(self::QUALIFIED)), $has),
        ]));

        return $problems === [] && $this->askedForIt($person, $order) && ! ($evenIfAlone && $this->isAlone($person, $made, $order, $office, $level, $kind)) ? ['asked_for_it_themselves'] : $problems;
    }

    /**
     * What keeps an employee from it. It is asked for a second look at work of middling risk and for samples, and
     * nothing sensitive ends with its word.
     *
     * @return list<string>
     */
    public function keepsEmployee(WorkforceDeployment $one, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level = 'reviewer'): array
    {
        $worker = $made->deployment;
        $others = WorkforceDeployment::query()->where('office_id', $office->id)->get(['id', 'office_id', 'employee_id', 'manager_deployment_id', 'reviewer_deployment_id'])->keyBy('id');
        $parts = WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)
            ->where(static fn ($parts) => $parts->where('parent_id', $order->id)->orWhereIn('id', $order->waitsFor()->select('workforce_orders.id')))->pluck('deployment_id')->all();

        return array_keys(array_filter([
            'only_a_person_may' => WhoLooks::stricter($level, 'reviewer') !== 'reviewer',
            'works_in_another_office' => (int) $one->office_id !== (int) $office->id,
            'is_not_at_work' => ! $one->isAtWork(),
            // Its version names what it may use. Being asked to look opens nothing besides.
            'may_not_see_it' => array_diff($made->needs, $one->version->terms['permissions'] ?? []) !== [],
            // The same employee under another number is the same employee.
            'made_it_themselves' => $worker !== null && ((int) $worker->id === (int) $one->id || (int) $worker->employee_id === (int) $one->employee_id),
            'made_a_part_of_it' => in_array((int) $one->id, array_map(intval(...), array_filter($parts)), true),
            'asked_for_it_themselves' => (int) $order->asked_by_deployment_id === (int) $one->id,
            'stands_over_whoever_made_it' => $worker !== null && in_array((int) $one->id, self::over($others, (int) $worker->id), true),
            'works_for_whoever_made_it' => $worker !== null && in_array((int) $worker->id, self::over($others, (int) $one->id), true),
            'they_review_each_other' => $worker !== null && (int) $one->reviewer_deployment_id === (int) $worker->id,
        ]));
    }

    /**
     * Who is asked: whoever is named for it first, then whoever has the part of a reviewer, then whoever answers for it.
     *
     * @return array{0: User|null, 1: WorkforceDeployment|null, 2: bool} and whether they asked for it themselves, being the only one
     */
    public function choose(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind = KindOfWork::OTHER): array
    {
        $worker = $made->deployment;

        if ($level === 'reviewer') {
            foreach (array_unique(array_filter([$order->reviewer_deployment_id])) as $id) {
                $one = WorkforceDeployment::query()->find($id);

                if ($one !== null && $one->responsible_user_id !== null && $this->keepsEmployee($one, $made, $order, $office) === []) {
                    return [null, $one, false];
                }
            }
        }

        $people = $this->people($made, $order, $office);

        foreach ([false, true] as $alone) {
            foreach ($people as $person) {
                if ($this->keepsPerson($person, $made, $order, $office, $level, $kind, $alone) === []) {
                    return [$person, null, $alone];
                }
            }
        }

        return [null, null, false];
    }

    /** How many people could look at it. */
    public function howMany(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind): int
    {
        $people = $this->people($made, $order, $office);
        $free = $people->filter(fn (User $one): bool => $this->keepsPerson($one, $made, $order, $office, $level, $kind) === [])->count();

        return $free > 0 ? $free : $people->filter(fn (User $one): bool => $this->keepsPerson($one, $made, $order, $office, $level, $kind, true) === [])->count();
    }

    public function askedForIt(User $person, WorkforceOrder $order): bool
    {
        return in_array((int) $person->id, [(int) $order->asked_by_user_id, (int) $order->on_behalf_of], true);
    }

    /** Whether nobody else of the office could look at it. */
    private function isAlone(User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind): bool
    {
        return $this->people($made, $order, $office)->every(fn (User $one): bool => (int) $one->id === (int) $person->id || $this->keepsPerson($one, $made, $order, $office, $level, $kind) !== []);
    }

    /** @return Collection<int, User> in the order they are asked */
    private function people(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office): Collection
    {
        $worker = $made->deployment;
        $today = $this->clock->today($office)->toDateString();
        $colleagues = WorkforcePerson::query()->where('office_id', $office->id)->orderBy('id')->get()->filter(static fn (WorkforcePerson $one): bool => $one->isHereOn($today));
        $reviewers = $colleagues->where('part', 'reviewer');
        $numbers = [
            $order->reviewer_user_id, $worker?->reviewer_user_id,
            ...$reviewers->where('department_id', $order->department_id)->pluck('user_id'), ...$reviewers->pluck('user_id'),
            $order->responsible_user_id, $worker?->responsible_user_id, ...$colleagues->pluck('user_id'), $order->on_behalf_of,
            ...self::whoeverHoldsTheRight($office),
        ];

        return collect(array_values(array_unique(array_filter($numbers))))->map(static fn (int|string $one): ?User => OfficesInReach::person((int) $one, (int) $office->id))->filter()->values();
    }

    /**
     * Everybody over somebody, from the nearest up.
     *
     * @param  Collection<int, WorkforceDeployment>  $others
     * @return list<int>
     */
    private static function over(Collection $others, int $of): array
    {
        $found = [];
        $at = $others->get($of)?->manager_deployment_id;

        while ($at !== null && ! in_array((int) $at, $found, true)) {
            $found[] = (int) $at;
            $at = $others->get((int) $at)?->manager_deployment_id;
        }

        return $found;
    }

    /**
     * Whoever may review in the office without being named in it, the owner after everybody else.
     *
     * @return list<int>
     */
    private static function whoeverHoldsTheRight(WorkforceOffice $office): array
    {
        return ReadOnce::of('who may review in the office '.$office->id, static fn (): array => User::query()->with(['role.permissions', 'permissionOverrides'])->where('is_active', true)->orderBy('id')->get()
            ->filter(static fn (User $one): bool => ($one->actsAsOwner() || $one->hasPermission(Permissions::WORKFORCE_REVIEW)) && OfficesInReach::holdsFor($one, Permissions::WORKFORCE_REVIEW, $office))
            ->sortBy(static fn (User $one): bool => $one->actsAsOwner())->modelKeys());
    }
}
