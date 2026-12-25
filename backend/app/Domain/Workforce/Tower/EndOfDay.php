<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a day of an office came to, for one reader: what was finished and with which result, what did not succeed and
 * why, what is still open, and what comes tomorrow. It is counted from the records and from nothing else, and asks no
 * model for a word. Called inside the office, as its reader.
 */
final readonly class EndOfDay
{
    /** So many of each are named. The counts are of all. */
    private const MOST = 50;

    public function __construct(private OfficeHours $hours, private Deliverables $results) {}

    /** @return array<string, mixed> */
    public function of(WorkforceOffice $office, User $reader, CarbonImmutable $day): array
    {
        $hours = $this->hours->of($office);
        $from = CarbonImmutable::parse($day->toDateString(), $hours['zone']);
        [$to, $after] = [$from->addDay(), $from->addDays(2)];
        $about = WorkIsAbout::to($reader);
        $row = static fn (WorkforceOrder $one): array => [
            'order' => (int) $one->id, 'title' => $one->task === null || $about->isClosed($one->task) ? null : (string) $one->task->title, 'to' => Who::pageOfOrder($one),
            'who' => $one->deployment !== null ? Who::employee($one->deployment) : Who::person($one->task?->assignee), 'at' => $one->stage_at?->toIso8601String(),
        ];
        $why = static fn (WorkforceOrder $one): array => ['key' => $one->stage_reason, 'en' => WhyItStands::said((string) $one->stage_reason, 'en') ?? WhyItStands::said('another', 'en'), 'ar' => WhyItStands::said((string) $one->stage_reason, 'ar') ?? WhyItStands::said('another', 'ar')];

        $finished = self::finished($office, $from, $to);
        $failed = self::failed($office, $from, $to);
        $open = self::orders($office)->whereNotIn('stage', Stage::settled());
        $late = OrderList::overdue(self::orders($office));
        $due = self::orders($office)->whereNotIn('stage', Stage::settled())->where('due_at', '>', $to->utc())->where('due_at', '<=', $after->utc());
        $schedules = WorkforceSchedule::query()->where('office_id', $office->id)->with('deployment.employee')->inForce()->paused(false)->where('next_at', '<', $after->utc())->orderBy('next_at')->get();
        // One that comes again today and tomorrow is asked for tomorrow by its rhythm, not by its next time alone.
        $tomorrow = $schedules->map(function (WorkforceSchedule $one) use ($office, $hours, $to, $after): ?array {
            $next = $this->hours->cadence($one, $office, $hours)->after(max($to->subSecond(), now()->toImmutable()));

            return $next->greaterThanOrEqualTo($after) ? null : ['schedule' => (int) $one->id, 'names' => $one->names, 'who' => $one->deployment === null ? null : Who::employee($one->deployment), 'at' => $next->toIso8601String()];
        })->filter()->sortBy('at')->values()->all();
        $counts = ['finished' => (clone $finished)->count(), 'failed' => (clone $failed)->count(), 'open' => (clone $open)->count(), 'late' => (clone $late)->count(), 'due_tomorrow' => (clone $due)->count(), 'tomorrow' => count($tomorrow)];
        $with = static fn (Builder $some): Builder => $some->with(['deployment.employee', 'task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')])->orderBy('stage_at')->orderBy('id')->limit(self::MOST);

        return [
            'day' => $from->toDateString(), 'zone' => $hours['zone'], 'is_over' => $to->isPast(), 'as_of' => now()->toIso8601String(), 'counts' => $counts,
            'finished' => $with($finished)->get()->map(fn (WorkforceOrder $one): array => $row($one) + ['result' => $this->results->passed($one)])->all(),
            'failed' => $with($failed)->get()->map(static fn (WorkforceOrder $one): array => $row($one) + ['why' => $why($one)])->all(),
            'open' => $with($open)->get()->map(static fn (WorkforceOrder $one): array => $row($one) + ['stage' => $one->stage->value, 'due_on' => $one->due_on?->toDateString()])->all(),
            'tomorrow' => ['schedules' => $tomorrow, 'due' => $with($due)->get()->map(static fn (WorkforceOrder $one): array => $row($one) + ['due_on' => $one->due_on?->toDateString()])->all()],
            'sentence' => self::sentence($counts),
        ];
    }

    /** What was finished in these hours, as a whole: a part of it is told with it. @return Builder<WorkforceOrder> */
    public static function finished(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return self::orders($office)->whereNull('parent_id')->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])
            ->whereHas('task', static fn (Builder $task): Builder => $task->withoutGlobalScopes()->where('completed_at', '>=', $from->utc())->where('completed_at', '<', $to->utc()));
    }

    /** @return Builder<WorkforceOrder> */
    public static function failed(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return self::orders($office)->where('stage', Stage::Failed->value)->where('stage_at', '>=', $from->utc())->where('stage_at', '<', $to->utc());
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{en: string, ar: string}
     */
    public static function sentence(array $counts): array
    {
        $said = [];

        foreach (['en', 'ar'] as $locale) {
            $say = static fn (string $key): string => (string) __('workforce_ops.day.'.$key, array_map(strval(...), $counts), $locale);
            $said[$locale] = implode(' ', array_filter([
                $say($counts['finished'] === 0 ? 'nothing_finished' : 'finished'), $counts['failed'] === 0 ? null : $say('failed'),
                $counts['open'] === 0 ? $say('nothing_open') : $say($counts['late'] === 0 ? 'open' : 'open_and_late'), $say($counts['tomorrow'] + $counts['due_tomorrow'] === 0 ? 'nothing_tomorrow' : 'tomorrow'),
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
