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
 * All open work of somebody goes to somebody else: what an employee has or reviews before it retires, and what a
 * colleague has in hand, reviews or answers for before they leave. What their own assistant has is theirs. The board does each piece by itself and by its own rules, so what cannot
 * go stays where it is and says why. What runs is stopped and begun again by whoever has it then.
 */
final readonly class Handover
{
    public function __construct(private OrderBoard $board) {}

    /** @return Builder<WorkforceOrder> what is open in somebody's hands */
    public static function inHandOf(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return self::open($from)->when($from instanceof WorkforceDeployment, static fn (Builder $any): Builder => $any->where('deployment_id', $from->id),
            static fn (Builder $any): Builder => $any->where(static fn (Builder $either): Builder => $either->whereIn('deployment_id', $from->assistants()->select('id'))
                ->orWhere(static fn (Builder $own): Builder => $own->whereNull('deployment_id')->whereIn('task_id', Task::query()->withoutGlobalScopes()->where('workforce_office_id', $from->office_id)->where('assigned_to', $from->user_id)->select('id')))));
    }

    /** @return Builder<WorkforceOrder> what others do and a colleague answers for */
    public static function answeredForBy(WorkforcePerson $from): Builder
    {
        return self::open($from)->where(static fn (Builder $any): Builder => $any->where('responsible_user_id', $from->user_id)->orWhere('on_behalf_of', $from->user_id));
    }

    /** @return Builder<WorkforceOrder> what others do and somebody looks at before it is finished */
    public static function reviewedBy(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return $from instanceof WorkforceDeployment ? self::open($from)->where('reviewer_deployment_id', $from->id) : self::open($from)->where('reviewer_user_id', $from->user_id);
    }

    /** @return Builder<WorkforceOrder> every piece that stands on somebody's name, each once */
    public static function openWorkOf(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return self::open($from)->where(static fn (Builder $any): Builder => $any->whereIn('id', self::inHandOf($from)->select('id'))->orWhereIn('id', self::reviewedBy($from)->select('id'))
            ->when($from instanceof WorkforcePerson, static fn (Builder $more): Builder => $more->orWhereIn('id', self::answeredForBy($from)->select('id'))));
    }

    /**
     * @param  Assignee|null  $to  who has it from now on
     * @param  User|null  $answers  who answers for what the colleague answered for
     * @param  Assignee|null  $reviews  who reviews from now on; where nobody is named, whoever answers or has the rest
     * @param  list<int>|null  $only  the pieces that are meant. Named, they alone go to somebody else, and what it reviews stays with it
     * @return array{handed: int, left: list<array{order: WorkforceOrder, problems: list<string>}>}
     */
    public function of(WorkforceDeployment|WorkforcePerson $from, WorkforceOffice $office, ?Assignee $to, ?User $answers, ?Assignee $reviews, string $done, ?string $open, User $by, ?array $only = null): array
    {
        [$handed, $left] = [[], []];
        $acting = ActingFor::person($by, $office);
        $each = function (Builder $orders, \Closure $act) use ($office, $by, $only, &$handed, &$left): void {
            // One after the other: handing on the first may already change what stands behind the next.
            // What an assistant does for its person alone is no work of the office: it is neither shown nor handed to others.
            // What a closed meeting gave is handed on like the rest, and its title is not told.
            foreach ($orders->workOfTheOffice($by)->when($only !== null, static fn (Builder $all): Builder => $all->whereKey($only))->orderBy('id')->pluck('id') as $one) {
                $order = WorkforceOrder::query()->withoutGlobalScopes()->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($one);
                $why = OrderRights::of($order, $by, $office)->whyNot('reassign');
                $problems = $why === null ? $act($order) : [$why];

                if ($problems === []) {
                    $handed[(int) $order->id] = true;
                } else {
                    $left[(int) $order->id] = ['order' => $order, 'problems' => array_values(array_unique([...$left[(int) $order->id]['problems'] ?? [], ...$problems]))];
                }
            }
        };

        if ($from instanceof WorkforcePerson) {
            // First who answers: work in the hands of a colleague may be asked for by themselves.
            $each(self::answeredForBy($from), fn (WorkforceOrder $order): array => $answers === null ? ['name_who_answers'] : $this->board->answersNow($order, $acting, $from->user, $answers, $done));
        }

        // Then who reviews, judged beside whoever has it still.
        $reviews ??= $answers === null ? $to : Assignee::person($answers);
        $only === null && $each(self::reviewedBy($from), fn (WorkforceOrder $order): array => $reviews === null ? ['name_who_reviews'] : $this->board->reviewsNow($order, $acting, $from instanceof WorkforcePerson ? $from->user : $from, $reviews, $done));
        $each(self::inHandOf($from), fn (WorkforceOrder $order): array => $to === null ? ['name_who_takes_it'] : $this->board->reassign($order, $acting, $to, $done, $open));

        // A piece that stayed in one respect was not handed over, and one that changed in two is one piece.
        return ['handed' => count(array_diff_key($handed, $left)), 'left' => array_values($left)];
    }

    /** @return Builder<WorkforceOrder> */
    private static function open(WorkforceDeployment|WorkforcePerson $from): Builder
    {
        return WorkforceOrder::query()->withoutGlobalScopes()->where('office_id', $from->office_id)->whereNotIn('stage', Stage::settled());
    }
}
