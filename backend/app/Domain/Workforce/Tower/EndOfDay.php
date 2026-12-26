<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a day of an office came to, for one reader: what was finished and with which result, what did not succeed and
 * why, what is open now, and what comes tomorrow. What was set for the day after one that is over is kept nowhere, and
 * is said to be unknown. It is counted from the records and from nothing else, and asks no
 * model for a word. Called inside the office, as its reader.
 */
final readonly class EndOfDay
{
    /** The schedules have moved on, and work that was due has been done since. */
    private const NOT_KEPT = 'what_was_set_is_not_kept';

    /** So many of each are named. The counts are of all. */
    private const MOST = 50;

    public function __construct(private OfficeHours $hours, private Deliverables $results) {}

    /** @return array<string, mixed> */
    public function of(WorkforceOffice $office, User $reader, CarbonImmutable $day): array
    {
        $hours = $this->hours->of($office);
        $from = CarbonImmutable::parse($day->toDateString(), $hours['zone']);
        [$to, $after] = [$from->addDay(), $from->addDays(2)];
        $isOver = $to->isPast();
        $about = WorkIsAbout::to($reader);
        $row = static fn (WorkforceOrder $one): array => [
            'order' => (int) $one->id, 'title' => $one->task === null || $about->isClosed($one->task) ? null : (string) $one->task->title, 'to' => Who::pageOfOrder($one),
            'who' => $one->deployment !== null ? Who::employee($one->deployment) : Who::person($one->task?->assignee), 'at' => $one->stage_at?->toIso8601String(),
        ];
        $why = static fn (string $reason): array => ['key' => $reason, 'en' => WhyItStands::said($reason, 'en') ?? WhyItStands::said('another', 'en'), 'ar' => WhyItStands::said($reason, 'ar') ?? WhyItStands::said('another', 'ar')];

        $finished = self::finished($office, $from, $to);
        $failed = self::failed($office, $from, $to);
        $open = self::orders($office)->whereNotIn('stage', Stage::settled());
        $late = OrderList::overdue(self::orders($office));
        $due = self::orders($office)->whereNotIn('stage', Stage::settled())->where('due_at', '>', $to->utc())->where('due_at', '<=', $after->utc());
        $schedules = $isOver ? new Collection : WorkforceSchedule::query()->where('office_id', $office->id)->with(['deployment.employee', 'deployment.department'])->inForce()->paused(false)->where('next_at', '<', $after->utc())->orderBy('next_at')->get();
        // One that comes again today and tomorrow is asked for tomorrow by its rhythm, not by its next time alone.
        $tomorrow = $schedules->map(function (WorkforceSchedule $one) use ($office, $hours, $to, $after): ?array {
            $next = $this->hours->cadence($one, $office, $hours)->after(max($to->subSecond(), now()->toImmutable()));

            return $next->greaterThanOrEqualTo($after) ? null : ['schedule' => (int) $one->id, 'names' => $one->names, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'at' => $next->toIso8601String(), 'there' => OfficeHours::there($next, $hours['zone'])];
        })->filter()->sortBy('at')->values()->all();
        $counts = ['finished' => (clone $finished)->count(), 'failed' => (clone $failed)->count(), 'open' => (clone $open)->count(), 'late' => (clone $late)->count(), 'due_tomorrow' => $isOver ? null : (clone $due)->count(), 'tomorrow' => $isOver ? null : count($tomorrow)];
        $with = static fn (Builder $some): Collection => $some->with(['deployment.employee', 'deployment.department', 'task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')])->orderBy('stage_at')->orderBy('id')->limit(self::MOST)->get()
            ->tap(static fn (Collection $found): WorkIsAbout => $about->ahead($found->pluck('task')));

        return [
            'day' => $from->toDateString(), 'today' => CarbonImmutable::now($hours['zone'])->toDateString(), 'zone' => $hours['zone'], 'is_over' => $isOver, 'as_of' => now()->toIso8601String(), 'counts' => $counts,
            'finished' => $with($finished)->tap(fn (Collection $found) => $this->results->ahead($found, $office))->map(fn (WorkforceOrder $one): array => $row($one) + ['result' => $this->results->passed($one)])->all(),
            'failed' => $this->withWhatWasDone($with($failed), $from, $to, static fn (WorkforceOrder $one, string $was): array => $row($one) + ['why' => $why($was)]),
            'open' => $with($open)->map(static fn (WorkforceOrder $one): array => $row($one) + ['stage' => $one->stage->value, 'due_on' => $one->due_on?->toDateString(), 'is_overdue' => $one->due_at !== null && $one->due_at->isPast()])->all(),
            'tomorrow' => $isOver ? null : ['schedules' => $tomorrow, 'due' => $with($due)->map(static fn (WorkforceOrder $one): array => $row($one) + ['due_on' => $one->due_on?->toDateString()])->all()],
            'why_no_tomorrow' => $isOver ? ['key' => self::NOT_KEPT, 'en' => WhyItStands::said(self::NOT_KEPT, 'en'), 'ar' => WhyItStands::said(self::NOT_KEPT, 'ar')] : null,
            'sentence' => self::sentence($counts, $isOver),
        ];
    }

    /** What was finished in these hours, as a whole: a part of it is told with it. @return Builder<WorkforceOrder> */
    public static function finished(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return self::orders($office)->whereNull('parent_id')->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])
            ->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where('completed_at', '>=', $from->utc())->where('completed_at', '<', $to->utc()));
    }

    /** What failed in these hours, and stays what failed then when it was put right later. @return Builder<WorkforceOrder> */
    public static function failed(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return self::orders($office)->where(static fn (Builder $any): Builder => $any
            ->where(static fn (Builder $now): Builder => $now->where('stage', Stage::Failed->value)->where('stage_at', '>=', $from->utc())->where('stage_at', '<', $to->utc()))
            ->orWhereIn('workforce_orders.id', self::failings($office, $from, $to)->select('order_id')));
    }

    /** @return Builder<WorkforceEvent> */
    private static function failings(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return WorkforceEvent::query()->where('office_id', $office->id)->where('type', EventType::OrderStage->value)->where('facts->to', Stage::Failed->value)
            ->where('at', '>=', $from->utc())->where('at', '<', $to->utc());
    }

    /**
     * Why each failed on that day, and where it has moved on since, who moved it and where it stands now.
     *
     * @param  Collection<int, WorkforceOrder>  $orders
     * @param  callable(WorkforceOrder, string): array<string, mixed>  $told
     * @return list<array<string, mixed>>
     */
    private function withWhatWasDone(Collection $orders, CarbonImmutable $from, CarbonImmutable $to, callable $told): array
    {
        $moves = WorkforceEvent::query()->whereIn('order_id', $orders->modelKeys())->where('type', EventType::OrderStage->value)->where('at', '>=', $from->utc())->orderBy('seq')->get()->groupBy('order_id');
        $people = User::query()->withTrashed()->whereIn('id', $moves->flatten()->where('actor_kind', Actor::PERSON)->pluck('actor_id'))->pluck('name', 'id');

        return $orders->map(static function (WorkforceOrder $one) use ($moves, $people, $to, $told): array {
            $its = $moves->get($one->id, new Collection);
            $failing = $its->last(static fn (WorkforceEvent $move): bool => ($move->facts['to'] ?? null) === Stage::Failed->value && $move->at->lt($to));
            $next = $failing === null || $one->stage === Stage::Failed ? null : $its->first(static fn (WorkforceEvent $move): bool => $move->seq > $failing->seq);
            $key = ($next?->facts['to'] ?? null) === Stage::Cancelled->value ? 'called_off' : 'taken_up';
            $by = $next?->actor_kind === Actor::PERSON ? $people->get($next->actor_id) : null;
            $say = static fn (string $in): string => (string) __('workforce_ops.day.since.'.$key.($by === null ? '' : '_by'), ['name' => $by], $in);

            return $told($one, (string) ($failing?->facts['why'] ?? $one->stage_reason)) + ['since' => $next === null ? null : ['at' => $next->at->toIso8601String(), 'stage' => $one->stage->value, 'en' => $say('en'), 'ar' => $say('ar')]];
        })->all();
    }

    /**
     * @param  array<string, int|null>  $counts
     * @param  bool  $isOver  what is open is then what is open now, and of the day after nothing is said
     * @return array{en: string, ar: string}
     */
    public static function sentence(array $counts, bool $isOver = false): array
    {
        $said = [];
        $now = $isOver ? '_now' : '';

        foreach (['en', 'ar'] as $locale) {
            $say = static fn (string $key): string => (string) __('workforce_ops.day.'.$key, array_map(strval(...), $counts), $locale);
            $said[$locale] = implode(' ', array_filter([
                $say($counts['finished'] === 0 ? 'nothing_finished' : 'finished'), $counts['failed'] === 0 ? null : $say('failed'),
                $counts['open'] === 0 ? $say('nothing_open'.$now) : $say(($counts['late'] === 0 ? 'open' : 'open_and_late').$now),
                $isOver ? null : $say($counts['tomorrow'] + $counts['due_tomorrow'] === 0 ? 'nothing_tomorrow' : 'tomorrow'),
            ]));
        }

        return $said;
    }

    /** @return Builder<WorkforceOrder> */
    private static function orders(WorkforceOffice $office): Builder
    {
        return WorkforceOrder::query()->where('workforce_orders.office_id', $office->id);
    }
}
