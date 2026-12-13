<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\Detectors\Detector;
use App\Models\AppSetting;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One evaluation pass: run the detectors, hand what they find to the dispatcher.
 *
 * The watermark advances to the moment the run *began*, not the moment it ended — the same
 * reasoning as the sync checkpoint. A record that lands while a detector is halfway through
 * its table must fall inside the next window, or it is never seen by either run.
 *
 * A detector that throws does not stop the pass. One broken query about expiring lots must
 * not take the sync-failure alert down with it, since that is the one that says the figures
 * have stopped being true.
 */
final class NotificationEngine
{
    private const WATERMARK = 'notifications.last_evaluation_started_at';

    /** @var list<Detector> */
    private array $detectors;

    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly RuleResolver $rules,
        Detector ...$detectors,
    ) {
        $this->detectors = array_values($detectors);
    }

    /**
     * @param  list<string>|null  $onlyTypes  Limit the pass to these notification types.
     * @return array<string, mixed>
     */
    public function run(?array $onlyTypes = null, bool $dryRun = false): array
    {
        $startedAt = CarbonImmutable::now();
        $window = new DetectionWindow(
            since: $this->watermark(),
            now: $startedAt,
            isFirstRun: $this->watermark() === null,
        );

        if ($this->shouldWaitForTheFirstSync()) {
            return [
                'skipped' => 'initial_sync_in_progress',
                'detectors' => [],
                'outcomes' => $this->dispatcher->outcomes(),
            ];
        }

        $this->rules->preload();

        $perDetector = [];

        // Detectors read across every company and resolve the per-person scope themselves.
        // The context is restored afterwards so nothing downstream inherits a scope that was
        // only ever meant for one detector's loop.
        $companies = app(CompanyContext::class);

        try {
            foreach ($this->detectors as $detector) {
                if ($onlyTypes !== null && ! in_array($detector->type(), $onlyTypes, true)) {
                    continue;
                }

                $perDetector[$detector::class] = $this->runDetector($detector, $window, $dryRun);
            }
        } finally {
            $companies->resolve(null);
        }

        if (! $dryRun) {
            $this->setWatermark($startedAt);
        }

        return [
            'since' => $window->since?->toIso8601String(),
            'started_at' => $startedAt->toIso8601String(),
            'detectors' => $perDetector,
            'outcomes' => $this->dispatcher->outcomes(),
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @return array{candidates: int, error?: string}
     */
    private function runDetector(Detector $detector, DetectionWindow $window, bool $dryRun): array
    {
        $candidates = 0;

        try {
            foreach ($detector->detect($window) as $candidate) {
                $candidates++;

                if (! $dryRun) {
                    $this->dispatcher->dispatch($candidate, $window);
                }
            }
        } catch (Throwable $e) {
            Log::error('notifications.detector_failed', [
                'detector' => $detector::class,
                'type' => $detector->type(),
                'error' => $e->getMessage(),
            ]);

            return ['candidates' => $candidates, 'error' => $e->getMessage()];
        }

        return ['candidates' => $candidates];
    }

    /**
     * While the first full read of Odoo is still running, the mirror is a half-filled table:
     * orders arrive without their invoices, stock without its thresholds. Alerting from it
     * would bury the owner in thousands of notifications about history, and some of them
     * would be wrong. So the pass waits.
     */
    private function shouldWaitForTheFirstSync(): bool
    {
        if (! config('premier.notifications.suppress_during_initial_sync', true)) {
            return false;
        }

        return SyncCheckpoint::query()
            ->where('backfill_complete', false)
            ->exists();
    }

    private function watermark(): ?CarbonImmutable
    {
        $value = AppSetting::get(self::WATERMARK);

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function setWatermark(CarbonImmutable $at): void
    {
        AppSetting::set(self::WATERMARK, $at->toIso8601String(), 'notifications');
    }
}
