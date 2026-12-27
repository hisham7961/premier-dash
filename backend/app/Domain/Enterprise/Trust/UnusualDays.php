<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Trust\Drifts;
use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\ResultRow;
use App\Models\FabricDrift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Days on which a source told far more or far less than it usually does, found by the statistic the insights use. */
final readonly class UnusualDays
{
    /** By dataset: how many there were, and what they came to. */
    private const array FIGURES = [
        'orders' => ['store_orders_placed', 'store_sales'], 'charges' => ['payments_taken', 'captured'], 'refunds' => ['payment_refunds', 'payments_refunded'],
        'parcels' => ['parcels_sent', null], 'ad_days' => ['ad_impressions', 'ad_spend'], 'movements' => [null, 'received'],
    ];

    private const int MEASURED_OVER = 70;

    /** An older day is no news. */
    private const int NEW_WITHIN = 7;

    public function __construct(private FigureNow $figures, private AnomalyDetector $detector, private Drifts $drifts) {}

    public function look(int $company): void
    {
        $telling = DB::table('connect_streams as r')->join('connect_sources as s', 's.id', '=', 'r.connect_source_id')->where('r.legal_entity_id', $company)->where('r.is_on', true)->where('s.state', 'given')
            ->whereIn('r.dataset', array_keys(self::FIGURES))->orderBy('r.id')->get(['r.connect_source_id', 'r.dataset', 's.currency', 's.zone']);

        foreach ($telling as $one) {
            $today = CarbonImmutable::now((string) $one->zone);
            $figures = array_filter(self::FIGURES[$one->dataset]);
            $rows = $this->figures->run($company, ['metrics' => array_values($figures), 'grain' => 'day', 'filters' => ['source' => [(string) $one->connect_source_id]], 'limit' => 200], $today->subDays(self::MEASURED_OVER)->toDateString(), $today->subDay()->toDateString(), (string) ($one->currency ?? 'KWD'))->rows;

            foreach ($figures as $at => $figure) {
                $this->judge($company, (int) $one->connect_source_id, $one->dataset, $at === 0 ? FabricDrift::COUNT : FabricDrift::AMOUNT, $rows, $figure, $today->subDays(self::NEW_WITHIN)->toDateString());
            }
        }
    }

    /** @param  list<ResultRow>  $rows */
    private function judge(int $company, int $source, string $dataset, string $kind, array $rows, string $figure, string $since): void
    {
        $days = [];

        foreach ($rows as $row) {
            $value = $row->metrics[$figure]->isAvailable() ? $row->metrics[$figure]->decimal() : null;
            $value === null || $days[substr((string) $row->bucket, 0, 10)] = $value;
        }

        ksort($days);
        // Before it told anything there was no usual.
        $first = array_find_key($days, static fn (string $value): bool => bccomp($value, '0', 6) !== 0);
        $days = array_filter($days, static fn (string $day): bool => $first !== null && $day >= $first, ARRAY_FILTER_USE_KEY);
        $unusual = array_column(array_map(static fn (Anomaly $one): array => [substr($one->bucket, 0, 10), $one], $this->detector->scan(Series::of($days), 'day')), 1, 0);

        foreach ($unusual as $day => $one) {
            $day >= $since && $this->drifts->unusual($company, $source, $dataset, $kind, (string) $day, (string) $one->expected, (string) $one->observed);
        }

        // What came in since may have made an ordinary day of it.
        foreach (FabricDrift::query()->where('connect_source_id', $source)->where('dataset', $dataset)->where('kind', $kind)->where('state', FabricDrift::OPEN)->where('from_day', '>=', $since)->get() as $before) {
            isset($days[$before->from_day->toDateString()]) && ! isset($unusual[$before->from_day->toDateString()]) && $this->drifts->mend($before, CarbonImmutable::now());
        }
    }
}
