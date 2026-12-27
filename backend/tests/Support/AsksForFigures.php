<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\ReadAsFarAsItTells;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\LegalEntity;
use App\Models\User;

/** One question to the engine about companies of {@see EnterpriseWorld}, as a page of the center asks it. */
trait AsksForFigures
{
    /**
     * @param  list<string>  $metrics
     * @param  LegalEntity|list<LegalEntity>|null  $of  none is every company the reader holds
     * @param  array<string, mixed>  $more  grouping, grain and the like
     */
    private function told(array $metrics, LegalEntity|array|null $of = null, array $more = [], string $from = '2026-05-01', string $to = '2026-05-31', string $in = 'KWD', ?User $reader = null): QueryResult
    {
        $reader ??= $this->insider;
        $ask = static function () use ($metrics, $more, $from, $to, $in, $reader): QueryResult {
            $days = DateRange::of($from, $to, 'custom');

            return app(QueryEngine::class)->run(AnalyticsQuery::fromArray(['metrics' => $metrics, ...$more], $reader, $days), MetricContext::from(app(CompanyContext::class), $days, $in));
        };
        $this->actingAs($reader);

        if ($of === null) {
            app(CompanyContext::class)->resolve($reader, $reader->companies()->pluck('companies.id')->all());

            return $ask();
        }

        return app(LegalEntityContext::class)->runOverThese($reader, array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of]), $ask);
    }

    /** Every source was read whole since this day, as the runs will say it: what it tells nothing of did not happen. */
    private function everythingIsReadSince(string $day): void
    {
        $this->app->bind(SaysHowFarItIsRead::class, static fn (): SaysHowFarItIsRead => new readonly class($day) implements SaysHowFarItIsRead
        {
            public function __construct(private string $day) {}

            public function ahead(array $companies, array $datasets): void {}

            public function of(array $companies, string $dataset): array
            {
                return array_map(fn (Reach $one): Reach => new Reach($one->company, $one->source, $one->name, $this->day, now()->toDateString()), (new ReadAsFarAsItTells)->of($companies, $dataset));
            }
        });
    }

    /** One figure alone. */
    private function figure(string $metric, LegalEntity|array|null $of = null, mixed ...$more): Metric
    {
        return $this->told([$metric], $of, ...$more)->totals[$metric];
    }

    /** What a figure comes to, as a page would write it: its digits and its state, or why there is none. */
    private function said(string $metric, LegalEntity|array|null $of = null, mixed ...$more): string
    {
        return self::inShort($this->figure($metric, $of, ...$more));
    }

    private static function inShort(Metric $figure): string
    {
        $told = json_decode(json_encode($figure, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        if (! $figure->isAvailable()) {
            return 'none: '.($told['reason'] ?? '');
        }

        return $told['state'] === 'ok' ? (string) $told['value'] : $told['state'].' '.$told['value'];
    }
}
