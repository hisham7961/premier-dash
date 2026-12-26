<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\EntityClock;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * The clock of an office, its weekend as somebody recorded it for the place, and the hours in which nothing begins by
 * itself. In a group it is that of the company named first, as its day is.
 */
final readonly class OfficeHours
{
    public function __construct(private EntityClock $clock, private OfficeTrail $trail) {}

    /** @return array{zone: string, zone_from: string, off_days: list<int>|null, quiet: array{0: string, 1: string}|null} `off_days` null: nobody recorded them */
    public function of(WorkforceOffice $office): array
    {
        return $this->place($office->companyIds()[0]) + ['quiet' => $office->quiet_from === null ? null : [$office->quiet_from, $office->quiet_until]];
    }

    /** What the place of a company says of its days. Companies of one country find it read. @return array{zone: string, zone_from: string, off_days: list<int>|null} */
    private function place(int $company): array
    {
        $company = ReadOnce::of('company and where it is '.$company, static fn (): LegalEntity => LegalEntity::query()->withoutGlobalScopes()->findOrFail($company));

        return ReadOnce::of('clock and days off in the place '.($company->jurisdiction_id ?? 'of nobody'), function () use ($company): array {
            $zone = $this->clock->zoneOf($company);
            $offDays = array_find(array_map(static fn ($place): ?array => $place->newQuery()->withoutGlobalScopes()->find($place->id)?->weekend_days, $company->jurisdiction?->lineage() ?? []), static fn (?array $one): bool => $one !== null);

            return ['zone' => $zone['zone'], 'zone_from' => $zone['from'], 'off_days' => $offDays === null ? null : array_map(intval(...), $offDays)];
        });
    }

    /** @param  array<string, mixed>|null  $hours  of {@see self::of()}, where several are asked for */
    public function cadence(WorkforceSchedule $of, WorkforceOffice $office, ?array $hours = null): Cadence
    {
        $hours ??= $this->of($office);

        return new Cadence($of->every, $of->at, $of->on_day, $hours['zone'], $hours['off_days'] ?? [], $of->priority === 'urgent' ? null : $hours['quiet'], $of->from_on?->toDateString());
    }

    /** When it comes next: after this moment, and never a second time for the day of the last one. */
    public function next(WorkforceSchedule $of, WorkforceOffice $office, ?array $hours = null): CarbonImmutable
    {
        return $this->cadence($of, $office, $hours)->after(now(), $of->last_slot);
    }

    /** A moment as the clock of the place shows it, `2027-07-18T09:00`: a client that knows no zones reads it as it stands. */
    public static function there(DateTimeInterface $at, string $zone): string
    {
        return DateTimeImmutable::createFromInterface($at)->setTimezone(new DateTimeZone($zone))->format('Y-m-d\TH:i');
    }

    public function isQuietNow(WorkforceOffice $office): bool
    {
        $hours = $this->of($office);

        return Cadence::isQuiet($hours['quiet'], CarbonImmutable::now($hours['zone']));
    }

    /** @return list<string> */
    public function keepQuiet(WorkforceOffice $office, ?string $from, ?string $until, User $by): array
    {
        if (($from === null) !== ($until === null) || ($from !== null && $from === $until)) {
            return ['quiet_hours_have_a_beginning_and_an_end'];
        }

        DB::transaction(function () use ($office, $from, $until, $by): void {
            $row = WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->firstOrFail();
            $before = [$row->quiet_from, $row->quiet_until];
            $row->forceFill(['quiet_from' => $from, 'quiet_until' => $until])->save();
            $office->setRawAttributes($row->getAttributes(), true);

            if ($before !== [$from, $until]) {
                $this->trail->write('workforce.office.quiet_hours', $row, $row, $by, ['quiet_hours' => ['before' => $before, 'after' => [$from, $until]]]);
                $this->reckonAnew($office);
            }
        });

        return [];
    }

    /**
     * Whenever the clock, the weekend or the quiet hours are others, the next times are too. The clock and the weekend
     * are recorded elsewhere, so this is asked again every few minutes.
     *
     * @return int how many moved
     */
    public function reckonAnew(WorkforceOffice $office): int
    {
        $hours = $this->of($office);
        $moved = 0;

        foreach (WorkforceSchedule::query()->where('office_id', $office->id)->inForce()->where('next_at', '>', now()->utc())->get() as $one) {
            $next = $this->next($one, $office, $hours);

            if ($one->next_at->ne($next) || $one->zone !== $hours['zone']) {
                // Changed by somebody at this moment, it was reckoned there.
                $moved += WorkforceSchedule::query()->whereKey($one->id)->where(['lock_version' => $one->lock_version, 'at' => $one->at, 'state' => $one->state, 'next_at' => $one->next_at->utc()])->update(['next_at' => $next->utc(), 'zone' => $hours['zone'], 'updated_at' => now()]);
            }
        }

        return $moved;
    }
}
