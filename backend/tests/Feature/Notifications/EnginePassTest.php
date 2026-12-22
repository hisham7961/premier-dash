<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationEngine;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\RuleResolver;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The pass itself, rather than who hears about what.
 *
 * `NotificationEngineTest` builds candidates by hand and hands them to the dispatcher, so it
 * never instantiates the engine — which left the watermark, the first-run flag and the
 * initial-sync gate with no coverage at all. The gate is what this file is mostly about: it
 * used to silence every alert type, forever, on a deployment driven by the scheduler alone.
 */
final class EnginePassTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->seedPermissions();
        [$connection] = $this->seedCompanies();
        $this->connection = $connection;
        $this->owner = $this->userWithEverything([]);
    }

    #[Test]
    public function the_business_alerts_wait_while_the_first_read_is_still_running(): void
    {
        $this->checkpoint('sales_orders', complete: false);

        $result = $this->engine(
            $this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'),
        )->run();

        self::assertTrue($result['waiting_for_initial_sync']);
        self::assertSame(0, Notification::query()->count());
    }

    #[Test]
    public function the_platform_health_alerts_survive_an_incomplete_backfill(): void
    {
        // The alert that says synchronisation has stopped is exactly the one the owner needs
        // while it has stopped. An earlier version returned before any detector ran, so a
        // stalled first sync reported its own silence as "still running".
        $this->checkpoint('sales_orders', complete: false);

        $result = $this->engine(
            $this->detector(NotificationTypes::SYNC_FAILING, 'sync:sales_orders:failing'),
            $this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'),
        )->run();

        self::assertTrue($result['waiting_for_initial_sync']);
        self::assertSame(
            [NotificationTypes::SYNC_FAILING],
            Notification::query()->pluck('type')->all(),
        );
    }

    #[Test]
    public function a_step_registered_after_go_live_does_not_silence_the_engine(): void
    {
        // The whole defect in one test. Every checkpoint is created with
        // `backfill_complete = false`, so asking "is any step incomplete?" meant that adding
        // one model to the sync registry a year after go-live silenced all twelve types at
        // the next incremental tick — including the one that would have said so.
        $this->connection->forceFill(['initial_sync_completed_at' => CarbonImmutable::now()->subYear()])->save();
        $this->checkpoint('companies', complete: true);
        $this->checkpoint('a_model_added_this_morning', complete: false);

        $result = $this->engine(
            $this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'),
        )->run();

        self::assertFalse($result['waiting_for_initial_sync']);
        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function a_mirror_filled_without_a_sync_is_not_waiting_for_one(): void
    {
        // A demo or fixture install: an active connection, no checkpoints, nothing running.
        // Waiting for a first read that nothing is performing would be waiting for ever.
        $result = $this->engine(
            $this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'),
        )->run();

        self::assertFalse($result['waiting_for_initial_sync']);
        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function the_watermark_advances_to_the_run_start_and_a_second_pass_adds_nothing(): void
    {
        $engine = $this->engine($this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'));

        $first = $engine->run();
        self::assertNull(
            $first['since'][NotificationTypes::LARGE_ORDER],
            'The first pass has no watermark behind it.',
        );

        $second = $engine->run();
        self::assertSame($first['started_at'], $second['since'][NotificationTypes::LARGE_ORDER]);
        self::assertSame(1, Notification::query()->count());
    }

    #[Test]
    public function one_schedule_does_not_move_another_schedules_watermark(): void
    {
        // Two schedules share this engine: the business alerts every ten minutes and the
        // digests each morning. With a single watermark the morning pass advanced it past
        // the ten-minute pass's unread window, so everything in the ten minutes before 07:10
        // was examined by neither run.
        $engine = $this->engine(
            $this->detector(NotificationTypes::LARGE_ORDER, 'order:1:confirmed'),
            $this->detector(NotificationTypes::DAILY_SUMMARY, 'summary:2026-06-01'),
        );

        $frequent = $engine->run([NotificationTypes::LARGE_ORDER]);
        $morning = $engine->run([NotificationTypes::DAILY_SUMMARY]);

        // A pass reports only the types it ran, so the morning pass says nothing about the
        // other watermark — it must also not have touched it.
        self::assertSame([NotificationTypes::DAILY_SUMMARY], array_keys($morning['since']));
        self::assertNull(
            $morning['since'][NotificationTypes::DAILY_SUMMARY],
            'The morning pass had never run, so it looks back at recent history, not at ten minutes.',
        );

        $next = $engine->run([NotificationTypes::LARGE_ORDER]);

        self::assertSame(
            $frequent['started_at'],
            $next['since'][NotificationTypes::LARGE_ORDER],
            'The morning pass must not have moved this one on.',
        );
    }

    #[Test]
    public function a_detector_that_throws_keeps_its_window_for_the_next_run(): void
    {
        $failing = new class implements Detector
        {
            public function type(): string
            {
                return NotificationTypes::LOW_STOCK;
            }

            public function detect(DetectionWindow $window): iterable
            {
                yield from [];

                throw new \RuntimeException('the stock query broke');
            }
        };

        $engine = $this->engine($failing);

        $first = $engine->run();
        self::assertArrayHasKey('error', $first['detectors'][$failing::class]);

        $second = $engine->run();

        self::assertNull(
            $second['since'][NotificationTypes::LOW_STOCK],
            'Advancing past a window nobody examined is how an alert goes missing for good.',
        );
    }

    #[Test]
    public function a_detector_that_throws_does_not_stop_the_pass(): void
    {
        $result = $this->engine(
            new class implements Detector
            {
                public function type(): string
                {
                    return NotificationTypes::LOW_STOCK;
                }

                public function detect(DetectionWindow $window): iterable
                {
                    throw new \RuntimeException('statement timeout');
                }
            },
            $this->detector(NotificationTypes::SYNC_FAILING, 'sync:sales_orders:failing'),
        )->run();

        self::assertCount(2, $result['detectors']);
        self::assertSame(1, Notification::query()->count());
    }

    /** A type may have several detectors: a deadline is read from risks, from registers and from duties. */
    #[Test]
    public function the_detectors_of_one_type_read_the_same_window_and_one_that_breaks_holds_it_for_all(): void
    {
        $seen = [];
        $broken = false;
        $engine = $this->engine(
            $this->watcher(function (DetectionWindow $window) use (&$seen): void {
                $seen[] = $window->since?->toIso8601String();
            }),
            $this->watcher(function (DetectionWindow $window) use (&$seen, &$broken): void {
                $seen[] = $window->since?->toIso8601String();

                if ($broken) {
                    throw new \RuntimeException('the register could not be read');
                }
            }),
        );

        $first = $engine->run();
        self::assertSame([null, null], $seen);

        // The second is not told that its window was read a moment ago by the first.
        [$seen, $broken] = [[], true];
        $this->travel(10)->minutes();
        $engine->run();
        self::assertSame([$first['started_at'], $first['started_at']], $seen);

        [$seen, $broken] = [[], false];
        $this->travel(10)->minutes();
        $engine->run();
        self::assertSame([$first['started_at'], $first['started_at']], $seen, 'one of them has not read that window yet');
    }

    // ── Builders ─────────────────────────────────────────────────────────────────

    /** @param  \Closure(DetectionWindow): void  $look */
    private function watcher(\Closure $look): Detector
    {
        return new class($look) implements Detector
        {
            public function __construct(private readonly \Closure $look) {}

            public function type(): string
            {
                return NotificationTypes::LEGAL_DEADLINE_APPROACHING;
            }

            public function detect(DetectionWindow $window): iterable
            {
                ($this->look)($window);

                return [];
            }
        };
    }

    private function engine(Detector ...$detectors): NotificationEngine
    {
        return new NotificationEngine(
            app(NotificationDispatcher::class),
            app(RuleResolver::class),
            ...$detectors,
        );
    }

    private function detector(string $type, string $dedupeKey): Detector
    {
        return new class($type, $dedupeKey) implements Detector
        {
            public function __construct(
                private readonly string $type,
                private readonly string $dedupeKey,
            ) {}

            public function type(): string
            {
                return $this->type;
            }

            public function detect(DetectionWindow $window): iterable
            {
                yield new Candidate(
                    type: $this->type,
                    companyId: null,
                    dedupeKey: $this->dedupeKey,
                    severity: 'warning',
                    title: 'Something happened',
                    titleAr: 'حدث شيء ما',
                    announceOnFirstRun: true,
                );
            }
        };
    }

    private function checkpoint(string $stepKey, bool $complete): SyncCheckpoint
    {
        return SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'step_key' => $stepKey,
            'model' => 'res.partner',
            'company_id' => null,
            'backfill_complete' => $complete,
            'consecutive_failures' => 0,
            'total_records' => 0,
        ]);
    }
}
