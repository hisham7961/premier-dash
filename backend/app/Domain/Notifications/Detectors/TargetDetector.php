<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * A sales target has been met, or is behind an even run-rate with the period half gone.
 *
 * The only detector that is genuinely per person: a target's progress is computed in the
 * reader's own reporting currency across the companies they can see, so two people can
 * legitimately get different percentages for the same target. The figure in the alert is
 * therefore the figure on that person's own dashboard, computed the same way, or there is
 * no alert at all.
 *
 * "At risk" uses straight-line pacing, and the text says so. Real sales are seasonal; this
 * answers "am I where an even month would put me", not "will I hit the target". Raising it
 * before the period is half gone would be noise — an empty first week is normal.
 */
final class TargetDetector implements Detector
{
    private const AT_RISK_BEHIND_PERCENT = '-10';

    public function __construct(private readonly TargetMetrics $targets) {}

    public function type(): string
    {
        return NotificationTypes::TARGET_REACHED;
    }

    /**
     * Both target types come from one pass: the progress call is the expensive part, and
     * reached and at-risk are two readings of the same number.
     */
    public function detect(DetectionWindow $window): iterable
    {
        $users = User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission(Permissions::TARGETS_VIEW));

        foreach ($users as $user) {
            yield from $this->forUser($user, $window);
        }
    }

    /**
     * @return iterable<Candidate>
     */
    private function forUser(User $user, DetectionWindow $window): iterable
    {
        // The scope is resolved for this person, exactly as a request would resolve it, so
        // every query underneath — including the globally scoped ones — sees their
        // companies and no others. The engine resets the context when the run ends.
        /*
         * Both steps, and the second one alone is not the same thing.
         *
         * `resolve($user)` with no ids returns EVERY company the person may see and never asks
         * `mayCombine()` — so a reader holding companies in two Odoo accounts, and no
         * `reports.view_combined`, was served a combined figure spanning both in a notification
         * they never asked for. §58's "never combine companies by default" in one line, and
         * worse than the interactive path: there is no click to decline.
         *
         * `ScopeSelection::resolve()` is where §7 lives — the remembered choice if it is still
         * authorised, one company otherwise. `DeliverScheduledReports` already does exactly this,
         * for exactly this reason, and these detectors did not.
         */
        $companies = app(CompanyContext::class)->resolve(
            $user,
            app(ScopeSelection::class)->resolve($user, null),
        );

        if ($companies->isEmpty() || $window->restsOnHalfReadBooks($companies->ids())) {
            return;
        }

        $context = MetricContext::from(
            $companies,
            DateRange::preset('month_to_date', $window->businessToday()),
        );

        // One alert for each figure a target is set on: they are never one sum.
        foreach ($this->targets->progress($context, 'month')['by_metric'] as $progress) {
            yield from $this->forFigure($progress, $context, $window, $user, $companies->ids());
        }
    }

    /**
     * @param  array<string, mixed>  $progress  one entry of `TargetMetrics::progress()['by_metric']`
     * @param  list<int>  $companyIds
     * @return iterable<Candidate>
     */
    private function forFigure(array $progress, MetricContext $context, DetectionWindow $window, User $user, array $companyIds): iterable
    {
        $percent = $progress['percent'];

        if (! $percent->isAvailable()) {
            return;
        }

        $period = $progress['period'];
        $periodKey = (string) ($period['start'] ?? $window->businessToday()->toDateString());
        $value = BigDecimal::of((string) $percent->decimal());
        $achieved = $progress['achieved']->money();
        $target = $progress['target']->money();

        $metric = (string) $progress['metric_key'];
        [$estimate, $estimateAr] = $percent->isEstimated() ? [' What was achieved is an estimate.', ' وما تحقق تقدير.'] : ['', ''];
        $figures = [
            'metric' => $metric,
            'percent' => $percent->decimal(),
            'achieved' => $achieved?->toDecimalString(),
            'target' => $target?->toDecimalString(),
            'currency' => $context->reportingCurrency,
            'period_start' => $period['start'] ?? null,
            'period_end' => $period['end'] ?? null,
        ];

        if ($value->compareTo(BigDecimal::of('100')) >= 0) {
            yield new Candidate(
                type: NotificationTypes::TARGET_REACHED,
                companyId: null,
                // Once per person per period. A target met on the 10th is not re-announced
                // on the 11th.
                dedupeKey: "target_reached:{$periodKey}:month:{$metric}",
                severity: 'success',
                title: 'Target reached',
                titleAr: 'تحقق الهدف',
                body: sprintf('%s%% of this month\'s target for %s.%s', rtrim(rtrim((string) $percent->decimal(), '0'), '.'), mb_strtolower((string) $progress['metric_label']), $estimate),
                bodyAr: sprintf('%s%% من هدف هذا الشهر في %s.%s', rtrim(rtrim((string) $percent->decimal(), '0'), '.'), $progress['metric_label_ar'], $estimateAr),
                data: $figures,
                deepLink: '/targets',
                onlyForUserId: (int) $user->id,
                ageExempt: true,
                announceOnFirstRun: true,
                readFrom: $companyIds,
            );

            return;
        }

        $pace = $progress['pace'];

        if (! $pace->isAvailable()) {
            return;
        }

        $daysElapsed = (int) ($period['days_elapsed'] ?? 0);
        $daysTotal = (int) ($period['days_total'] ?? 0);

        if ($daysTotal <= 0 || $daysElapsed * 2 < $daysTotal) {
            return;
        }

        if (BigDecimal::of((string) $pace->decimal())->compareTo(BigDecimal::of(self::AT_RISK_BEHIND_PERCENT)) > 0) {
            return;
        }

        yield new Candidate(
            type: NotificationTypes::TARGET_AT_RISK,
            companyId: null,
            // Weekly while it stays behind: daily would be nagging, once would be missable.
            dedupeKey: sprintf('target_at_risk:%s:week%s:%s', $periodKey, $window->businessToday()->format('W'), $metric),
            severity: 'warning',
            title: 'Target behind pace',
            titleAr: 'الهدف متأخر عن المسار',
            body: sprintf(
                '%s: %s%% achieved with %d of %d days gone, %s%% behind an even run-rate.%s',
                $progress['metric_label'],
                rtrim(rtrim((string) $percent->decimal(), '0'), '.'),
                $daysElapsed,
                $daysTotal,
                ltrim((string) $pace->decimal(), '-'),
                $estimate,
            ),
            bodyAr: sprintf(
                '%s: تحقق %s%% بعد %d من %d يوماً، بتأخر %s%% عن الوتيرة المتساوية.%s',
                $progress['metric_label_ar'],
                rtrim(rtrim((string) $percent->decimal(), '0'), '.'),
                $daysElapsed,
                $daysTotal,
                ltrim((string) $pace->decimal(), '-'),
                $estimateAr,
            ),
            data: [...$figures, 'pace' => $pace->decimal(), 'days_elapsed' => $daysElapsed, 'days_total' => $daysTotal],
            deepLink: '/targets',
            onlyForUserId: (int) $user->id,
            ageExempt: true,
            announceOnFirstRun: true,
            readFrom: $companyIds,
        );
    }
}
