<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;

/**
 * A figure of the company over days that are over and whose books were read to their end. Anything else is no figure
 * here: half a week that was read looks like a week that went badly.
 */
final readonly class FigureRead
{
    public function __construct(private CompanyFigures $figures, private BooksOfACompany $books, private SourcesStand $sources, private EntityClock $clock) {}

    /** @return array{0: Figure|null, 1: Said|null} the figure, or why there is none yet */
    public function over(Knowledge $who, string $metric, DateRange $days): array
    {
        $today = $this->clock->today($who->company);

        if ($days->endDate() >= $today->toDateString()) {
            return [null, Said::of('strategy_chances.not_read.not_over', ['on' => $days->endDate()])];
        }

        $books = $this->books->of($who->company);

        if ($books->whyNotRead !== null) {
            return [null, $books->whyNotRead];
        }

        $source = CompanyFigures::restsOn($metric);

        if (! $books->keptHere) {
            // Where nobody can say when it was read, it counts as not read.
            $stands = $source === null ? null : array_values($this->sources->of([$source], $books->companyIds()))[0] ?? null;

            if ($stands === null || $stands->lastRead === null || in_array($stands->state, SourceStanding::CANNOT_BE_TRUSTED, true)
                || CarbonImmutable::instance($stands->lastRead)->setTimezone($today->getTimezone())->toDateString() <= $days->endDate()
                || ($stands->readBackTo !== null && $stands->readBackTo > $days->startDate())) {
                return [null, Said::of('strategy_chances.not_read.not_yet')];
            }
        }

        $figure = $this->figures->metric($who->company, $metric, $days);

        return $figure->metric->isAvailable() && $figure->metric->decimal() !== null ? [$figure, null] : [null, EvidenceDraft::doubt($figure->metric) ?? Said::of('strategy_chances.not_read.not_one_number')];
    }
}
