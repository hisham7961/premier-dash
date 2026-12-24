<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Grain;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Figures\WhenItWasRead;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;

/**
 * The lines that are drawn under a brief: a figure over the days up to its last one.
 *
 * A point that is not known stays in the line and says why. It is never nought and never left out, since a line
 * that closes over a gap tells something nobody knows.
 */
final readonly class LinesOfABrief
{
    /** By day only what a day can say. */
    private const BY_DAY = ['net_invoiced_sales'];

    private const BY_MONTH = ['net_invoiced_sales', 'net_profit'];

    public function __construct(private BooksOfACompany $books, private CompanyFigures $figures, private WhenItWasRead $reading) {}

    /** @return list<array<string, mixed>> as they are kept on the brief */
    public function of(Knowledge $who, string $kind, DateRange $days): array
    {
        if ($this->books->of($who->company)->whyNotRead !== null) {
            return [];
        }

        [$grain, $over] = BriefKinds::lines($kind, $days);
        $lines = [];

        foreach ($grain === Grain::DAY ? self::BY_DAY : self::BY_MONTH as $id) {
            $series = $this->figures->series($who->company, $id, $grain, $over);

            if ($series === []) {
                continue;
            }

            $books = array_map(static fn (array $one): array => ['company_id' => $one['company_id'], 'name' => $one['name']], $series[0]->parts);
            $isWhole = $books === [] || array_any($series, static fn (Figure $one): bool => $one->metric->isAvailable());

            $lines[] = [
                'id' => $id, 'title' => Said::of('strategy_office.figures.'.$id)->toKept(), 'grain' => $grain, 'needs' => $series[0]->needs,
                'from' => $over->startDate(), 'to' => $over->endDate(),
                'lines' => $isWhole
                    ? [['name' => null, 'points' => $this->points($who, $id, null, $series)]]
                    : array_map(fn (array $book): array => ['name' => $book['name'], 'points' => $this->points($who, $id, (int) $book['company_id'], $series)], $books),
            ];
        }

        return $lines;
    }

    /**
     * @param  list<Figure>  $series
     * @return list<array{from: string, to: string, metric: array<string, mixed>}>
     */
    private function points(Knowledge $who, string $id, ?int $book, array $series): array
    {
        $points = [];
        $mayWait = true;

        // From the last day back: once one day was read to its end, the days before it were as well.
        foreach (array_reverse($series) as $figure) {
            $metric = $book === null ? $figure->metric : array_column($figure->parts, 'metric', 'company_id')[$book];
            $waits = $mayWait ? $this->reading->waitsFor($who, $id, $figure->days, $book) : null;
            $mayWait = $waits !== null;

            $points[] = [
                'from' => $figure->days->startDate(), 'to' => $figure->days->endDate(),
                'metric' => ($waits !== null && $metric->isAvailable() ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $waits->in('en'), $waits->in('ar')) : $metric)->toKept(),
            ];
        }

        return array_reverse($points);
    }
}
