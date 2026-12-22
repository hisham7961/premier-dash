<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * The record of a pass, and what stops the same pass from running twice.
 *
 * For a caller that was handed the entity and has lifted the scope around it: a job runs as nobody.
 */
final class MonitoringRuns
{
    /** A pass still marked as running after this long was cut off, and may be taken up again. */
    private const CUT_OFF_AFTER_MINUTES = 30;

    /**
     * Take the slot, or null where it was already taken.
     *
     * The database decides, not a check made beforehand: of two passes started together one inserts
     * the row and the other finds it.
     *
     * @param  array<string, mixed>  $about
     */
    public function claim(LegalEntity $entity, string $subject, string $slot, string $cause, array $about = []): ?LegalMonitoringRun
    {
        $now = CarbonImmutable::now();

        $run = LegalMonitoringRun::query()->createOrFirst([
            'legal_entity_id' => $entity->id,
            'subject' => $subject,
            'slot' => $slot,
        ], [...$about, 'cause' => $cause, 'state' => LegalMonitoringRun::RUNNING, 'started_at' => $now]);

        if ($run->wasRecentlyCreated) {
            return $run;
        }

        $taken = LegalMonitoringRun::query()
            ->whereKey($run->id)
            ->where(fn ($q) => $q
                ->whereIn('state', [LegalMonitoringRun::FAILED, LegalMonitoringRun::REFUSED])
                ->orWhere(fn ($cut) => $cut
                    ->where('state', LegalMonitoringRun::RUNNING)
                    ->where('started_at', '<', $now->subMinutes(self::CUT_OFF_AFTER_MINUTES))))
            ->update(['state' => LegalMonitoringRun::RUNNING, 'why' => null, 'started_at' => $now, 'finished_at' => null, 'updated_at' => $now]);

        return $taken === 1 ? $run->fresh() : null;
    }

    /**
     * Record a pass that is free to run again on the same day, such as the nightly evaluation.
     *
     * One row for the day, holding what came of the last time it ran.
     */
    public function begin(LegalEntity $entity, string $subject, string $slot, string $cause): LegalMonitoringRun
    {
        $run = LegalMonitoringRun::query()->createOrFirst([
            'legal_entity_id' => $entity->id,
            'subject' => $subject,
            'slot' => $slot,
        ], ['cause' => $cause, 'state' => LegalMonitoringRun::RUNNING, 'started_at' => CarbonImmutable::now()]);

        if (! $run->wasRecentlyCreated) {
            $run->forceFill([
                'state' => LegalMonitoringRun::RUNNING, 'why' => null,
                'started_at' => CarbonImmutable::now(), 'finished_at' => null,
            ])->save();
        }

        return $run;
    }

    /** @param  list<array{kind: string, id: int}>  $touched */
    public function finish(LegalMonitoringRun $run, int $found, array $touched, string $research = LegalMonitoringRun::RESEARCH_OFF): void
    {
        $run->forceFill([
            'state' => LegalMonitoringRun::FINISHED,
            'found' => $found,
            'touched' => array_slice($touched, 0, 500),
            'research' => $research,
            'finished_at' => CarbonImmutable::now(),
        ])->save();
    }

    public function fail(LegalMonitoringRun $run, string $why = 'it_did_not_finish'): void
    {
        $this->end($run, LegalMonitoringRun::FAILED, $why);
    }

    /** It was not allowed to run, which is not the same as having run and found nothing. */
    public function refuse(LegalMonitoringRun $run, string $why): void
    {
        $this->end($run, LegalMonitoringRun::REFUSED, $why);
    }

    /**
     * Do this once for the slot, and keep what came of it. Null where the slot was taken.
     *
     * @param  array<string, mixed>  $about
     * @param  Closure(): list<array{kind: string, id: int}>  $work  answers what it touched
     */
    public function once(LegalEntity $entity, string $subject, string $slot, string $cause, array $about, Closure $work): ?LegalMonitoringRun
    {
        $run = $this->claim($entity, $subject, $slot, $cause, $about);

        if ($run === null) {
            return null;
        }

        try {
            $touched = $work();
            $this->finish($run, count($touched), $touched);
        } catch (Throwable $e) {
            $this->fail($run);

            throw $e;
        }

        return $run;
    }

    /** Close the record of a pass whose worker was killed before it could. */
    public function wasCutOff(int $legalEntityId, string $subject, string $slot): void
    {
        $run = LegalMonitoringRun::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('subject', $subject)
            ->where('slot', $slot)
            ->where('state', LegalMonitoringRun::RUNNING)
            ->first();

        if ($run instanceof LegalMonitoringRun) {
            $this->fail($run);
        }
    }

    private function end(LegalMonitoringRun $run, string $state, string $why): void
    {
        $run->forceFill(['state' => $state, 'why' => $why, 'finished_at' => CarbonImmutable::now()])->save();
    }
}
