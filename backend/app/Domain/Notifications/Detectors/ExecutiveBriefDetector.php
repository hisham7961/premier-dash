<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\InsightPresenter;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\User;

/**
 * V3 §39's daily executive brief: what the Insights Center found, once each morning.
 *
 * The brief is a pointer and not a copy. It names the worst few findings in the detectors' own
 * words, says how many more are on the page, and links there - it does not restate their figures.
 * That is the same rule the decision workspace keeps: a finding re-measures when it is opened, so
 * nothing here can present this morning's figure under this afternoon's heading. What the payload
 * does carry is each finding's fingerprint, computed exactly as the endpoint computes it, so a
 * client can match a line of the brief to the card it came from.
 *
 * ## Scope and permissions during scheduled generation
 *
 * §39 asks that scheduled generation respect permissions, budgets and data scope. It is generated
 * **per reader**, not per company and filtered afterwards: the scope is resolved for that person
 * exactly as a request would resolve it, and the engine is then handed a `MetricContext` that
 * cannot be asked for a company they may not see. Each detector's own permission still governs
 * whether its check runs, so two readers of the same business can receive different briefs, and
 * neither can learn a figure from the other's. §37's budgets are respected by being read: the
 * budget finding is one of the checks, with the budget's own period and the budget's own scope.
 *
 * No model is called anywhere in here. Every finding is arithmetic, so a brief generated for every
 * reader every morning cannot incur an AI charge - which is the other reading of §39's "respect
 * budgets", and the one that would otherwise be a standing bill nobody authorised.
 *
 * ## Month to date, and why not yesterday
 *
 * The summary beside this one reports yesterday, because a closed day is a fact that will not
 * change. A finding is a comparison, and most of these comparisons have nothing to say about a
 * single day: margin compression, receivables growth and budget variance all read a period against
 * the one before it, and a one-day window would report an unavailable check rather than a quiet
 * business. So the brief reads the month to date, which is what the dashboard opens on, and the
 * card a reader taps through to is the card the brief named.
 *
 * ## When nothing is sent
 *
 * Nothing found, nothing sent. An empty brief every morning teaches people to ignore the channel,
 * and §39's own screen already distinguishes "nothing is wrong" from "we did not look". Checks that
 * could not run are counted in the body of a brief that has something to say - so a reader is never
 * told two findings and left to assume the other eleven checks came back clean - but they do not
 * raise a brief of their own: a business with no budgets configured would otherwise be told every
 * morning, for ever, that the budget check did not run.
 */
final class ExecutiveBriefDetector implements Detector
{
    use BidiText;

    /** Findings named in the sentence. The rest are counted and left on the page. */
    private const NAMED = 3;

    public function __construct(private readonly InsightEngine $insights) {}

    public function type(): string
    {
        return NotificationTypes::EXECUTIVE_BRIEF;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $users = User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission(Permissions::DASHBOARD_VIEW));

        foreach ($users as $user) {
            $candidate = $this->forUser($user, $window);

            if ($candidate !== null) {
                yield $candidate;
            }
        }
    }

    private function forUser(User $user, DetectionWindow $window): ?Candidate
    {
        // Resolved per person, exactly as a request would. The engine resets it afterwards.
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
            return null;
        }

        $today = $window->businessToday();
        $range = DateRange::of($today->startOfMonth(), $today, 'month_to_date');
        $outcome = $this->insights->detect(MetricContext::from($companies, $range), $user);

        /** @var list<Insight> $found */
        $found = $outcome['insights'];

        if ($found === []) {
            return null;
        }

        $presenter = InsightPresenter::for($companies);
        $counts = $this->counts($found);
        $notChecked = count($outcome['unavailable']);

        return new Candidate(
            type: $this->type(),
            companyId: null,
            dedupeKey: 'executive_brief:'.$today->toDateString(),
            severity: $this->severity($counts),
            title: $this->title($counts, false),
            titleAr: $this->title($counts, true),
            body: $this->body($found, $notChecked, false),
            bodyAr: $this->body($found, $notChecked, true),
            data: [
                'date' => $today->toDateString(),
                'period_start' => $range->startDate(),
                'period_end' => $range->endDate(),
                'found' => count($found),
                'urgent' => $counts[Insight::URGENT],
                'notable' => $counts[Insight::NOTABLE],
                'informational' => $counts[Insight::INFORMATIONAL],
                // Checks this reader may run that could not be run, and checks their permissions
                // do not open. Kept apart: one is a state of the data, the other of the role.
                'not_checked' => $notChecked,
                'withheld' => count($outcome['withheld']),
                'kinds' => array_values(array_unique(array_map(
                    static fn (Insight $insight): string => $insight->kind,
                    $found,
                ))),
                // The identity the insights endpoint returns beside each card, so a client can
                // match a line of this brief to the finding it names.
                'fingerprints' => array_map(
                    static fn (Insight $insight): string => $insight->fingerprint(
                        $presenter->periodFor($insight, $range),
                    ),
                    array_slice($found, 0, self::NAMED),
                ),
            ],
            deepLink: '/insights',
            onlyForUserId: (int) $user->id,
            // A position rather than a thing that happened at a moment, and worth sending on the
            // morning the app is installed: both for the same reason the daily summary is.
            ageExempt: true,
            announceOnFirstRun: true,
            readFrom: $companies->ids(),
        );
    }

    /**
     * @param  list<Insight>  $found
     * @return array<string, int>
     */
    private function counts(array $found): array
    {
        $counts = [Insight::URGENT => 0, Insight::NOTABLE => 0, Insight::INFORMATIONAL => 0];

        foreach ($found as $insight) {
            $counts[$insight->severity] = ($counts[$insight->severity] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * The worst severity present, in the vocabulary the notification screens already colour by.
     *
     * @param  array<string, int>  $counts
     */
    private function severity(array $counts): string
    {
        return match (true) {
            $counts[Insight::URGENT] > 0 => 'danger',
            $counts[Insight::NOTABLE] > 0 => 'warning',
            default => 'info',
        };
    }

    /** @param  array<string, int>  $counts */
    private function title(array $counts, bool $arabic): string
    {
        $urgent = $counts[Insight::URGENT];

        if ($urgent > 0) {
            return $arabic
                ? 'الموجز التنفيذي: '.self::isolated($urgent).' عاجل'
                : 'Executive brief: '.self::isolated($urgent).' urgent';
        }

        $total = array_sum($counts);

        return $arabic
            ? 'الموجز التنفيذي: '.self::isolated($total).' للنظر'
            : 'Executive brief: '.self::isolated($total).' to look at';
    }

    /**
     * The worst few findings in their own words, then what the brief is not telling the reader.
     *
     * @param  list<Insight>  $found
     */
    private function body(array $found, int $notChecked, bool $arabic): string
    {
        $named = array_slice($found, 0, self::NAMED);
        $titles = array_map(
            static fn (Insight $insight): string => $insight->title[$arabic ? 'ar' : 'en'],
            $named,
        );

        $sentence = implode($arabic ? '؛ ' : '; ', $titles).'.';
        $more = count($found) - count($named);

        if ($more > 0) {
            $sentence .= $arabic
                ? ' و'.self::isolated($more).' أخرى على الصفحة.'
                : ' '.self::isolated($more).' more on the page.';
        }

        if ($notChecked > 0) {
            // Said on every brief that has anything to say, because "two findings" read alone is
            // a claim that everything else was checked and was fine.
            $sentence .= $arabic
                ? ' وتعذّر إجراء '.self::isolated($notChecked).' من الفحوص، وهي معروضة بأسبابها.'
                : ' '.self::isolated($notChecked).' checks could not be run, and the page says why.';
        }

        return $sentence;
    }
}
