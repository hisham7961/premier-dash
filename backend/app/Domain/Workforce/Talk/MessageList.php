<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Who;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMessage;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** The messages of an office as one person may read them: their inbox, what stands with a piece of work, and one thread. */
final readonly class MessageList
{
    /** So many messages of one thread are shown at once. */
    public const MOST = 200;

    public const BOXES = ['inbox', 'unread', 'mentions', 'sent', 'all'];

    public function __construct(private WhatItPointsTo $references) {}

    /** @return Builder<WorkforceMessage> whatever this reader may open: not what an assistant of somebody else is told, nor a meeting they are not in */
    public static function openTo(User $reader): Builder
    {
        $theirs = static fn (): Builder => WorkforceDeployment::query()->seenBy($reader)->select('id');

        return WorkforceMessage::query()
            ->where(static fn (Builder $any): Builder => $any->whereNull('order_id')->orWhereIn('order_id', WorkforceOrder::query()->withoutGlobalScope(OfficeNeedsScope::class)->seenBy($reader)->select('id')))
            ->where(static fn (Builder $any): Builder => $any->whereNull('meeting_id')->orWhereIn('meeting_id', MeetingRights::openTo($reader)->select('id')))
            ->where(static fn (Builder $any): Builder => $any->whereNull('from_deployment_id')->orWhereIn('from_deployment_id', $theirs()))
            ->where(static fn (Builder $any): Builder => $any->whereNull('to_deployment_id')->orWhereIn('to_deployment_id', $theirs()));
    }

    /**
     * @param  array{box?: string, kind?: string|null, order?: int|null, project?: int|null, department?: int|null, meeting?: int|null, employee?: int|null, page?: int, per_page?: int}  $by
     * @return LengthAwarePaginator<int, WorkforceMessage>
     */
    public function page(WorkforceOffice $office, User $reader, array $by): LengthAwarePaginator
    {
        $box = $by['box'] ?? 'inbox';
        $mine = static fn (bool $unread) => WorkforceMessageRead::query()->where('user_id', $reader->id)->when($unread, static fn (Builder $one): Builder => $one->whereNull('read_at'))->select('message_id');
        $found = self::openTo($reader)->where('office_id', $office->id)
            ->when($box === 'inbox' || $box === 'unread', static fn (Builder $one): Builder => $one->whereIn('id', $mine($box === 'unread')))
            ->when($box === 'mentions', static fn (Builder $one): Builder => $one->whereIn('id', $mine(false)->where('why', 'mention')))
            ->when($box === 'sent', static fn (Builder $one): Builder => $one->where('from_user_id', $reader->id))
            ->when(isset($by['kind']), static fn (Builder $one): Builder => $one->where('kind', $by['kind']))
            ->when(isset($by['employee']), static fn (Builder $one): Builder => $one->where(static fn (Builder $any): Builder => $any->where('from_deployment_id', $by['employee'])->orWhere('to_deployment_id', $by['employee'])));

        foreach (WorkforceMessage::ABOUT as $key => $column) {
            isset($by[$key]) && $found->where($column, $by[$key]);
        }

        return $found->with(self::WITH)->orderByDesc('id')->paginate(min(100, (int) ($by['per_page'] ?? 25)), page: (int) ($by['page'] ?? 1));
    }

    /** @return array{unread: int, inbox: int} */
    public function counts(WorkforceOffice $office, User $reader): array
    {
        $open = WorkforceMessageRead::query()->where('user_id', $reader->id)->whereIn('message_id', self::openTo($reader)->where('office_id', $office->id)->select('id'));

        return ['inbox' => (clone $open)->count(), 'unread' => $open->whereNull('read_at')->count()];
    }

    /** @return list<WorkforceMessage> the one it began with and every answer to it, in the order they came; the answers to those as well */
    public function thread(WorkforceMessage $message, User $reader): array
    {
        $first = $message;

        for ($up = 0; $first->answers_id !== null && $up < 50; $up++) {
            $above = self::openTo($reader)->find($first->answers_id);

            if ($above === null) {
                break;
            }

            $first = $above;
        }

        $all = [(int) $first->id];
        $next = $all;

        while ($next !== [] && count($all) < self::MOST) {
            $next = array_map(intval(...), self::openTo($reader)->whereIn('answers_id', $next)->whereNotIn('id', $all)->orderBy('id')->limit(self::MOST)->pluck('id')->all());
            $all = [...$all, ...$next];
        }

        return self::openTo($reader)->with(self::WITH)->whereKey($all)->orderBy('id')->get()->all();
    }

    /**
     * @param  iterable<WorkforceMessage>  $messages
     * @return list<array<string, mixed>>
     */
    public function lines(iterable $messages, User $reader): array
    {
        $all = collect($messages);
        $reads = WorkforceMessageRead::query()->whereIn('message_id', $all->pluck('id'))->with('user:id,name')->get()->groupBy('message_id');
        $came = WhatCameOut::of($all->pluck('asked_order_id')->filter()->map(intval(...))->values()->all(), $reader);
        $orders = WorkforceOrder::query()->seenBy($reader)->whereKey($all->pluck('order_id')->merge($all->pluck('asked_order_id'))->filter()->unique())->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->get();
        $lines = array_column(WhatItDoes::lines($orders, $reader), null, 'id');

        return $all->map(function (WorkforceMessage $one) use ($reader, $reads, $came, $lines): array {
            $refs = $this->references->shown($one->refs, $reader);
            $its = $reads[$one->id] ?? collect();
            $mine = $its->firstWhere('user_id', $reader->id);
            $what = array_find_key(WorkforceMessage::ABOUT, static fn (string $column): bool => $one->{$column} !== null);
            $id = (int) $one->{WorkforceMessage::ABOUT[$what]};

            return [
                'id' => (int) $one->id, 'kind' => $one->kind, 'at' => $one->created_at->toIso8601ZuluString(), 'words' => $one->words, 'words_are_gone' => $one->words_gone_at !== null,
                'from' => Who::employee($one->fromEmployee) ?? Who::person($one->fromPerson), 'on_behalf_of' => $one->from_deployment_id === null ? null : Who::person($one->behalf), 'to' => Who::employee($one->toEmployee) ?? Who::person($one->toPerson),
                'about' => ['kind' => $what, 'id' => $id, 'title' => match ($what) {
                    'order' => $lines[$id]['title'] ?? null,
                    'department' => $one->department?->name_en,
                    'meeting' => $one->meeting?->subject,
                    default => null,
                }, 'title_ar' => $what === 'department' ? $one->department?->name_ar : null, 'to' => match ($what) {
                    'order' => $lines[$id]['to'] ?? null,
                    'meeting' => $one->meeting === null ? null : MeetingRights::page($one->meeting),
                    default => null,
                }],
                'refs' => $refs, 'withheld' => count(array_filter($refs, static fn (array $ref): bool => $ref['kind'] === 'withheld')), 'answers' => $one->answers_id,
                // What a request became, and what came out of it. Nobody writes that answer; it is the result of the work.
                'asked' => $one->asked_order_id === null ? null : ($lines[$one->asked_order_id] ?? ['id' => (int) $one->asked_order_id, 'title' => null]) + ['came_out' => $came[$one->asked_order_id] ?? null],
                'in_your_inbox' => $mine === null ? null : ['why' => $mine->why, 'read_at' => $mine->read_at?->toIso8601ZuluString()],
                // That somebody was told is said where the notice is there, and that they read it where they opened it.
                'told' => $one->from_user_id !== (int) $reader->id ? null : $its->map(static fn (WorkforceMessageRead $read): array => ['person' => $read->user?->name, 'why' => $read->why, 'told_at' => $read->told_at?->toIso8601ZuluString(), 'read_at' => $read->read_at?->toIso8601ZuluString()])->values()->all(),
            ];
        })->values()->all();
    }

    private const WITH = ['fromEmployee.employee', 'fromEmployee.department', 'toEmployee.employee', 'toEmployee.department', 'fromPerson:id,name', 'toPerson:id,name', 'behalf:id,name', 'department', 'meeting'];
}
