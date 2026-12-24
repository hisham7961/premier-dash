<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Figures;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\QueryResult;
use App\Models\LegalEntity;

/**
 * The figures of a company, for everything in the center. Nothing else here reads a book.
 *
 * It answers whoever the request is from, whose permissions decide, or nobody in unattended work, and then
 * `needs` says what a reader will have to hold.
 *
 * No figure is read yet: each one is told as not there, with that reason.
 */
final readonly class CompanyFigures
{
    /** @param  string  $id  of the registry of metrics, or of the figures of a period */
    public function metric(LegalEntity $company, string $id, DateRange $days): Figure
    {
        return new Figure($id, self::notReadYet(), $days);
    }

    /** @param  array{metrics: list<string>, dimensions?: list<string>, grain?: string, filters?: array<string, mixed>, limit?: int}  $query */
    public function ask(LegalEntity $company, array $query, DateRange $days): QueryResult
    {
        $metrics = array_values($query['metrics']);

        return new QueryResult([], array_fill_keys($metrics, self::notReadYet()), $metrics, 0);
    }

    /**
     * One figure after another in time, oldest first.
     *
     * @param  string  $grain  `day, week, month, quarter, year`
     * @return list<Figure> none where there is no history to tell
     */
    public function series(LegalEntity $company, string $id, string $grain, DateRange $days): array
    {
        return [];
    }

    private static function notReadYet(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE,
            (string) __('strategy_core.figures.not_read_yet', [], 'en'), (string) __('strategy_core.figures.not_read_yet', [], 'ar'));
    }
}
