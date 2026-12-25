<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Load;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Recovery\Alarm;
use App\Domain\Workforce\Recovery\Breakers;
use App\Domain\Workforce\Work\RoomOnTheMachine;
use App\Models\User;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * How the work of the employees runs: who is at it, what waits and since when, what is tried again, what does not
 * answer, and when the clock last looked. Of one office for whoever is in it, and of the whole platform as numbers
 * alone, without the name of a company or of a piece of work.
 */
final readonly class HealthOfRunning
{
    /** The looks of the clock, and after how many minutes without one something is wrong. */
    public const LOOKS = ['premier:workforce-turns' => 5, 'premier:workforce-orders' => 20];

    private const HOURS = 24;

    public function __construct(private RoomOnTheMachine $room, private Breakers $breakers, private Alarm $alarm, private Load $load, private SkillCatalogue $skills) {}

    /** Each look says that it was made, as its last act. */
    public static function looked(string $command): void
    {
        Cache::forever('workforce.looked.'.$command, now()->toIso8601String());
    }

    /** @return array<string, mixed> */
    public function of(WorkforceOffice $office, User $reader): array
    {
        $load = $this->load->of($office);

        return $this->running((int) $office->id) + [
            'work' => ['open' => $load['open'], 'overdue' => OrderList::overdue(WorkforceOrder::query()->where('office_id', $office->id))->count(), 'waits_for_a_budget' => $load['waits_for_a_budget_in_all']] + $this->oldest((int) $office->id),
            'alarms' => $this->alarm->toldTo($reader, $office, $this->alarm->of($office)), 'looks' => $this->looks(), 'models' => Breaker::state(), 'left_in_peace' => $this->leftInPeace(), 'as_of' => now()->toIso8601String(), 'hours' => self::HOURS,
        ];
    }

    /** Called where no office is entered. @return array<string, mixed> */
    public function ofThePlatform(): array
    {
        return $this->running(null) + [
            'offices' => WorkforceOffice::query()->toBase()->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->map(static fn (mixed $one): int => (int) $one)->all(),
            'work' => ['open' => WorkforceOrder::query()->whateverItNeeds()->whereNotIn('stage', Stage::settled())->count(), 'overdue' => OrderList::overdue(WorkforceOrder::query()->whateverItNeeds())->count()] + $this->oldest(null),
            'queue' => $this->queue(), 'looks' => $this->looks(), 'models' => Breaker::state(), 'left_in_peace' => $this->leftInPeace(), 'as_of' => now()->toIso8601String(), 'hours' => self::HOURS,
        ];
    }

    /** @return array<string, mixed> */
    private function running(?int $office): array
    {
        $runs = static fn () => WorkforceRun::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office));
        $since = now()->subHours(self::HOURS)->utc();
        $at = [WorkforceRun::RUNNING, WorkforceRun::STOPPING];
        $ended = $runs()->where('state', WorkforceRun::ENDED)->where('ended_at', '>=', $since)->toBase()->selectRaw("count(*) as n, count(*) filter (where outcome = 'failed') as failed, count(*) filter (where outcome = 'retry') as again, count(*) filter (where taken_up > 1) as taken_up_again,
            percentile_disc(0.5) within group (order by seconds)::bigint as half, percentile_disc(0.95) within group (order by seconds)::bigint as most, coalesce(sum(tokens), 0) as tokens, coalesce(sum(pages), 0) as pages")->first();
        $waits = $runs()->where('state', WorkforceRun::QUEUED);

        return [
            'runs' => [
                'going_on' => $runs()->whereIn('state', $at)->where('lease_until', '>', now()->utc())->count(), 'places' => $this->room->places(), 'gives_way_to' => $this->room->isBusy(),
                // Whoever had it is gone. The next look takes it up where it stood.
                'without_a_worker' => $runs()->whereIn('state', $at)->where('lease_until', '<=', now()->utc())->count(),
                'waiting' => (clone $waits)->count(), 'waiting_since' => self::moment((clone $waits)->min('queued_at')),
                'ended' => (int) $ended->n, 'failed' => (int) $ended->failed, 'tried_again' => (int) $ended->again, 'taken_up_again' => (int) $ended->taken_up_again,
                'seconds_half' => $ended->half === null ? null : (int) $ended->half, 'seconds_most' => $ended->most === null ? null : (int) $ended->most, 'tokens' => (int) $ended->tokens, 'pages' => (int) $ended->pages,
            ],
            'tools' => $this->tools($office, $since),
            'schedules' => [
                'on' => WorkforceSchedule::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->inForce()->count(),
                'due_and_waiting' => WorkforceSchedule::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->inForce()->where('next_at', '<=', now()->utc())->count(),
                'missed' => WorkforceSchedule::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->inForce()->where('missed_in_a_row', '>', 0)->count(),
            ],
            'heard' => ['waiting' => WorkforceHeard::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->where('state', WorkforceHeard::WAITING)->count(), 'came' => WorkforceHeard::query()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->where('heard_at', '>=', $since)->count()],
        ];
    }

    /** How the skills answered, those with trouble first. @return list<array{skill: string, names: array{en: string, ar: string}|null, used: int, failed: int, refused: int, ms: int|null, last_at: string|null}> */
    private function tools(?int $office, \DateTimeInterface $since): array
    {
        return DB::table('workforce_skill_uses')->when($office !== null, static fn ($some) => $some->where('office_id', $office))->where('used_at', '>=', $since)->groupBy('skill_key')
            ->selectRaw("skill_key, count(*) as used, count(*) filter (where state = 'failed') as failed, count(*) filter (where state = 'refused') as refused, avg(took_ms)::bigint as ms, max(used_at) as last_at")
            ->orderByDesc('failed')->orderByDesc('used')->orderBy('skill_key')->limit(30)->get()
            ->map(fn (object $one): array => ['skill' => $one->skill_key, 'names' => $this->called($one->skill_key), 'used' => (int) $one->used, 'failed' => (int) $one->failed, 'refused' => (int) $one->refused, 'ms' => $one->ms === null ? null : (int) $one->ms, 'last_at' => self::moment($one->last_at)])->all();
    }

    /** @return array{oldest: string|null} since when the oldest open work has stood where it stands */
    private function oldest(?int $office): array
    {
        return ['oldest' => self::moment(WorkforceOrder::query()->whateverItNeeds()->when($office !== null, static fn ($some) => $some->where('office_id', $office))->whereNotIn('stage', Stage::settled())->min('stage_at'))];
    }

    /** @return list<array{command: string, last: string|null, late: bool}> a look nobody has seen yet says so with no time, and is late */
    private function looks(): array
    {
        return array_map(static function (string $command, int $minutes): array {
            $last = Cache::get('workforce.looked.'.$command);

            return ['command' => $command, 'last' => $last, 'late' => $last === null || CarbonImmutable::parse($last)->lessThan(now()->subMinutes($minutes))];
        }, array_keys(self::LOOKS), self::LOOKS);
    }

    /** Whether the clock of the server still looks: without it nothing begins, and nothing is found stuck or missed. @return array{late: bool, last: string|null} the look that is longest ago of those that are late */
    public function clock(): array
    {
        $late = array_column(array_filter($this->looks(), static fn (array $one): bool => $one['late']), 'last');
        $known = array_filter($late);

        return ['late' => $late !== [], 'last' => $known === [] ? null : min($known)];
    }

    /** @return list<array{skill: string, names: array{en: string, ar: string}|null, until: string}> */
    private function leftInPeace(): array
    {
        $open = $this->breakers->open();

        return array_map(fn (string $skill, CarbonImmutable $until): array => ['skill' => $skill, 'names' => $this->called($skill), 'until' => $until->toIso8601String()], array_keys($open), $open);
    }

    /** @return array{jobs: int|null, why: string|null} */
    private function queue(): array
    {
        try {
            return ['jobs' => Queue::size('workforce'), 'why' => null];
        } catch (\Throwable $broken) {
            report($broken);

            return ['jobs' => null, 'why' => 'queue_does_not_answer'];
        }
    }

    /** @return array{en: string, ar: string}|null what people call a skill, where it still is one */
    private function called(string $skill): ?array
    {
        return $this->skills->get($skill)?->definition()->names;
    }

    private static function moment(mixed $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at)->toIso8601String();
    }
}
