<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePerson;
use Illuminate\Database\Eloquent\Builder;

/**
 * All open work of somebody goes to somebody else: what an employee has before it retires, and what a colleague has
 * in hand or answers for before they leave. The board does each piece by itself and by its own rules, so what cannot
 * go stays where it is and says why. What runs is stopped and begun again by whoever has it then.
 */
final readonly class Handover
{
    public function __construct(private OrderBoard $board) {}

    /** @return Builder<WorkforceOrder> what is open in somebody's hands */
    public static function inHandOf(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return self::open($from)->when($from instanceof WorkforceDeployment, static fn (Builder $any): Builder => $any->where('deployment_id', $from->id),
            static fn (Builder $any): Builder => $any->whereNull('deployment_id')->whereIn('task_id', Task::query()->withoutGlobalScopes()->where('workforce_office_id', $from->office_id)->where('assigned_to', $from->user_id)->select('id')));
    }

    /** @return Builder<WorkforceOrder> what others do and a colleague answers for */
    public static function answeredForBy(WorkforcePerson $from): Builder
    {
        return self::open($from)->where(static fn (Builder $any): Builder => $any->where('responsible_user_id', $from->user_id)->orWhere('on_behalf_of', $from->user_id));
    }

    /**
     * @param  Assignee|null  $to  who has it from now on
     * @param  User|null  $answers  who answers for what the colleague answered for
     * @return array{handed: int, left: list<array{order: WorkforceOrder, problems: list<string>}>}
     */
    public function of(WorkforceDeployment|WorkforcePerson $from, WorkforceOffice $office, ?Assignee $to, ?User $answers, string $done, ?string $open, User $by): array
    {
        [$handed, $left] = [0, []];
        $acting = ActingFor::person($by, $office);
        $each = function (Builder $orders, \Closure $act) use ($office, $by, &$handed, &$left): void {
            // One after the other: handing on the first may already change what stands behind the next.
            foreach ($orders->orderBy('id')->pluck('id') as $one) {
                $order = WorkforceOrder::query()->withoutGlobalScopes()->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($one);
                $why = OrderRights::of($order, $by, $office)->whyNot('reassign');
                $problems = $why === null ? $act($order) : [$why];
                $problems === [] ? $handed++ : $left[(int) $order->id] = ['order' => $order, 'problems' => $problems];
            }
        };

        if ($from instanceof WorkforcePerson) {
            // First who answers: work in the hands of a colleague may be asked for by themselves.
            $each(self::answeredForBy($from), fn (WorkforceOrder $order): array => $answers === null ? ['name_who_answers'] : $this->board->answersNow($order, $acting, $from->user, $answers, $done));
        }

        $each(self::inHandOf($from), fn (WorkforceOrder $order): array => $to === null ? ['name_who_takes_it'] : $this->board->reassign($order, $acting, $to, $done, $open));

        return ['handed' => $handed, 'left' => array_values($left)];
    }

    /** @return Builder<WorkforceOrder> */
    private static function open(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return WorkforceOrder::query()->withoutGlobalScopes()->where('office_id', $from->office_id)->whereNotIn('stage', Stage::settled());
    }
}
