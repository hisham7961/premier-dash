<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Models\AiSpend;

/**
 * Whose work something is paid for: an office, and in it a department, an employee, the kind of work it was made for,
 * a project, a piece of work with everything above it, and one run. Numbers only: what they stand for is known by
 * whoever names the account ({@see NamesTheAccount}).
 */
final readonly class ChargedTo
{
    /**
     * @param  int|null  $project  the nearest one, which it is told under
     * @param  list<int>  $orders  the piece of work and every one it was cut from, so that the limit of the whole holds
     * @param  bool  $urgent  it may use what a budget keeps for urgent work
     * @param  bool  $rests  nothing is to be begun there now, whatever the money says
     * @param  list<Bound>  $bounds  limits that stand on the work itself and are in no budget
     * @param  list<int>  $projects  that one and those of every order above, so that the budget of each holds
     */
    public function __construct(
        public int $office,
        public ?int $department = null,
        public ?int $deployment = null,
        public ?string $role = null,
        public ?int $project = null,
        public ?int $order = null,
        public array $orders = [],
        public ?int $run = null,
        public ?int $purse = null,
        public ?string $skill = null,
        public bool $urgent = false,
        public bool $rests = false,
        public array $bounds = [],
        public array $projects = [],
    ) {}

    /** The account a row was written for. What bounds it is asked of whoever names accounts. */
    public static function ofRow(AiSpend $row): ?self
    {
        $number = static fn (string $column): ?int => $row->getAttribute($column) === null ? null : (int) $row->getAttribute($column);

        return $row->workforce_office_id === null ? null : new self(
            (int) $row->workforce_office_id, $number('workforce_department_id'), $number('workforce_deployment_id'), $row->workforce_role, $number('workforce_project_id'),
            $number('workforce_order_id'), array_map(intval(...), $row->workforce_orders ?? []), $number('workforce_run_id'), $number('workforce_purse_id'), $row->workforce_skill,
            projects: array_map(intval(...), $row->workforce_projects ?? []),
        );
    }

    /** Whether both are the same work, so that what holds for one now holds for the other. */
    public function isTheWorkOf(self $other): bool
    {
        return [$this->office, $this->deployment, $this->order, $this->purse] === [$other->office, $other->deployment, $other->order, $other->purse];
    }

    /** @return array<string, mixed> as `ai_spend` has it */
    public function columns(): array
    {
        return [
            'workforce_office_id' => $this->office, 'workforce_department_id' => $this->department, 'workforce_deployment_id' => $this->deployment,
            'workforce_role' => $this->role, 'workforce_project_id' => $this->project, 'workforce_projects' => $this->projects === [] ? null : $this->projects, 'workforce_order_id' => $this->order,
            'workforce_orders' => $this->orders === [] ? null : $this->orders, 'workforce_run_id' => $this->run, 'workforce_purse_id' => $this->purse, 'workforce_skill' => $this->skill,
        ];
    }
}
