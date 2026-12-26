<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Reporting\AReportWasMade;
use App\Models\FabricToldFigure;

/** What each figure of a report came to when it was made, company by company, with the version of its rule and who was believed. */
final readonly class KeepsWhatWasReported
{
    private const int MOST = 200;

    public function __construct(private FigureNow $figures, private WhoWasBelieved $believed) {}

    public function handle(AReportWasMade $made): void
    {
        $asked = [];

        foreach ($made->figures as $one) {
            if (ToldSources::find((MetricRegistry::all()[$one['figure']] ?? null)->source ?? '') === null || $one['with_tax']) {
                continue;
            }

            foreach ($one['companies'] as $company) {
                $asked[implode('|', [$company, $one['from'], $one['to'], $one['currency']])][$one['figure']] = $one['figure'];
            }
        }

        $left = self::MOST;

        foreach ($asked as $of => $figures) {
            [$company, $from, $to, $currency] = explode('|', (string) $of);

            foreach (array_chunk(array_slice(array_values($figures), 0, max(0, $left)), 12) as $some) {
                $left -= count($some);

                foreach ($this->figures->of((int) $company, $some, $from, $to, $currency) as $figure => $result) {
                    FabricToldFigure::query()->updateOrCreate(
                        ['report_export_id' => $made->report->id, 'legal_entity_id' => (int) $company, 'figure' => $figure, 'from_day' => $from, 'to_day' => $to, 'currency' => $currency],
                        [
                            'figure_version' => Dictionary::versionOf(MetricRegistry::all()[$figure]), 'value' => $result->decimal(), 'told' => $result->toKept(),
                            'spoke' => $this->believed->of((int) $company, $figure, $from, $to), 'seen_to' => $this->believed->seenTo((int) $company, $figure), 'made_at' => $made->report->completed_at ?? now(),
                        ],
                    );
                }
            }
        }
    }
}
