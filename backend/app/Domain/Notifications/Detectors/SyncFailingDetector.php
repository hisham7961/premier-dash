<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Illuminate\Support\Collection;

/**
 * Data has stopped arriving from Odoo.
 *
 * This is the alert that matters most and the one nobody can switch off. Every figure on
 * every screen is a reading of the mirror; when the mirror stops being filled, the figures
 * keep rendering and keep looking authoritative. The dashboard labels them stale, but a
 * dashboard nobody has open says nothing at all.
 *
 * One alert per connection per day, not one per failing step: twenty steps failing is one
 * problem — usually a lapsed key or an unreachable host — and twenty notifications about it
 * would bury the rest of the channel.
 */
final class SyncFailingDetector implements Detector
{
    /**
     * Below this a failure is a blip: a timeout, a rate limit, a restart. The sync engine
     * retries on its own cadence, and alerting on the first miss would alert constantly.
     */
    private const CONSECUTIVE_FAILURES = 3;

    public function type(): string
    {
        return NotificationTypes::SYNC_FAILING;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday()->toDateString();

        /** @var Collection<int, SyncCheckpoint> $checkpoints */
        $checkpoints = SyncCheckpoint::query()->get();

        if ($checkpoints->isEmpty()) {
            return;
        }

        // One query for the accounts these checkpoints belong to, so that `isStale()` — which
        // reads each account's cadence floor — does not fetch one per checkpoint.
        $connections = OdooConnection::query()
            ->whereIn('id', $checkpoints->pluck('odoo_connection_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $checkpoints->each(fn (SyncCheckpoint $checkpoint) => $checkpoint->setRelation(
            'connection',
            $connections[$checkpoint->odoo_connection_id] ?? null,
        ));

        foreach ($checkpoints->groupBy('odoo_connection_id') as $connectionId => $steps) {
            $failing = $steps->filter(
                static fn (SyncCheckpoint $step): bool => (int) $step->consecutive_failures >= self::CONSECUTIVE_FAILURES
            );

            // A step that has never succeeded at all on a fresh install is not a failure;
            // it is a sync that has not reached that model yet. Only count the stale ones
            // that have run before and stopped.
            $stale = $steps->filter(
                static fn (SyncCheckpoint $step): bool => $step->last_success_at !== null && $step->isStale()
            );

            if ($failing->isEmpty() && $stale->isEmpty()) {
                continue;
            }

            $worst = $failing->sortByDesc('consecutive_failures')->first() ?? $stale->first();
            $oldest = $steps
                ->filter(static fn (SyncCheckpoint $step): bool => $step->last_success_at !== null)
                ->sortBy('last_success_at')
                ->first();

            $failingCount = $failing->count();
            $staleCount = $stale->count();

            $body = $failingCount > 0
                ? sprintf(
                    '%d of %d steps have failed %d times or more. Worst: %s.',
                    $failingCount,
                    $steps->count(),
                    self::CONSECUTIVE_FAILURES,
                    (string) $worst?->step_key,
                )
                : sprintf('%d of %d steps have gone stale.', $staleCount, $steps->count());

            $bodyAr = $failingCount > 0
                ? sprintf(
                    'فشلت %d من %d خطوة %d مرات أو أكثر. الأسوأ: %s.',
                    $failingCount,
                    $steps->count(),
                    self::CONSECUTIVE_FAILURES,
                    (string) $worst?->step_key,
                )
                : sprintf('أصبحت %d من %d خطوة قديمة.', $staleCount, $steps->count());

            yield new Candidate(
                type: $this->type(),
                companyId: null,
                dedupeKey: "sync_failing:{$connectionId}:{$today}",
                severity: 'danger',
                title: 'Data has stopped arriving from Odoo',
                titleAr: 'توقف وصول البيانات من أودو',
                body: $body,
                bodyAr: $bodyAr,
                data: [
                    'odoo_connection_id' => (int) $connectionId,
                    'failing_steps' => $failingCount,
                    'stale_steps' => $staleCount,
                    'total_steps' => $steps->count(),
                    'worst_step' => $worst?->step_key,
                    'worst_consecutive_failures' => (int) ($worst?->consecutive_failures ?? 0),
                    'last_success_at' => $oldest?->last_success_at?->toIso8601String(),
                ],
                deepLink: '/admin/sync',
                ageExempt: true,
                announceOnFirstRun: true,
            );
        }
    }
}
