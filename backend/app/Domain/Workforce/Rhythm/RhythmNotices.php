<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficeNotice;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Plans\Team;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Illuminate\Support\Collection;

/** Tells of what did not happen at its time, and of a day that is over. */
final readonly class RhythmNotices
{
    public function __construct(private OfficeNotice $notice) {}

    public function missed(WorkforceSchedule $one, WorkforceOffice $office, string $slot, string $cameTo, string $why): void
    {
        $this->toWhoeverItIsFor($one, $office, $cameTo, "workforce_schedule:{$one->id}:{$cameTo}:{$slot}", $why, [$one->person()]);
    }

    /** Whoever it was for may be gone, so whoever answers for the employee and whoever set it hear of it. */
    public function stopped(WorkforceSchedule $one, WorkforceOffice $office, string $why): void
    {
        $this->toWhoeverItIsFor($one, $office, 'stopped', "workforce_schedule:{$one->id}:stopped:{$one->lock_version}", $why, [$one->person(), $one->deployment?->responsible_user_id, $one->created_by]);
    }

    /**
     * Nothing came of what is critical, or no plan yet. It goes to whoever answers for those who listen, and where none of
     * them is there any more to those who may give work. What was heard stands behind the way back, for whoever may read it.
     *
     * @param  Collection<int, WorkforceDeployment>  $listening
     * @param  Collection<int, WorkforceHeard>  $all
     */
    public function nothingCame(WorkforceOffice $office, Collection $listening, Collection $all, string $why, bool $isWaitedFor = false): void
    {
        if (($last = $all->where('is_critical', true)->last()) === null) {
            return;
        }

        $chiefs = $listening->filter(Team::isChief(...));
        $people = array_filter(array_map(static fn (int $number): ?User => OfficesInReach::person($number, (int) $office->id), ($chiefs->isEmpty() ? $listening : $chiefs)->pluck('responsible_user_id')->filter()->unique()->values()->all()));
        $names = TriggerCatalogue::names($last->trigger);
        $came = $isWaitedFor ? 'heard_waits' : 'heard_nothing';
        $body = [];

        foreach (['en', 'ar'] as $locale) {
            $body[$locale] = $names[$locale].'. '.(WhyItStands::said($why, $locale) ?? WhyItStands::said('another', $locale));
        }

        foreach ($people === [] ? OfficeNotice::whoHolds($office, [Permissions::WORKFORCE_ASSIGN]) : $people as $person) {
            $this->notice->tell($office, $person, NotificationTypes::WORKFORCE_WAITS, "workforce_heard:{$last->id}:{$came}:{$why}:{$person->id}", self::said('notices.'.$came), $body, '/workforce/schedules?show=heard');
        }
    }

    /** @param  array<string, mixed>  $day  of `EndOfDay` */
    public function dayEnded(WorkforceOffice $office, User $for, array $day): bool
    {
        return $this->notice->tell($office, $for, NotificationTypes::WORKFORCE_DAY, "workforce_day:{$office->id}:{$for->id}:{$day['day']}", self::said('notices.day_end', ['day' => $day['day']]), $day['sentence'], '/workforce/day?on='.$day['day']);
    }

    /** @param  list<int|null>  $people */
    private function toWhoeverItIsFor(WorkforceSchedule $one, WorkforceOffice $office, string $what, string $key, string $why, array $people): void
    {
        $body = [];

        foreach (['en', 'ar'] as $locale) {
            $body[$locale] = trim(($one->names[$locale] ?? $one->names[$locale === 'en' ? 'ar' : 'en'] ?? '').'. '.(WhyItStands::said($why, $locale) ?? WhyItStands::said('another', $locale)));
        }

        foreach (array_unique(array_filter($people)) as $number) {
            $person = OfficesInReach::person($number, (int) $office->id);
            $person === null || $this->notice->tell($office, $person, NotificationTypes::WORKFORCE_WAITS, $key.':'.$number, self::said('notices.'.$what), $body, '/workforce/schedules/'.$one->id, ['schedule_id' => (int) $one->id]);
        }
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key, array $with = []): array
    {
        return ['en' => (string) __('workforce_ops.'.$key, $with, 'en'), 'ar' => (string) __('workforce_ops.'.$key, $with, 'ar')];
    }
}
