<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\StillHere;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use App\Models\WorkforceReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may look at a result, and who is asked. Nobody looks at what they made, at a part of what they made, at what
 * they asked for, or at the work of whoever stands over or under them. Of two results that are laid side by side this
 * is asked of both. Where an office has one person and nobody else, that person may look all the same, and the review
 * says so.
 */
final readonly class WhoMayReview
{
    /** What the platform asks of somebody who states a qualification, by the kind of work. One of them is enough. */
    private const QUALIFIED = [
        KindOfWork::LAW => [Permissions::LEGAL_APPROVE_RULES, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_APPROVE_CLOSING, Permissions::TAX_APPROVE_RETURNS],
        KindOfWork::FINANCE => [Permissions::FINANCE_APPROVE_CLASSIFICATION, Permissions::FINANCE_APPROVE_CONSOLIDATION, Permissions::LEGAL_APPROVE_CLOSING, Permissions::TAX_APPROVE_RETURNS],
    ];

    public function __construct(private OfficeClock $clock, private Holds $holds, private StillHere $here) {}

    /**
     * What keeps a person from one review, whichever results lie in it.
     *
     * @return list<string>
     */
    public function keepsFrom(WorkforceReview $review, User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $kind = KindOfWork::OTHER): array
    {
        return $this->keepsPerson($person, $made, $order, $office, $review->level, $kind, evenIfAlone: true, beside: self::besideIn($review));
    }

    /**
     * What keeps a person from it.
     *
     * @param  WorkforceDeliverable|null  $beside  the other result, where two are laid side by side
     * @return list<string>
     */
    public function keepsPerson(User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level = 'person', string $kind = KindOfWork::OTHER, bool $evenIfAlone = false, ?WorkforceDeliverable $beside = null): array
    {
        $problems = $this->shutsOut($person, $made, $order, $office, $level, $kind);
        $near = $this->tooNear($person, $made, $order, $beside);

        if ($beside !== null) {
            $problems = array_values(array_unique([...$problems, ...$this->shutsOut($person, $beside, self::orderOf($beside), $office, $level, $kind)]));
        }

        return $problems === [] && $evenIfAlone && $near !== [] && $this->isAlone($person, $made, $order, $office, $level, $kind, $beside) ? [] : [...$problems, ...$near];
    }

    /**
     * In what a person is too near to it to be independent. Only where nobody else is there do they look all the same.
     *
     * @return list<string>
     */
    public function tooNear(User $person, WorkforceDeliverable $made, WorkforceOrder $order, ?WorkforceDeliverable $beside = null): array
    {
        $near = array_keys(array_filter([
            'stands_over_whoever_made_it' => in_array((int) $person->id, self::peopleOver($made, $order), true),
            'made_a_part_of_it' => self::madeAPart($person, $order),
            'asked_for_it_themselves' => $this->askedForIt($person, $order),
        ]));

        return $beside === null ? $near : array_values(array_unique([...$near, ...$this->tooNear($person, $beside, self::orderOf($beside))]));
    }

    /** @return list<string> what no exception opens */
    private function shutsOut(User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind): array
    {
        $isHere = $this->here->is($person, $office);
        $holds = $isHere && OfficesInReach::whyNot($person, (int) $office->id) === null ? OfficesInReach::heldAt($person, (int) $office->id) : [];
        $has = static fn (string $one): bool => $person->actsAsOwner() || in_array($one, $holds, true);
        $worker = $made->deployment;
        $wrote = $worker === null ? self::whoWrote($order) : null;

        return array_keys(array_filter([
            'may_not_review' => ! $isHere || $holds === [] && ! $person->actsAsOwner() || ! $has(Permissions::WORKFORCE_REVIEW),
            'it_is_private' => $order->private_to !== null && (int) $order->private_to !== (int) $person->id,
            'may_not_see_it' => array_any($made->needs, static fn (string $one): bool => ! $has($one)),
            'made_it_themselves' => $wrote !== null && (int) $wrote === (int) $person->id,
            'is_not_qualified_for_it' => $level === 'qualified' && ! array_any(self::QUALIFIED[$kind] ?? array_merge(...array_values(self::QUALIFIED)), $has),
        ]));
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
        $parts = self::partsOf($order)->pluck('deployment_id')->all();

        $problems = array_keys(array_filter([
            'only_a_person_may' => WhoLooks::stricter($level, 'reviewer') !== 'reviewer',
            'works_in_another_office' => (int) $one->office_id !== (int) $office->id,
            'is_not_at_work' => ! $one->isAtWork(),
            'it_is_private' => $order->private_to !== null,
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

        return $problems === [] && $this->isHeld($one, $order, $office) ? ['is_held'] : $problems;
    }

    /**
     * Whether somebody holds the employee that would look or the work itself. Open work goes no further either while
     * whoever made it is held.
     */
    public function isHeld(WorkforceDeployment $one, WorkforceOrder $order, WorkforceOffice $office): bool
    {
        $person = $order->behalf;
        $isHeld = fn (?WorkforceDeployment $who): bool => $who !== null && $person !== null && $this->holds->on(ActingFor::employee($who, $person, $office, [], $order)) !== null;

        return $isHeld($one) || (! $order->stage->isSettled() && $isHeld($order->deployment));
    }

    /**
     * Who is asked: whoever is named for it first, then whoever has the part of a reviewer, then whoever answers for it.
     *
     * @param  list<int>  $but  people who are not asked, because they said already that they cannot say
     * @return array{0: User|null, 1: WorkforceDeployment|null, 2: bool} and whether they are too near to it, being the only one
     */
    public function choose(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind = KindOfWork::OTHER, ?WorkforceDeliverable $beside = null, array $but = []): array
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

        $people = $this->people($made, $order, $office)->reject(static fn (User $one): bool => in_array((int) $one->id, $but, true));

        foreach ([false, true] as $alone) {
            foreach ($people as $person) {
                if ($this->keepsPerson($person, $made, $order, $office, $level, $kind, $alone, $beside) === []) {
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
    private function isAlone(User $person, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $level, string $kind, ?WorkforceDeliverable $beside): bool
    {
        return $this->people($made, $order, $office)->every(fn (User $one): bool => (int) $one->id === (int) $person->id || $this->keepsPerson($one, $made, $order, $office, $level, $kind, beside: $beside) !== []);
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

    /** The other result of a review in which two lie side by side. */
    public static function besideIn(WorkforceReview $review): ?WorkforceDeliverable
    {
        return $review->beside_id === null ? null : WorkforceDeliverable::query()->whateverItNeeds()->find($review->beside_id);
    }

    private static function orderOf(WorkforceDeliverable $made): WorkforceOrder
    {
        return WorkforceOrder::query()->whateverItNeeds()->findOrFail($made->order_id);
    }

    /** The work a whole is made of: what was given out from it, and what it waited for. */
    private static function partsOf(WorkforceOrder $order): Builder
    {
        return WorkforceOrder::query()->whateverItNeeds()->where('workforce_orders.office_id', $order->office_id)
            ->where(static fn ($parts) => $parts->where('workforce_orders.parent_id', $order->id)->orWhereIn('workforce_orders.id', $order->waitsFor()->select('workforce_orders.id')));
    }

    /** Whether a person did a part of it with their own hands. Who finished the work of an employee did not make it. */
    private static function madeAPart(User $person, WorkforceOrder $order): bool
    {
        return self::partsOf($order)->whereNull('workforce_orders.deployment_id')->join('tasks', 'tasks.id', '=', 'workforce_orders.task_id')
            ->where(static fn ($its) => $its->where('tasks.assigned_to', $person->id)->orWhere('tasks.completed_by', $person->id))->exists();
    }

    /** @return list<int> the people who lead whoever made it, and those who lead the employees over them */
    private static function peopleOver(WorkforceDeliverable $made, WorkforceOrder $order): array
    {
        $worker = $made->deployment;

        if ($worker === null) {
            return self::managersOf(self::whoWrote($order), (int) $order->office_id);
        }

        $others = WorkforceDeployment::query()->where('office_id', $worker->office_id)->get(['id', 'office_id', 'manager_deployment_id', 'manager_user_id'])->keyBy('id');

        return array_values(array_filter([(int) $worker->manager_user_id, ...array_map(static fn (int $one): int => (int) $others->get($one)?->manager_user_id, self::over($others, (int) $worker->id))]));
    }

    /** Whoever did it by hand: the one it was given to, and else the one who finished it. */
    private static function whoWrote(WorkforceOrder $order): ?int
    {
        $task = $order->task()->withoutGlobalScopes()->first(['id', 'assigned_to', 'completed_by']);
        $who = $task->assigned_to ?? $task->completed_by ?? null;

        return $who === null ? null : (int) $who;
    }

    /** @return list<int> who leads a colleague in this office, and who leads them */
    private static function managersOf(?int $person, int $office): array
    {
        $leads = WorkforcePerson::query()->where('office_id', $office)->whereNotNull('manager_user_id')->pluck('manager_user_id', 'user_id');
        $found = [];

        while ($person !== null && ($over = $leads->get($person)) !== null && ! in_array((int) $over, $found, true)) {
            $found[] = $person = (int) $over;
        }

        return $found;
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
            ->tap(OfficesInReach::ahead(...))
            ->filter(static fn (User $one): bool => ($one->actsAsOwner() || $one->hasPermission(Permissions::WORKFORCE_REVIEW)) && OfficesInReach::holdsFor($one, Permissions::WORKFORCE_REVIEW, $office))
            ->sortBy(static fn (User $one): bool => $one->actsAsOwner())->modelKeys());
    }
}
