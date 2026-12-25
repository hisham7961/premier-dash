<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Orders\OrderWork;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The work that something of the academy was learned from. Whoever may not open that work is told nothing of what was
 * learned from it, and it is asked each time: the work itself names who may open it, and so does the record it is about.
 */
final readonly class WorkBehind
{
    public static function isClosed(WorkforceOrder $order, User $reader): bool
    {
        return ! self::openTo(WorkforceOrder::query()->whereKey($order->getKey()), $reader)->exists();
    }

    /**
     * Of these rows, those that came of no work or of work that is open to this reader.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $these
     * @return Builder<T>
     */
    public static function among(Builder $these, User $reader): Builder
    {
        return $these->where(static fn (Builder $any): Builder => $any->whereNull('order_id')->orWhereIn('order_id', self::openTo(WorkforceOrder::query(), $reader)->select('id')));
    }

    /**
     * @param  Builder<WorkforceOrder>  $orders
     * @return Builder<WorkforceOrder>
     */
    private static function openTo(Builder $orders, User $reader): Builder
    {
        return $orders->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where(static fn (Builder $any): Builder => $any
            ->where('kind', OrderWork::KIND)->orWhere(static fn (Builder $older): Builder => WorkIsAbout::to($reader)->among($older))));
    }

    /** What it was called, where its words are its own. Work about a record is not named: its title says what that record says. */
    public static function called(?WorkforceOrder $order): ?string
    {
        $task = $order?->task()->withoutGlobalScopes()->first();

        return $task instanceof Task && $task->kind === OrderWork::KIND && $task->title !== '' ? (string) $task->title : null;
    }
}
