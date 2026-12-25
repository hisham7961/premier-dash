<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which of what an office keeps somebody may be told, asked of the records at that moment. For an employee it is what
 * both may know: the person it works for, and the employee by its own place.
 *
 * What an item rests on (`needs`) and which office is in scope are asked by the scopes of the record itself.
 */
final readonly class Sight
{
    /**
     * @param  bool  $keeps  whether this person manages what the office remembers
     * @param  list<int>  $departments  whose words this person may read
     * @param  list<int>  $answersFor  departments this person answers for
     * @param  list<int>  $employees  deployments this person answers for
     * @param  list<int>|null  $itsDepartments  for an employee, those whose words it works by
     */
    private function __construct(
        private User $reader,
        public bool $keeps,
        public array $departments,
        public array $answersFor,
        public array $employees,
        private ?int $deployment,
        private ?array $itsDepartments,
    ) {}

    /** Inside the office. Where a ceiling will stand, it is asked before: what a person belongs to is no right of the employee. */
    public static function of(ActingFor $acting, string $today): self
    {
        return self::in($acting->office, $acting->user, $acting->deployment, $today);
    }

    /** For whoever stands in an office now, or null where nobody does. */
    public static function here(): ?self
    {
        $context = app(OfficeContext::class);

        return $context->office() === null || $context->reader() === null ? null : self::in($context->office(), $context->reader(), null, app(OfficeDay::class)->of($context->office()));
    }

    private static function in(WorkforceOffice $office, User $reader, ?WorkforceDeployment $deployment, string $today): self
    {
        $tree = WorkforceDepartment::query()->get(['id', 'parent_id', 'manager_user_id']);
        $up = $tree->pluck('parent_id', 'id')->all();
        $belongs = WorkforcePerson::query()->where('user_id', $reader->id)->whereNotNull('department_id')
            ->where(static fn (Builder $its): Builder => $its->whereNull('until_on')->orWhere('until_on', '>=', $today))->pluck('department_id')->map(intval(...))->all();
        $answers = self::under($tree->where('manager_user_id', $reader->id)->pluck('id')->map(intval(...))->all(), $up);
        $theirs = WorkforceDeployment::query()->where(static fn (Builder $any): Builder => $any->where('responsible_user_id', $reader->id)->orWhere('manager_user_id', $reader->id)->orWhere('reviewer_user_id', $reader->id))
            ->get(['id', 'department_id', 'responsible_user_id', 'manager_user_id']);
        $works = $deployment === null ? null : WorkforceDeployment::query()->find($deployment->id);

        return new self(
            $reader,
            OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_KNOWLEDGE, $office),
            array_values(array_unique([...self::above($belongs, $up), ...$answers, ...$theirs->pluck('department_id')->filter()->map(intval(...))->all()])),
            $answers,
            $theirs->pluck('id')->map(intval(...))->all(),
            $deployment === null ? null : (int) $deployment->id,
            $deployment === null ? null : self::above($works?->department_id === null ? [] : [(int) $works->department_id], $up),
        );
    }

    /**
     * Only what this reader may be told. Of what waits or was refused, somebody who does not manage it sees their
     * own words.
     *
     * @param  Builder<WorkforceKnowledge>  $items
     * @return Builder<WorkforceKnowledge>
     */
    public function narrow(Builder $items): Builder
    {
        if (! $this->keeps) {
            $items->where(fn (Builder $any): Builder => $any
                ->where(fn (Builder $open): Builder => $open->where('state', WorkforceKnowledge::APPROVED)->where(fn (Builder $its): Builder => $this->open($its)))
                ->orWhere(fn (Builder $own): Builder => $own->whereIn('state', [WorkforceKnowledge::PROPOSED, WorkforceKnowledge::REFUSED])->where('said_by_user_id', $this->reader->id)));
        }

        // What a personal assistant keeps is told to its person, and to nobody who manages what the office remembers.
        $items->where(fn (Builder $any): Builder => $any->whereNull('deployment_id')->orWhereIn('deployment_id', WorkforceDeployment::query()->seenBy($this->reader)->select('id')));

        // What an employee knows of its own is the narrower of the two.
        return $this->deployment === null ? $items : $items->where(fn (Builder $any): Builder => $any
            ->where('layer', WorkforceKnowledge::OF_THE_COMPANY)
            ->orWhereIn('department_id', $this->itsDepartments ?? [])
            ->orWhere('deployment_id', $this->deployment));
    }

    public function find(int $id): ?WorkforceKnowledge
    {
        return $this->narrow(WorkforceKnowledge::query())->find($id);
    }

    /** Whether words may be put where they are asked to be: somewhere this person belongs to. */
    public function mayWriteTo(string $layer, ?int $department, ?int $deployment): bool
    {
        if ($this->deployment !== null) {
            return $layer === WorkforceKnowledge::OF_AN_EMPLOYEE ? $deployment === $this->deployment
                : ($layer === WorkforceKnowledge::OF_THE_COMPANY || in_array($department, $this->itsDepartments ?? [], true));
        }

        return $this->keeps || match ($layer) {
            WorkforceKnowledge::OF_THE_WORK => in_array($department, $this->departments, true),
            WorkforceKnowledge::OF_AN_EMPLOYEE => $deployment !== null && WorkforceDeployment::query()->whereKey($deployment)->exists(),
            default => true,
        };
    }

    /**
     * @param  Builder<WorkforceKnowledge>  $items
     * @return Builder<WorkforceKnowledge>
     */
    private function open(Builder $items): Builder
    {
        return $items->where('visibility', WorkforceKnowledge::FOR_THE_OFFICE)
            ->orWhere(fn (Builder $its): Builder => $its->where('visibility', WorkforceKnowledge::FOR_THE_DEPARTMENT)->whereIn('department_id', $this->departments))
            ->orWhere(fn (Builder $its): Builder => $its->where('visibility', WorkforceKnowledge::CLOSE)
                ->where(fn (Builder $any): Builder => $any->whereIn('deployment_id', $this->employees)->orWhereIn('department_id', $this->answersFor)));
    }

    /**
     * @param  list<int>  $from
     * @param  array<int, int|null>  $up
     * @return list<int> these and what stands above them, whose standards hold below
     */
    private static function above(array $from, array $up): array
    {
        $all = [];

        foreach ($from as $one) {
            for ($at = $one; $at !== null && ! isset($all[$at]); $at = $up[$at] ?? null) {
                $all[$at] = true;
            }
        }

        return array_keys($all);
    }

    /**
     * @param  list<int>  $from
     * @param  array<int, int|null>  $up
     * @return list<int> these and everything under them
     */
    private static function under(array $from, array $up): array
    {
        return array_values(array_filter(array_keys($up), static fn (int $one): bool => array_intersect(self::above([$one], $up), $from) !== []));
    }
}
