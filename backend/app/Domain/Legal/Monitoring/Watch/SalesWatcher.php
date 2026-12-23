<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Whether what a company sells has moved enough to be worth a look.
 *
 * Turnover is what most tax duties hang on, and a limit is easier to plan for on the way up. How
 * much counts as much is a setting of this installation and not a figure from any law.
 */
final class SalesWatcher implements Watcher
{
    public const ROSE = 'sales_rose_sharply';

    public const FELL = 'sales_fell_sharply';

    public function __construct(private readonly ReadsTheBooks $books) {}

    public function subject(): string
    {
        return MonitoringSubjects::SALES;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;
        $why = $at->whyNoDocuments();

        if ($why !== null) {
            return $seen->couldNotLook($why);
        }

        $last = CarbonImmutable::parse($at->today)->subDay();
        $first = $last->subDays(max(1, (int) config('premier.legal.monitoring.sales_window_days', 30)) - 1);
        $material = BigDecimal::of((string) config('premier.legal.monitoring.material_sales_change_percent', 25));

        foreach ($at->companyIds as $company) {
            ['percent' => $percent, 'why' => $why] = $this->books->salesMovement($company, $first->toDateString(), $last->toDateString());

            if ($percent === null) {
                $seen->couldNotLook((string) $why, $company);

                continue;
            }

            $moved = BigDecimal::of($percent);

            if ($moved->abs()->isGreaterThanOrEqualTo($material)) {
                $seen->saw(new Sighting(
                    $moved->isNegative() ? self::FELL : self::ROSE,
                    Sighting::records('company', [$company]),
                    $company,
                    [Permissions::SALES_VIEW],
                    '/sales',
                ));
            }
        }

        return $seen;
    }
}
