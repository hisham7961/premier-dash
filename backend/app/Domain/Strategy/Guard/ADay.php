<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\Recurrence;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyRemedy;
use Carbon\CarbonImmutable;

/**
 * What a guardian uses up in a day, what it may, and what is to be expected before one is turned on. Its cost is the
 * time of the server and the questions it puts to the database: it asks no model and nothing outside.
 */
final readonly class ADay
{
    /** The looks before today that say how long one takes. */
    private const MEASURED_OVER = 10;

    /** One question over connected sources in the invented world, for a guardian that never looked. See `docs/v7/data/guard.md`. */
    private const SECONDS_A_QUESTION = '0.2';

    public function __construct(private Questions $questions) {}

    /** Whether it may still look today. One without a bound may always. @param  int|null  $since  when the look under way began, by the clock of {@see now} */
    public static function hasMinutesLeft(StrategyGuardian $guardian, CarbonImmutable $today, ?int $since = null): bool
    {
        return $guardian->minutes_a_day === null || self::worked($guardian, $today) + ($since === null ? 0 : self::now() - $since) < $guardian->minutes_a_day * 60_000;
    }

    /** A clock that only goes forward, in thousandths of a second. */
    public static function now(): int
    {
        return intdiv(hrtime(true), 1_000_000);
    }

    /** How long it worked today, in thousandths of a second. A look that is under way is not in it. */
    public static function worked(StrategyGuardian $guardian, CarbonImmutable $today): int
    {
        return (int) StrategyGuardRun::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->where('started_at', '>=', $today->utc())->sum('worked_ms');
    }

    /** Whether it may open one more task today by itself. */
    public static function mayOpenATask(StrategyGuardian $guardian, CarbonImmutable $today): bool
    {
        return $guardian->tasks_a_day === null || StrategyRemedy::query()->withoutGlobalScopes()->where('legal_entity_id', $guardian->legal_entity_id)->whereNull('asked_by')->whereNotNull('task_id')
            ->where('started_on', $today->toDateString())->whereHas('incident', static fn ($its) => $its->withoutGlobalScopes()->where('guardian_id', $guardian->id))->count() < $guardian->tasks_a_day;
    }

    /**
     * What it costs a day, by its settings.
     *
     * @return array{looks: string, looks_at_most: int, questions: int, seconds_a_look: string, is_measured: bool, seconds_a_day: string, minutes_allowed: int|null, asks_a_model: bool, asks_outside: bool}
     */
    public function costs(StrategyGuardian $guardian): array
    {
        $questions = count((new Watching($guardian, $this->questions))->questions());
        $measured = $guardian->exists ? StrategyGuardRun::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->where('state', StrategyGuardRun::DONE)->where('worked_ms', '>', 0)->orderByDesc('id')->limit(self::MEASURED_OVER)
            ->pluck('worked_ms') : collect();
        $aLook = $measured->isEmpty() ? bcmul((string) $questions, self::SECONDS_A_QUESTION, 1) : bcdiv((string) intdiv((int) $measured->sum() + $measured->count() * 100 - 1, $measured->count() * 100), '10', 1);
        $by = ['daily' => '1', 'weekly' => '0.15', 'monthly' => '0.04', 'quarterly' => '0.02'][$guardian->cadence] ?? '1';
        // After a change it rests, so there are never more looks than fit between two rests, and one by its rhythm.
        $most = ($guardian->cadence === Recurrence::DAILY ? 1 : 0) + ($guardian->hears_changes ? intdiv(24, max(1, $guardian->rest_hours)) : 0);
        $aDay = bcmul($aLook, (string) max(1, $most), 1);
        $allowed = $guardian->minutes_a_day;

        return [
            'looks' => $by, 'looks_at_most' => max(1, $most), 'questions' => $questions, 'seconds_a_look' => $aLook, 'is_measured' => $measured->isNotEmpty(),
            'seconds_a_day' => $allowed !== null && bccomp($aDay, (string) ($allowed * 60), 1) > 0 ? (string) ($allowed * 60) : $aDay, 'minutes_allowed' => $allowed, 'asks_a_model' => false, 'asks_outside' => false,
        ];
    }
}
