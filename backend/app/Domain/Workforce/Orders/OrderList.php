<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** The orders of an office, narrowed and put in an order; and what waits for one person over all of theirs. */
final readonly class OrderList
{
    public const SORTS = ['due', 'newest', 'priority', 'waiting'];

    /** Groups of stages somebody asks for by one word. */
    public const GROUPS = [
        'open' => null,
        'held_up' => ['needs_answer', 'needs_approval', 'blocked', 'paused', 'failed'],
        'done' => ['completed', 'closed'],
    ];

    /** What a line of a list says about one. */
    public const WITH = ['deployment.employee', 'deployment.department', 'department'];

    /**
     * @param  array<string, mixed>  $by  as the request checked it
     * @return LengthAwarePaginator<int, WorkforceOrder>
     */
    public static function page(WorkforceOffice $office, User $reader, array $by, string $zone): LengthAwarePaginator
    {
        $orders = self::told(WorkforceOrder::query()->seenBy($reader)->where('workforce_orders.office_id', $office->id));
        $stage = $by['stage'] ?? null;

        if ($stage === 'open') {
            $orders->whereNotIn('stage', Stage::settled());
        } elseif ($stage !== null) {
            $orders->whereIn('stage', self::GROUPS[$stage] ?? [$stage]);
        }

        self::whoHasIt($orders, $by['who'] ?? null, $reader);

        foreach (['department' => 'department_id', 'project' => 'project_id', 'risk' => 'risk', 'kind' => 'workforce_orders.kind', 'parent' => 'parent_id'] as $name => $column) {
            $orders->when($by[$name] ?? null, static fn (Builder $some, mixed $one): Builder => $some->where($column, $one));
        }

        $orders
            ->when($by['role'] ?? null, static fn (Builder $some, string $role): Builder => $some->whereHas('deployment.employee', static fn (Builder $who): Builder => $who->where('template_key', $role)))
            ->when($by['entity'] ?? null, static fn (Builder $some, mixed $company): Builder => $some->whereJsonContains('input->companies', (int) $company))
            ->when($by['from'] ?? null, static fn (Builder $some, string $day): Builder => $some->where('workforce_orders.created_at', '>=', CarbonImmutable::parse($day, $zone)->startOfDay()->utc()))
            ->when($by['to'] ?? null, static fn (Builder $some, string $day): Builder => $some->where('workforce_orders.created_at', '<', CarbonImmutable::parse($day, $zone)->addDay()->startOfDay()->utc()))
            ->when($by['overdue'] ?? false, self::overdue(...))
            ->when(trim((string) ($by['words'] ?? '')) !== '', static fn (Builder $some): Builder => self::saying($some, mb_strtolower(Folded::text(trim((string) $by['words']))), $reader));

        match ($by['sort'] ?? 'due') {
            'newest' => $orders->orderByDesc('workforce_orders.id'),
            'priority' => $orders->orderByRaw("array_position(array['urgent', 'high', 'normal', 'low']::text[], priority::text)")->orderByRaw('due_at nulls last')->orderByDesc('workforce_orders.id'),
            'waiting' => $orders->orderByRaw('stage_at nulls last')->orderBy('workforce_orders.id'),
            default => $orders->orderByRaw('due_at nulls last')->orderByDesc('workforce_orders.id'),
        };

        return $orders->paginate((int) ($by['per_page'] ?? 25));
    }

    /**
     * By the words of its title and its purpose. Work about a record this reader may not open is not found by them:
     * its title says what that record says.
     *
     * @param  Builder<WorkforceOrder>  $orders
     * @param  string  $words  folded and in small letters
     * @return Builder<WorkforceOrder>
     */
    public static function saying(Builder $orders, string $words, User $reader): Builder
    {
        return $orders->whereRaw('found_by like ?', ['%'.addcslashes($words, '%_\\').'%'])
            ->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where(static fn (Builder $any): Builder => $any
                ->where('kind', OrderWork::KIND)->orWhere(static fn (Builder $older): Builder => WorkIsAbout::to($reader)->among($older))));
    }

    /** @param  Builder<WorkforceOrder>  $orders */
    public static function overdue(Builder $orders): Builder
    {
        return $orders->whereNotIn('stage', Stage::settled())->where('due_at', '<=', now()->utc());
    }

    /**
     * What waits for one person, in every office that is open to them, by what is asked of them.
     *
     * @return array<string, Builder<WorkforceOrder>>
     */
    public static function waitingFor(User $person): array
    {
        $open = static fn (): Builder => self::told(WorkforceOrder::query()->seenBy($person)->whereNotIn('stage', Stage::settled()));
        $answers = static fn (Builder $any): Builder => $any->where('responsible_user_id', $person->id)->orWhere(static fn (Builder $or): Builder => $or->whereNull('responsible_user_id')->where('on_behalf_of', $person->id));
        // What stands still and is with a person is that person's own, and they are told of it once.
        $isWithNobodyElse = static fn (Builder $one): Builder => $one->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where(static fn (Builder $any): Builder => $any->whereNull('assigned_to')->orWhere('assigned_to', '!=', $person->id)));
        // Whoever was asked for the look has it. Who the order names is asked by nobody where that is who asked for the work.
        $looks = static fn (): QueryBuilder => WorkforceReview::query()->whateverItNeeds()->toBase()->selectRaw('1')
            ->whereColumn('workforce_reviews.order_id', 'workforce_orders.id')->where('workforce_reviews.kind', WorkforceReview::DUE)->where('workforce_reviews.state', WorkforceReview::WAITING);

        return [
            'asks_you' => $open()->where('stage', Stage::NeedsAnswer->value)->where(static fn (Builder $any): Builder => $answers($any)->orWhere('asked_by_user_id', $person->id)),
            'to_review' => $open()->where('stage', Stage::InReview->value)->where(static fn (Builder $any): Builder => $any
                ->whereExists($looks()->where('workforce_reviews.reviewer_user_id', $person->id))
                ->orWhere(static fn (Builder $named): Builder => $named->where('reviewer_user_id', $person->id)->whereNotExists($looks()))
                ->orWhere(static fn (Builder $outside): Builder => $outside->where('stage_reason', OrderBoard::CONFIRMED_OUTSIDE)->where($answers))),
            'yours' => $open()->whereNotIn('stage', [Stage::NeedsAnswer->value])->where(static fn (Builder $any): Builder => $any->whereNull('stage_reason')->orWhere('stage_reason', '<>', OrderBoard::DECLINED))->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where('assigned_to', $person->id)),
            // Whoever answers for it gives it to another.
            'declined' => $open()->where('stage_reason', OrderBoard::DECLINED)->where($answers),
            'stands_still' => $isWithNobodyElse($open()->whereIn('stage', [Stage::NeedsApproval->value, Stage::Blocked->value, Stage::Failed->value])->where(static fn (Builder $any): Builder => $any->whereNull('stage_reason')->orWhere('stage_reason', '<>', OrderBoard::DECLINED))->where($answers)),
        ];
    }

    /**
     * @param  Builder<WorkforceOrder>  $orders
     * @return Builder<WorkforceOrder>
     */
    private static function told(Builder $orders): Builder
    {
        return $orders->with([...self::WITH, 'task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')]);
    }

    private static function whoHasIt(Builder $orders, ?string $who, User $reader): void
    {
        $task = static fn (Builder $some, \Closure $of): Builder => $some->whereHas('task', static fn (Builder $one): Builder => $of($one->withoutGlobalScopes()));
        $named = Who::read($who === 'me' ? 'u'.$reader->id : $who);

        match (true) {
            $who === null => null,
            $who === 'nobody' => $task($orders->whereNull('deployment_id'), static fn (Builder $one): Builder => $one->whereNull('assigned_to')),
            $named === null => $orders->whereRaw('1 = 0'),
            $named[0] === 'employee' => $orders->where('deployment_id', $named[1]),
            default => $task($orders, static fn (Builder $one): Builder => $one->where('assigned_to', $named[1])),
        };
    }
}
