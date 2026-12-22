<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Models\ClosingPeriod;
use App\Models\Scopes\CompanyScope;

/** Whether the period that has just ended is on its way to being closed. */
final class ReadinessWatcher implements Watcher
{
    public const NOT_OPENED = 'the_close_was_not_opened';

    public const HELD_BACK = 'the_close_is_held_back';

    public const NEVER_CLOSED = 'this_company_has_never_been_closed_here';

    public function __construct(private readonly ClosingReadiness $readiness) {}

    public function subject(): string
    {
        return MonitoringSubjects::FINANCIAL_READINESS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;

        foreach ($at->companyIds as $company) {
            $periods = ClosingPeriod::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company);

            if ($periods->clone()->doesntExist()) {
                // Nobody closes this company's books here, so a close that was not opened is a
                // choice and not something overlooked.
                $seen->couldNotLook(self::NEVER_CLOSED, $company);

                continue;
            }

            $ended = $periods->clone()
                ->whereDate('period_start', '<=', $at->to)
                ->whereDate('period_end', '>=', $at->to)
                ->whereDate('period_end', '<', $at->today)
                ->orderBy('period_end')
                ->get();

            $held = $ended->filter(fn (ClosingPeriod $period): bool => ! $period->isApproved()
                && $this->readiness->for($period)['state'] === ClosingReadiness::BLOCKED);

            $seen
                ->saw(new Sighting(
                    self::NOT_OPENED,
                    $ended->isEmpty() ? Sighting::records('company', [$company]) : [],
                    $company,
                    [Permissions::FINANCE_VIEW],
                    '/legal/closing',
                    lasts: false,
                ))
                ->saw(new Sighting(
                    self::HELD_BACK,
                    Sighting::records('closing_period', $held->modelKeys()),
                    $company,
                    [Permissions::FINANCE_VIEW],
                    '/legal/closing',
                ));
        }

        return $seen;
    }
}
