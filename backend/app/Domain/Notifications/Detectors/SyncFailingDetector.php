<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Analytics\Support\AccountInWords;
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
 * One alert per account per day, not one per failing dataset: twenty of them failing is one problem —
 * usually a lapsed key or an unreachable host — and twenty notifications about it would bury the
 * rest of the channel. It names the account and opens it, because with two connected the page would
 * otherwise show the healthy one. An account that somebody switched off stands still on purpose and
 * is not among them.
 */
final class SyncFailingDetector implements Detector
{
    use BidiText;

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

        // With its account at hand, `isStale()` — which reads the account's cadence floor — does not
        // fetch one for every checkpoint.
        $accounts = OdooConnection::query()->where('is_active', true)->get()->keyBy('id');

        /** @var Collection<int, SyncCheckpoint> $checkpoints */
        $checkpoints = SyncCheckpoint::query()
            ->whereIn('odoo_connection_id', $accounts->keys())
            ->get()
            ->each(static fn (SyncCheckpoint $checkpoint) => $checkpoint->setRelation('connection', $accounts[$checkpoint->odoo_connection_id]));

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

            $account = $accounts[$connectionId];
            $said = $failing->isNotEmpty()
                ? $this->saysWhatFails($account, $failing, $worst, $steps->count())
                : $this->saysWhatIsLate($account, $stale, $steps->count());

            yield new Candidate(
                type: $this->type(),
                companyId: null,
                dedupeKey: "sync_failing:{$connectionId}:{$today}",
                severity: 'danger',
                title: 'Data has stopped arriving from Odoo: '.self::isolated($account->name),
                titleAr: 'توقف وصول البيانات من أودو: '.self::isolated($account->name),
                body: $said['en'],
                bodyAr: $said['ar'],
                data: [
                    'odoo_connection_id' => (int) $connectionId,
                    'failing_steps' => $failing->count(),
                    'stale_steps' => $stale->count(),
                    'total_steps' => $steps->count(),
                    'worst_step' => $worst?->step_key,
                    'worst_consecutive_failures' => (int) ($worst?->consecutive_failures ?? 0),
                    'last_success_at' => $oldest?->last_success_at?->toIso8601String(),
                ],
                deepLink: "/admin/sync?connection={$connectionId}",
                ageExempt: true,
                announceOnFirstRun: true,
                odooAccountId: (int) $connectionId,
            );
        }
    }

    /**
     * What is wrong with the account, or else with the dataset that failed most often, and how much
     * does not arrive because of it.
     *
     * @param  Collection<int, SyncCheckpoint>  $failing
     * @return array{en: string, ar: string}
     */
    private function saysWhatFails(OdooConnection $account, Collection $failing, SyncCheckpoint $worst, int $all): array
    {
        $why = AccountInWords::trouble($account) ?? AccountInWords::troubleWith($worst);
        $which = AccountInWords::datasets($failing->sortByDesc('consecutive_failures')->pluck('step_key')->all());

        return [
            'en' => rtrim((string) $why['title']['en'], '.').'. '.sprintf(
                '%d of %d datasets have failed %d times or more in a row: %s.',
                $failing->count(), $all, self::CONSECUTIVE_FAILURES, $which['en'],
            ),
            'ar' => rtrim((string) $why['title']['ar'], '.').'. '.sprintf(
                'تعذّرت قراءة %d من أصل %d من مجموعات البيانات %d مرات متتالية أو أكثر: %s.',
                $failing->count(), $all, self::CONSECUTIVE_FAILURES, $which['ar'],
            ),
        ];
    }

    /**
     * Nothing failed and nothing arrives: a step of the setup is open again, or nobody is reading.
     *
     * @param  Collection<int, SyncCheckpoint>  $late
     * @return array{en: string, ar: string}
     */
    private function saysWhatIsLate(OdooConnection $account, Collection $late, int $all): array
    {
        $why = AccountInWords::trouble($account)['title'] ?? [
            'en' => 'No reading of them failed, so look first whether the background work of this platform is running',
            'ar' => 'لم تفشل قراءة أي منها، فتأكّد أولاً أن العمل في الخلفية لهذه المنصة يعمل',
        ];
        $which = AccountInWords::datasets($late->sortBy('last_success_at')->pluck('step_key')->all());

        return [
            'en' => sprintf('%d of %d datasets have not been read for longer than they should: %s. ', $late->count(), $all, $which['en'])
                .rtrim((string) $why['en'], '.').'.',
            'ar' => sprintf('لم تُقرأ %d من أصل %d من مجموعات البيانات منذ مدة أطول من المعتاد: %s. ', $late->count(), $all, $which['ar'])
                .rtrim((string) $why['ar'], '.').'.',
        ];
    }
}
