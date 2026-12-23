<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Budget;
use App\Models\User;

/**
 * V3 §37's *"overspending alerts"*: a spending budget has reached the share of itself the owner
 * said to warn at.
 *
 * Per person, like {@see TargetDetector} and for the same reason: a budget's consumption is computed
 * in the reader's own reporting currency over the companies they can see, so two people can
 * legitimately get different percentages for the same budget. The figure in the alert is therefore
 * the figure on that person's own screen, computed by the same engine, or there is no alert at all.
 *
 * ## Only spending budgets, and only this one alert
 *
 * §37 asks for overspending alerts and names no other. A revenue budget behind pace is shown on the
 * screen as `at_risk`, which an owner sees when they look; it raises nothing here, because adding a
 * notification type nobody asked for means every owner carries it forever.
 *
 * Which budgets are "spending" is not decided in this file. `BudgetMeasure::direction()` reads it
 * from the metric registry's own `higherIsBetter`, so a cost figure added to the registry later is
 * alerted on without anybody remembering this detector exists.
 *
 * ## It alerts on the period that is running, and not on history
 *
 * A budget for a month that has already ended is settled: telling an owner in March that they
 * overspent in January is an archive entry, not an alert, and they have had the screen all along.
 * So only the period containing today is considered.
 *
 * The threshold is the budget's own `alert_at_percent`, which defaults to 100 — "tell me when it is
 * spent". An owner who wants warning sets it lower; one who tolerates a few per cent of drift sets
 * it higher, which is the difference between a useful alert and one they learn to dismiss.
 */
final class BudgetDetector implements Detector
{
    public function __construct(private readonly BudgetProgress $progress) {}

    public function type(): string
    {
        return NotificationTypes::BUDGET_OVERSPENT;
    }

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
        // Resolved for this person exactly as a request would resolve it, so every query
        // underneath — the company-scoped budget table included — sees their companies and no
        // others. The engine resets the context when the run ends.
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

        if ($companies->isEmpty()) {
            return;
        }

        $today = $window->businessToday();
        $readable = BudgetMeasure::readableBy($user);

        if ($readable === []) {
            return;
        }

        $spending = array_values(array_filter(
            $readable,
            static fn (string $measure): bool => BudgetMeasure::direction($measure) === BudgetMeasure::DIRECTION_SPEND,
        ));

        if ($spending === []) {
            return;
        }

        $budgets = Budget::query()
            ->with('company:id,name,display_name_override')
            ->whereIn('measure', $spending)
            ->where('period_start', '<=', $today->toDateString())
            ->where('period_end', '>=', $today->toDateString())
            ->orderBy('company_id')
            ->orderBy('measure')
            ->limit(BudgetProgress::MAX_BUDGETS)
            ->get()
            ->all();

        if ($budgets === []) {
            return;
        }

        $context = MetricContext::from($companies, DateRange::preset('month_to_date', $today));
        $answer = $this->progress->measure($budgets, $context, $user);

        foreach ($answer['groups'] as $group) {
            yield from $this->forGroup($group, $context, $user);
        }
    }

    /**
     * @param  array<string, mixed>  $group
     * @return iterable<Candidate>
     */
    private function forGroup(array $group, MetricContext $context, User $user): iterable
    {
        /** @var array<string, mixed> $subject */
        $subject = $group['subject'];

        foreach ($group['periods'] as $period) {
            $consumption = $period['consumption_percent'] ?? null;

            if ($consumption === null || ! $consumption->isAvailable()) {
                continue;
            }

            $status = (string) $period['status'];

            if (! in_array($status, ['over', 'at_risk'], true)) {
                continue;
            }

            $percent = $this->trim((string) $consumption->decimal());
            $what = (string) ($subject['member_label'] ?? $subject['member_key']);
            $whatAr = (string) ($subject['member_label_ar'] ?? $what);
            $figure = (string) $subject['measure_label'];
            $figureAr = (string) $subject['measure_label_ar'];
            $isOver = $status === 'over';

            yield new Candidate(
                type: NotificationTypes::BUDGET_OVERSPENT,
                companyId: (int) $subject['company_id'],
                // Once per budget per standing. A budget that reaches its warning share and then
                // passes 100% is worth saying twice; one that sits at 92% for a fortnight is not.
                dedupeKey: sprintf('budget_%s:%d:%s', $status, (int) $period['id'], $period['period']['start']),
                severity: $isOver ? 'warning' : 'info',
                title: $isOver ? 'Budget spent' : 'Budget nearly spent',
                titleAr: $isOver ? 'استُنفدت الميزانية' : 'أوشكت الميزانية على النفاد',
                body: sprintf(
                    '%s%% of the %s budget for %s has gone, with %d of %d days of the period left.%s',
                    $percent,
                    mb_strtolower($figure),
                    $what,
                    max(0, (int) $period['period']['days_total'] - (int) $period['period']['days_elapsed']),
                    (int) $period['period']['days_total'],
                    $consumption->isEstimated() ? ' What was spent is an estimate.' : '',
                ),
                bodyAr: sprintf(
                    'أُنفق %s%% من ميزانية %s الخاصة بـ%s، وبقي %d من %d يوماً من الفترة.%s',
                    $percent,
                    $figureAr,
                    $whatAr,
                    max(0, (int) $period['period']['days_total'] - (int) $period['period']['days_elapsed']),
                    (int) $period['period']['days_total'],
                    $consumption->isEstimated() ? ' وما أُنفق تقدير.' : '',
                ),
                data: [
                    'budget_id' => (int) $period['id'],
                    'measure' => (string) $subject['measure'],
                    'scope' => (string) $subject['scope'],
                    'member_key' => (string) $subject['member_key'],
                    'consumption_percent' => $consumption->decimal(),
                    'is_estimate' => $consumption->isEstimated(),
                    'alert_at_percent' => (int) $period['alert_at_percent'],
                    'budget' => $period['budget']->money()?->toDecimalString(),
                    'actual' => $period['actual']->money()?->toDecimalString(),
                    'currency' => $context->reportingCurrency,
                    'period_start' => $period['period']['start'],
                    'period_end' => $period['period']['end'],
                    // The figure is a plan against a record, and the alert says so where it is
                    // read as well as where it is drawn: §37 keeps the two apart everywhere.
                    'the_budget_is_not_an_accounting_figure' => true,
                ],
                deepLink: '/budgets',
                onlyForUserId: (int) $user->id,
                // A position rather than a thing that happened at a moment, exactly like a stock
                // level: there is no event timestamp to be too old.
                ageExempt: true,
                announceOnFirstRun: true,
            );
        }
    }

    /** `92.50` reads better than `92.500000`, and `100` better than `100.00`. */
    private function trim(string $percent): string
    {
        return str_contains($percent, '.')
            ? rtrim(rtrim($percent, '0'), '.')
            : $percent;
    }
}
