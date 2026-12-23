<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The analytics engine, asked about exactly the books somebody has already settled on.
 *
 * What the centre states of the books is the registered figure over the registered record set. One amount
 * here and the same amount in a report are then one sum, and not two that have to agree.
 *
 * It is asked on nobody's behalf, so the answer does not change with whoever is looking and a company they
 * have put out of view is not dropped from it in silence. Which companies stand behind an entity is for
 * `EntityBooks` to say, and what a reader may be shown of the figure is for whoever shows it to them.
 */
final readonly class RecordSets
{
    public function __construct(private CompanyContext $companies) {}

    /**
     * The rows of one of the engine's sources: each under the alias `f`, and its document under `h`.
     *
     * @param  list<int>  $companies
     */
    public function rows(string $source, array $companies, string $from, string $to): Builder
    {
        $rows = $this->ask($companies, $from, $to, static fn (MetricContext $over): Builder => FactSource::query($source, $over));

        // The engine turns a period round that was given back to front. Nothing happened in one here.
        return $from <= $to ? $rows : $rows->whereRaw('false');
    }

    /** How a registered figure adds up the rows of its source, as SQL. */
    public static function sum(string $metric): string
    {
        return MetricRegistry::get($metric)->expression;
    }

    /**
     * @template T
     *
     * @param  list<int>  $companies
     * @param  callable(MetricContext): T  $question
     * @return T
     */
    public function ask(array $companies, CarbonImmutable|string $from, CarbonImmutable|string $to, callable $question, ?string $currency = null): mixed
    {
        return $this->companies->runOver($companies, fn (): mixed => $question(
            MetricContext::from($this->companies, DateRange::of($from, $to), $currency),
        ));
    }
}
