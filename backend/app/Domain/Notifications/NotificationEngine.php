<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\Detectors\ReportsTruncation;
use App\Domain\Support\Redactor;
use App\Models\AppSetting;
use App\Models\OdooConnection;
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
 * Each notification type keeps its OWN watermark. There are two schedules — one every ten
 * minutes for the business alerts, one each morning for the digests — and with a single
 * shared watermark the morning pass advanced it past the ten-minute pass's unread window, so
 * everything that happened in the ten minutes before 07:10 was seen by neither. A per-type
 * watermark also means the morning digests are not handed a ten-minute window by whichever
 * pass happened to run last. Where two detectors answer for one type they are given the same
 * window, and the watermark moves only when both have finished with it.
 *
 * A detector that throws does not stop the pass. One broken query about expiring lots must
 * not take the sync-failure alert down with it, since that is the one that says the figures
 * have stopped being true. Its watermark is left where it was, so the window it failed on is
 * offered to the next run rather than skipped: advancing past a window nobody examined is
 * how an alert goes missing for good.
 */
final class NotificationEngine
{
    private const WATERMARK = 'notifications.last_evaluation_started_at';

    /**
     * The alerts that describe the platform rather than the business.
     *
     * None of them reads a figure out of the mirror, so none of them can be wrong because the
     * mirror is half-filled — and the first of them is the one that says so.
     *
     * @var list<string>
     */
    private const PLATFORM_HEALTH_TYPES = [
        NotificationTypes::SYNC_FAILING,
        NotificationTypes::ODOO_KEY_EXPIRING,
        NotificationTypes::ODOO_KEY_EXPIRED,
        NotificationTypes::SECURITY_EVENT,
        NotificationTypes::MALWARE_SCAN,
        NotificationTypes::LEGAL_WORK_HEALTH,
    ];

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

        // Not a return. While the mirror is half-filled the business alerts wait, but the
        // alerts about the platform itself are exactly what the owner needs to hear then —
        // an earlier version skipped the whole pass, so a stalled first sync reported its
        // own silence as "the first full synchronisation is still running".
        $waiting = $this->shouldWaitForTheFirstSync();

        if ($waiting) {
            $onlyTypes = $onlyTypes === null
                ? self::PLATFORM_HEALTH_TYPES
                : array_values(array_intersect($onlyTypes, self::PLATFORM_HEALTH_TYPES));
        }

        $this->rules->preload();

        $perDetector = [];

        // Detectors read across every company and resolve the per-person scope themselves.
        // The context is restored afterwards so nothing downstream inherits a scope that was
        // only ever meant for one detector's loop.
        $companies = app(CompanyContext::class);

        /** @var array<string, CarbonImmutable|null> $watermarks */
        $watermarks = [];
        $failed = [];

        try {
            foreach ($this->detectors as $detector) {
                if ($onlyTypes !== null && ! in_array($detector->type(), $onlyTypes, true)) {
                    continue;
                }

                $type = $detector->type();

                if (! array_key_exists($type, $watermarks)) {
                    $watermarks[$type] = $this->watermark($type);
                }

                $watermark = $watermarks[$type];

                $window = new DetectionWindow(
                    since: $watermark,
                    now: $startedAt,
                    isFirstRun: $watermark === null,
                );

                $outcome = $this->runDetector($detector, $window, $dryRun);

                // One class can answer for several types, and the second must not overwrite what
                // the first found.
                $perDetector[isset($perDetector[$detector::class]) ? $detector::class.':'.$type : $detector::class]
                    = ['type' => $type] + $outcome;

                if (array_key_exists('error', $outcome)) {
                    $failed[$type] = true;
                }
            }

            // Only a type whose every detector finished has had its window examined.
            foreach (array_keys($dryRun ? [] : array_diff_key($watermarks, $failed)) as $type) {
                $this->setWatermark($type, $startedAt);
            }
        } finally {
            $companies->resolve(null);
        }

        return [
            'since' => array_map(static fn (?CarbonImmutable $at): ?string => $at?->toIso8601String(), $watermarks),
            'started_at' => $startedAt->toIso8601String(),
            'waiting_for_initial_sync' => $waiting,
            'detectors' => $perDetector,
            'outcomes' => $this->dispatcher->outcomes(),
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @return array{candidates: int, truncated?: bool, error?: string}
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

            if ($detector instanceof ReportsTruncation && $detector->truncated()) {
                // The window held more than the detector would read. Visible here rather
                // than only in the log, because what was dropped is never offered again.
                return ['candidates' => $candidates, 'truncated' => true];
            }
        } catch (Throwable $e) {
            Log::error('notifications.detector_failed', [
                'detector' => $detector::class,
                'type' => $detector->type(),
                'error' => Redactor::string($e->getMessage()),
            ]);

            return ['candidates' => $candidates, 'error' => Redactor::string($e->getMessage())];
        }

        return ['candidates' => $candidates];
    }

    /**
     * While the first full read of Odoo is still running, the mirror is a half-filled table:
     * orders arrive without their invoices, stock without its thresholds. Alerting from it
     * would bury the owner in thousands of notifications about history, and some of them
     * would be wrong. So the business alerts wait — the ones in PLATFORM_HEALTH_TYPES do not.
     *
     * The question is asked of the *connection*, which latches the answer once its first read
     * finishes. It used to be asked of the checkpoints: "does any step have
     * `backfill_complete = false`?" Every checkpoint is created false, so adding one model to
     * the sync registry a year after go-live answered yes at the next incremental tick and
     * silenced all twelve types — and nothing ever set the column true, because the scheduler
     * only runs `incremental` and `reconcile` while only `initial` and `backfill` flip it.
     * A deployment driven by the scheduler alone therefore raised no alert, ever.
     */
    private function shouldWaitForTheFirstSync(): bool
    {
        if (! config('premier.notifications.suppress_during_initial_sync', true)) {
            return false;
        }

        return OdooConnection::query()
            ->where('is_active', true)
            ->whereNull('initial_sync_completed_at')
            // A connection with no checkpoints at all has not started rather than stalled —
            // a demo or fixture install, where the mirror was filled by other means. Waiting
            // for a first read that nothing is performing would be waiting forever.
            ->whereHas('checkpoints', fn ($q) => $q->where('backfill_complete', false))
            ->exists();
    }

    /**
     * Where this type was last looked at.
     *
     * Falls back to the single watermark the engine kept before each type had its own, so
     * upgrading does not read as a first run and re-offer two days of history to every
     * detector at once.
     */
    private function watermark(string $type): ?CarbonImmutable
    {
        return $this->readTime(self::WATERMARK.'.'.$type) ?? $this->readTime(self::WATERMARK);
    }

    private function setWatermark(string $type, CarbonImmutable $at): void
    {
        AppSetting::set(self::WATERMARK.'.'.$type, $at->toIso8601String(), 'notifications');
    }

    private function readTime(string $key): ?CarbonImmutable
    {
        $value = AppSetting::get($key);

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
