<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Which guardians have to look now, why, and under which name, so that no look is made twice. */
final readonly class Due
{
    public const SCHEDULE = 'schedule';

    public const CHANGE = 'change';

    public const ASKED = 'asked';

    /** Changes come in bursts. After the last one it waits as long, and after the first one never longer than this. */
    private const SETTLES_AFTER_MINUTES = 10;

    private const WAITS_AT_MOST_MINUTES = 60;

    /** A look that says it is running after this was cut off. */
    public const CUT_OFF_AFTER_MINUTES = 15;

    /** Which guardians a change is news to. A reading of the books is news to all that look at books. */
    private const HEARS = [
        Change::SYNC => [Guardians::REVENUE, Guardians::PROFIT, Guardians::CUSTOMER, Guardians::INVENTORY, Guardians::SUPPLIER, Guardians::CASH, Guardians::OPERATIONAL],
        Change::PROFILE => Guardians::ALL,
        Change::PUBLIC => [Guardians::MARKET],
        Change::EVIDENCE => [Guardians::MARKET],
        Change::LAW => [Guardians::CASH],
        Change::PLAN => [Guardians::REVENUE, Guardians::PROFIT, Guardians::CASH],
        Change::BUDGET => [Guardians::PROFIT, Guardians::CASH],
        Change::SOURCE => [Guardians::CASH, Guardians::OPERATIONAL, ...Guardians::CONNECTED],
    ];

    public function __construct(private BooksOfACompany $books) {}

    /** @return list<string> */
    public static function whoHears(string $kind): array
    {
        return self::HEARS[$kind] ?? [];
    }

    /**
     * @param  Collection<int, StrategyGuardian>  $guardians
     * @return array<int, array{slot: string, because: string, heard: list<string>, schedule: string|null}> by the number of the guardian
     */
    public function of(Collection $guardians, CarbonImmutable $now): array
    {
        $open = StrategyGuardRun::query()->whateverItNeeds()->whereIn('guardian_id', $guardians->modelKeys())->whereIn('state', [StrategyGuardRun::RUNNING, StrategyGuardRun::PARTLY])
            ->where('started_at', '>=', now()->subDay())->orderBy('id')->get()->keyBy('guardian_id');
        $due = [];

        // One turn at a time for a company: a second one would ask what the first is about to answer.
        if ($open->contains(static fn (StrategyGuardRun $one): bool => $one->state === StrategyGuardRun::RUNNING && $one->updated_at->addMinutes(self::CUT_OFF_AFTER_MINUTES)->isFuture())) {
            return [];
        }

        foreach ($guardians as $guardian) {
            $run = $open->get($guardian->id);
            $found = ! $guardian->is_on ? null : ($run !== null
                ? ['slot' => $run->slot, 'because' => $run->because, 'heard' => $run->heard, 'schedule' => $run->because === self::SCHEDULE ? $run->slot : null]
                : $this->why($guardian, $now));

            // One that has used up its minutes of today goes on tomorrow, and is not asked every minute until then.
            if ($found !== null && ADay::hasMinutesLeft($guardian, $now->startOfDay())) {
                $due[(int) $guardian->id] = $found;
            }
        }

        return $due;
    }

    /** When it looks next by its cadence, in the clock of the company. */
    public static function next(StrategyGuardian $guardian, CarbonImmutable $now): ?CarbonImmutable
    {
        if (! $guardian->is_on) {
            return null;
        }

        for ($day = 0; $day <= 93; $day++) {
            $at = $now->addDays($day)->setTime($guardian->hour, 0);

            if ($at->greaterThan($now) && Recurrence::isDue($guardian->cadence, $at, $guardian->hour, $guardian->weekday, $guardian->month_day)) {
                return $at;
            }
        }

        return null;
    }

    /** It should have looked an hour ago and did not: the queue is behind, or its worker is not running. */
    public static function isLate(StrategyGuardian $guardian, CarbonImmutable $now): bool
    {
        if (! $guardian->is_on) {
            return false;
        }

        $turn = Recurrence::turn($guardian->cadence, $now, $guardian->on_since?->setTimezone($now->getTimezone()), $guardian->hour, $guardian->weekday, $guardian->month_day);

        return ($turn !== null && $turn->slot !== $guardian->last_slot && max($turn->dueAt, $guardian->on_since ?? $turn->dueAt)->lessThan($now->subHour()))
            || $guardian->asked_at?->lessThan(now()->subHour()) === true;
    }

    /** @return array{slot: string, because: string, heard: list<string>, schedule: string|null}|null */
    private function why(StrategyGuardian $guardian, CarbonImmutable $now): ?array
    {
        if ($guardian->asked_at !== null) {
            return ['slot' => 'asked.'.$guardian->asked_at->utc()->format('Y-m-d\TH:i:s'), 'because' => self::ASKED, 'heard' => [], 'schedule' => null];
        }

        // A guardian that never looked does not wait for its day: nobody wants to see an empty page for a week.
        $turn = Recurrence::turn($guardian->cadence, $now, $guardian->on_since?->setTimezone($now->getTimezone()), $guardian->hour, $guardian->weekday, $guardian->month_day);
        $slot = $turn->slot ?? ($guardian->looked_at === null ? 'first' : null);

        if ($slot !== null && $slot !== $guardian->last_slot) {
            return ['slot' => $slot, 'because' => self::SCHEDULE, 'heard' => [], 'schedule' => $slot];
        }

        if ($guardian->heard_since === null || ! $guardian->hears_changes || $guardian->looked_at?->addHours($guardian->rest_hours)->isFuture()
            || ($guardian->heard_last->addMinutes(self::SETTLES_AFTER_MINUTES)->isFuture() && $guardian->heard_since->addMinutes(self::WAITS_AT_MOST_MINUTES)->isFuture())) {
            return null;
        }

        $kinds = array_values($guardian->heard['kinds'] ?? []);

        // A reading that brought nothing new is no reason to ask everything again.
        if ($kinds === [Change::SYNC] && ($guardian->heard['figures'] ?? null) === $this->figures($guardian)) {
            return null;
        }

        return ['slot' => 'change.'.$guardian->heard_since->utc()->format('Y-m-d\TH:i:s'), 'because' => self::CHANGE, 'heard' => $kinds, 'schedule' => null];
    }

    /** What the figures of a company stood at, as one word that changes with them. */
    public function figures(StrategyGuardian $guardian): string
    {
        return hash('xxh128', KpiCacheVersion::ofCompanies($this->books->of(LegalEntity::query()->findOrFail($guardian->legal_entity_id))->companyIds()));
    }
}
