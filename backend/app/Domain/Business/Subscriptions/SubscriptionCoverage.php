<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Support\PeriodName;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which periods this platform actually observed, and therefore which questions have answers.
 *
 * V3 §30 asks for missing historical periods to be monitored and §58 forbids treating missing data
 * as zero. For recurring revenue those two rules meet in one place: the history is observed rather
 * than fetched (see the `subscription_observations` migration), so a window this platform did not
 * look over has no measurement in it — and a bridge computed across that window would show no
 * change where there may have been a great deal.
 *
 * So every change figure asks this class first, and this class answers with the observation record
 * rather than with an assumption. The distinction a reader is owed, and which is kept throughout:
 *
 * - **Covered** — the observer ran on both endpoints of the window, and on enough of the days
 *   between it that a change cannot have been missed in silence.
 * - **Partially covered** — the window begins before the first observation, or there are gaps in
 *   the middle. Answerable over the observed part, and stated as such.
 * - **Not covered** — no observation inside the window at all. Refused, with the first observed
 *   day named so a reader knows what to ask instead.
 *
 * Observation gaps are counted as *days without a run*, not as days without a change. A fortnight
 * in which nothing changed and a fortnight nobody looked at are the same empty table and completely
 * different facts.
 */
final class SubscriptionCoverage
{
    /** A window missing more than this share of its days is reported as having gaps. */
    public const GAP_TOLERANCE = 0.10;

    /**
     * The observation record of every connection these companies belong to.
     *
     * One list, read by the coverage endpoint and by the assistant's subscription tool, because
     * *"how far back can you tell me anything"* must have one answer. `observing` is whether this
     * platform is recording a history for the connection at all — deliberately not *"is this Odoo
     * shape mirrored"*, which is the admin subscription report's question and would mean reaching
     * into the Odoo layer from a screen.
     *
     * @param  list<int>  $companyIds
     * @return list<array{connection_id: int, connection: string, discovery_state: ?string, shape: ?string, observing: bool, history_from: ?string, observation: array<string, mixed>}>
     */
    public static function forCompanies(array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        return DB::table('companies')
            ->join('odoo_connections as c', 'c.id', '=', 'companies.odoo_connection_id')
            ->whereIn('companies.id', $companyIds)
            ->select('c.id', 'c.name', 'c.subscription_state as discovery_state', 'c.subscription_shape', 'c.subscription_history_from')
            ->distinct()
            ->get()
            ->map(static fn (object $row): array => [
                'connection_id' => (int) $row->id,
                'connection' => (string) $row->name,
                'discovery_state' => $row->discovery_state,
                'shape' => $row->subscription_shape,
                'observing' => $row->subscription_history_from !== null,
                'history_from' => $row->subscription_history_from === null ? null : (string) $row->subscription_history_from,
                'observation' => self::forConnection((int) $row->id),
            ])
            ->all();
    }

    /**
     * What is known about one connection's observation record.
     *
     * @return array{from: ?string, to: ?string, days_observed: int, span_days: int, gap_days: int, subscriptions_last_seen: int}
     */
    public static function forConnection(int $connectionId): array
    {
        $row = DB::table('subscription_observation_runs')
            ->selectRaw('min(observed_on) as first_day, max(observed_on) as last_day, count(*) as days')
            ->where('odoo_connection_id', $connectionId)
            ->first();

        $first = $row?->first_day;
        $last = $row?->last_day;

        if ($first === null || $last === null) {
            return [
                'from' => null,
                'to' => null,
                'days_observed' => 0,
                'span_days' => 0,
                'gap_days' => 0,
                'subscriptions_last_seen' => 0,
            ];
        }

        $span = CarbonImmutable::parse((string) $first)->diffInDays(CarbonImmutable::parse((string) $last));
        $span = (int) $span + 1;
        $days = (int) ($row->days ?? 0);

        $seen = DB::table('subscription_observation_runs')
            ->where('odoo_connection_id', $connectionId)
            ->orderByDesc('observed_on')
            ->value('subscriptions_seen');

        return [
            'from' => (string) $first,
            'to' => (string) $last,
            'days_observed' => $days,
            'span_days' => $span,
            'gap_days' => max(0, $span - $days),
            'subscriptions_last_seen' => (int) ($seen ?? 0),
        ];
    }

    /**
     * Whether a reporting range can be answered from observations, and how fully.
     *
     * @param  list<int>  $connectionIds
     * @return array{state: string, from: ?string, to: ?string, observed_from: ?string, days_observed: int, gap_days: int, reason: ?string, detail: ?string, detail_ar: ?string}
     */
    public static function forRange(DateRange $range, array $connectionIds): array
    {
        $start = $range->startDate();
        $end = $range->endDate();

        if ($connectionIds === []) {
            return self::answer('not_covered', $start, $end, null, 0, 0,
                'no_subscription_history',
                'No connection is in scope, so no subscription observation covers this period.',
                'لا يوجد اتصال ضمن النطاق، لذلك لا تغطي أي ملاحظة اشتراك هذه الفترة.');
        }

        $runs = DB::table('subscription_observation_runs')
            ->selectRaw('min(observed_on) as first_day, max(observed_on) as last_day, count(distinct observed_on) as days')
            ->whereIn('odoo_connection_id', $connectionIds)
            ->first();

        $observedFrom = $runs?->first_day === null ? null : (string) $runs->first_day;

        if ($observedFrom === null) {
            return self::answer('not_covered', $start, $end, null, 0, 0,
                'no_subscription_history',
                'This platform has not yet recorded what the subscriptions are worth, so nothing can be compared over time. Observation begins at the next synchronisation.',
                'لم تسجّل هذه المنصة بعد قيمة الاشتراكات، لذلك لا يمكن مقارنة أي شيء عبر الزمن. تبدأ الملاحظة عند المزامنة التالية.');
        }

        // Days inside the window on which the observer ran, for any connection in scope.
        $inWindow = DB::table('subscription_observation_runs')
            ->whereIn('odoo_connection_id', $connectionIds)
            ->whereBetween('observed_on', [$start, $end])
            ->distinct()
            ->count('observed_on');

        if ($inWindow === 0) {
            return self::answer('not_covered', $start, $end, $observedFrom, 0, 0,
                'no_subscription_history',
                'No subscription observation falls inside this period. The record begins on '.PeriodName::day($observedFrom, 'en').'.',
                'لا تقع أي ملاحظة اشتراك داخل هذه الفترة. يبدأ السجل في '.PeriodName::day($observedFrom, 'ar').'.');
        }

        $windowDays = (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
        $gaps = max(0, $windowDays - $inWindow);
        $startsEarly = $observedFrom > $start;

        if ($startsEarly || $gaps > (int) ceil($windowDays * self::GAP_TOLERANCE)) {
            $detail = $startsEarly
                ? 'Observation of these subscriptions began on '.PeriodName::day($observedFrom, 'en').', inside the period asked about, so the change is measured from there rather than from '.PeriodName::day($start, 'en').'.'
                : "This platform observed {$inWindow} of the {$windowDays} days in this period; a change inside the {$gaps} unobserved days is not in this figure.";

            $detailAr = $startsEarly
                ? 'بدأت ملاحظة هذه الاشتراكات في '.PeriodName::day($observedFrom, 'ar').'، أي داخل الفترة المسؤول عنها، لذلك يُقاس التغيّر من ذلك التاريخ لا من '.PeriodName::day($start, 'ar').'.'
                : "لاحظت المنصة {$inWindow} من أصل {$windowDays} يوماً في هذه الفترة؛ وأي تغيّر داخل الأيام الـ{$gaps} غير الملاحَظة ليس ضمن هذا الرقم.";

            return self::answer('partial', $start, $end, $observedFrom, $inWindow, $gaps, null, $detail, $detailAr);
        }

        return self::answer('covered', $start, $end, $observedFrom, $inWindow, $gaps, null, null, null);
    }

    /**
     * The day a comparison should start from: the later of the period's start and the first
     * observation. Never earlier, because there is no measurement there.
     */
    public static function effectiveStart(DateRange $range, array $connectionIds): string
    {
        $coverage = self::forRange($range, $connectionIds);

        return max($range->startDate(), (string) ($coverage['observed_from'] ?? $range->startDate()));
    }

    /** @return array{state: string, from: ?string, to: ?string, observed_from: ?string, days_observed: int, gap_days: int, reason: ?string, detail: ?string, detail_ar: ?string} */
    private static function answer(
        string $state,
        string $from,
        string $to,
        ?string $observedFrom,
        int $days,
        int $gaps,
        ?string $reason,
        ?string $detail,
        ?string $detailAr,
    ): array {
        return [
            'state' => $state,
            'from' => $from,
            'to' => $to,
            'observed_from' => $observedFrom,
            'days_observed' => $days,
            'gap_days' => $gaps,
            'reason' => $reason,
            'detail' => $detail,
            'detail_ar' => $detailAr,
        ];
    }

    /** Today, in the business timezone — the day an observation is dated. */
    public static function today(): string
    {
        return BusinessTime::today()->toDateString();
    }
}
