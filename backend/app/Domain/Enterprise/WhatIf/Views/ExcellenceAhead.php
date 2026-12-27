<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\Views\OfWork;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\WhatIf\Coming\ForecastFigure;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How long the processes of a company will take in the months ahead, from the middle case of each finished month. */
final class ExcellenceAhead extends TellsWhatMayCome
{
    use OfWork;

    /** Months read back, and processes of one page: each is read over its whole log once a month. */
    private const int MONTHS = 13;

    private const int MOST = 3;

    protected function area(): string
    {
        return 'excellence';
    }

    protected function answers(): array
    {
        return ['D08.15', 'D08.16', 'X10.1'];
    }

    protected function datasets(): array
    {
        return ['case_events', 'orders', 'charges', 'parcels', 'supplies', 'freights', 'work_items'];
    }

    protected function question(): string
    {
        return 'operations';
    }

    protected function needs(): array
    {
        return [P::ENTERPRISE_VIEW_OPERATIONS];
    }

    protected function coverageOf(Ask $ask): array
    {
        return self::coverage($ask);
    }

    protected function takesSeveral(): bool
    {
        return false;
    }

    /** A long log is read in the background, and until it is read its process waits: its months are not months of nothing. */
    protected function comings(Ask $ask): array
    {
        $company = array_first(self::companies($ask));
        $found = [];
        $begins = BusinessTime::today()->startOfMonth();
        $days = DateRange::of($begins->subMonthsNoOverflow(self::MONTHS)->toDateString(), $begins->subDay()->toDateString());

        foreach ($company === null ? [] : array_keys(app(Processes::class)->openTo($ask->reader, $company)) as $process) {
            // The most are those that anything can be told of: one nobody works by takes no place from another.
            if (count($found) === self::MOST) {
                break;
            }

            $months = app(Looks::class)->one($company, (string) $process, $days)->mined?->told['months'] ?? [];
            $numbers = array_map(static fn (array $one): array => ['on' => $one['month'], 'value' => (string) BigDecimal::of($one['median'])->dividedBy(3600, 4, RoundingMode::HalfUp)], $months);

            if ($numbers === []) {
                continue;
            }

            $found['process_'.count($found)] = $this->may->ofNumbers(ForecastFigure::ofAProcess('process_'.count($found), app(Processes::class)->name($company, (string) $process)), $numbers);
        }

        return $found;
    }
}
