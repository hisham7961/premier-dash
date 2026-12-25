<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Jobs\Workforce\CarryARun;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

/**
 * An office with somebody at work of level two who can look at sales, in which `$insider` may give work and set
 * schedules. The clock is that of the companies, the skills are invented, and everything between is the real thing.
 */
trait RhythmOfAnOffice
{
    use WorkforceWorld;

    private WorkforceDeployment $analyst;

    /** @param  list<string>  $also */
    private function openTheRhythm(array $also = []): void
    {
        $this->openTheOffices([P::DASHBOARD_VIEW, P::WORKFORCE_USE_AI, P::WORKFORCE_ASSIGN, P::WORKFORCE_SCHEDULE, ...$also]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        $this->skillsDo(['sales' => self::found()]);
        Queue::fake([CarryARun::class]);
        // The country of one company is recorded without its weekend, that of another with it, and of a third none is.
        $this->isIn($this->ours, 'ZY');
        $this->isIn($this->theirs, 'ZX', [5, 6]);
        $this->analyst = $this->worker($this->oursOffice);
    }

    /** @param  list<int>|null  $weekend  from Monday as 1, or null where nobody recorded it */
    private function isIn(LegalEntity $company, string $country, ?array $weekend = null, string $zone = 'Asia/Kuwait'): void
    {
        $this->pastTheDoors(static function () use ($company, $country, $weekend, $zone): void {
            $place = Jurisdiction::query()->updateOrCreate(['code' => $country], ['country_code' => $country, 'level' => 'country', 'name' => 'Country '.$country, 'name_ar' => 'بلد '.$country, 'timezone' => $zone, 'weekend_days' => $weekend, 'weekend_reference' => $weekend === null ? null : 'An invented calendar']);
            $company->forceFill(['jurisdiction_id' => $place->id])->save();
        });
    }

    /** @param  array<string, mixed>  $terms */
    private function worker(WorkforceOffice $office, array $terms = [], int $level = 2, ?User $answers = null): WorkforceDeployment
    {
        $one = $this->employ($office, $terms + ['level' => $level, 'skills' => array_map(static fn (string $key): array => ['key' => $key, 'version' => 1], array_keys($this->skillsHere->are)), 'permissions' => [P::DASHBOARD_VIEW], 'language' => 'en']);

        return $this->pastTheDoors(static function () use ($one, $level, $answers): WorkforceDeployment {
            $one->forceFill(['level' => $level] + ($answers === null ? [] : ['responsible_user_id' => $answers->id]))->save();

            return $one->refresh();
        });
    }

    /** @param  array<string, mixed>  $as */
    private function schedule(WorkforceDeployment $who, array $as = [], ?User $for = null): WorkforceSchedule
    {
        $office = $this->pastTheDoors(static fn (): WorkforceOffice => WorkforceOffice::query()->with('members')->findOrFail($who->office_id));

        return $this->inOffice($office, $for ?? $this->insider, function (WorkforceOffice $office, User $by) use ($who, $as): WorkforceSchedule {
            [$one, $problems] = app(ScheduleBook::class)->add($office, $who, $as + ['names' => ['en' => 'Sales of the day', 'ar' => 'مبيعات اليوم'], 'every' => 'day', 'at' => '08:00', 'skill_key' => 'sales'], $by);
            self::assertSame([], $problems);

            return $one;
        });
    }

    /** The clock comes by, as it does each minute. */
    private function theClockLooks(): void
    {
        $this->artisan('premier:workforce-turns')->assertSuccessful();
    }

    /** @return Collection<int, WorkforceOrder> */
    private function comeOf(WorkforceSchedule $one): Collection
    {
        return $this->pastTheDoors(static fn (): Collection => WorkforceOrder::query()->whateverItNeeds()->where(['came_from' => 'schedule', 'came_from_id' => $one->id])->orderBy('id')->get()->toBase());
    }

    private function again(WorkforceSchedule $one): WorkforceSchedule
    {
        return $this->pastTheDoors(static fn (): WorkforceSchedule => $one->refresh());
    }

    /** @return Collection<int, string> what somebody was told of the workforce, in English */
    private function toldTo(User $one, string $type): Collection
    {
        return Notification::query()->where('user_id', $one->id)->where('type', $type)->orderBy('id')->pluck('title')->toBase();
    }
}
