<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Figures;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;

/**
 * Whether the books behind a figure were read after the days it is measured over.
 *
 * Days nobody has read hold nothing, and nothing is not a fall. What came of a remedy or of a forecast is
 * written down once and for good, so it waits until those days were read.
 */
final readonly class WhenItWasRead
{
    public function __construct(private BooksOfACompany $books, private SourcesStand $sources, private EntityClock $clock) {}

    /** Null where the figure can be measured over these days, else what it waits for. */
    public function waitsFor(Knowledge $who, string $metric, DateRange $days, ?int $onlyBook = null): ?Said
    {
        $books = $this->books->of($who->company);

        // Books kept by hand are entered and not read, and where nothing can be read there is nothing to wait for.
        if ($books->keptHere || $books->whyNotRead !== null) {
            return null;
        }

        // A figure of a period that no registry describes is read from invoices or from the ledger.
        $source = MetricRegistry::has($metric) ? MetricRegistry::get($metric)->source : (in_array($metric, ['net_invoiced_sales', 'credit_notes'], true) ? FactSource::INVOICES : FactSource::RESULT_LINES);
        $stands = $this->sources->of([$source], $onlyBook === null ? $books->companyIds() : [$onlyBook])[$source] ?? null;
        $over = CarbonImmutable::parse($days->endDate(), $this->clock->zoneOf($who->company)['zone'])->endOfDay();

        if ($stands !== null && $stands->lastRead?->greaterThan($over) === true && ! in_array($stands->state, [SourceStanding::NEVER, SourceStanding::ARRIVING], true)) {
            return null;
        }

        return Said::of('strategy_guard.waits_for', [
            'source' => Said::of('strategy_guard.sources.'.$source), 'day' => $days->endDate(),
        ]);
    }
}
