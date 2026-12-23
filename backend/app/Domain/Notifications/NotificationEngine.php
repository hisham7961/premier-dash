<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\Detectors\ReportsTruncation;
use App\Domain\Support\Redactor;
use App\Models\AppSetting;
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
 *
 * An account that is being read for the first time holds back the alerts about its own companies and no
 * others: see `WaitingAlerts`. Which of its records were there already when that reading ended is not
 * news, exactly as on the very first run of all.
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

        // Not a return, and not a question about the whole installation. An earlier version skipped the
        // pass, so a stalled first sync reported its own silence as "still running". The next one let
        // one unfinished account silence every other.
        $waits = WaitingAlerts::now();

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
                    stillArriving: $waits->companiesFor($type),
                );

                $outcome = $this->runDetector($detector, $window, $waits, $dryRun);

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
            'waiting_for_initial_sync' => $waits->any(),
            'detectors' => $perDetector,
            'outcomes' => $this->dispatcher->outcomes(),
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @return array{candidates: int, held: int, truncated?: bool, error?: string}
     */
    private function runDetector(Detector $detector, DetectionWindow $window, WaitingAlerts $waits, bool $dryRun): array
    {
        $candidates = 0;
        $held = 0;

        // Nobody has looked at these before, although others of the same type were looked at long ago.
        $new = $window->since === null || ! isset(NotificationTypes::READ_FROM_ODOO[$detector->type()])
            ? []
            : FirstReading::companiesArrivedSince($window->since);

        try {
            foreach ($detector->detect($window) as $candidate) {
                if ($waits->hold($candidate)) {
                    $held++;

                    continue;
                }

                $candidates++;

                if (! $dryRun) {
                    $this->dispatcher->dispatch(
                        $candidate,
                        array_intersect($candidate->companies(), $new) === [] ? $window : $window->asFirstRun(),
                    );
                }
            }

            if ($detector instanceof ReportsTruncation && $detector->truncated()) {
                // The window held more than the detector would read. Visible here rather
                // than only in the log, because what was dropped is never offered again.
                return ['candidates' => $candidates, 'held' => $held, 'truncated' => true];
            }
        } catch (Throwable $e) {
            Log::error('notifications.detector_failed', [
                'detector' => $detector::class,
                'type' => $detector->type(),
                'error' => Redactor::string($e->getMessage()),
            ]);

            return ['candidates' => $candidates, 'held' => $held, 'error' => Redactor::string($e->getMessage())];
        }

        return ['candidates' => $candidates, 'held' => $held];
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
