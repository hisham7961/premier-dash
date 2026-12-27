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
        [$asked, $left] = [[], self::MOST];

        foreach ($made->figures as $one) {
            if (ToldSources::find((MetricRegistry::all()[$one['figure']] ?? null)->source ?? '') === null || $one['with_tax']) {
                continue;
            }

            if ($one['result'] !== null) {
                $left-- > 0 && $this->keep($made, $one['companies'][0], $one['figure'], [$one['from'], $one['to'], $one['currency']], $one['result']->toKept(), $one['result']->decimal(), $one['spoke'], $one['seen_to']);

                continue;
            }

            // The file told what several companies come to together. What each of them comes to is worked out now, and says so.
            foreach ($one['companies'] as $company) {
                $asked[implode('|', [$company, $one['from'], $one['to'], $one['currency']])][$one['figure']] = $one['figure'];
            }
        }

        foreach ($asked as $of => $figures) {
            [$company, $from, $to, $currency] = explode('|', (string) $of);

            foreach (array_chunk(array_slice(array_values($figures), 0, max(0, $left)), 12) as $some) {
                $left -= count($some);
                $rests = array_map(fn (string $figure): array => $this->believed->of((int) $company, $figure, $from, $to), array_combine($some, $some));

                foreach ($this->figures->of((int) $company, $some, $from, $to, $currency) as $figure => $result) {
                    $this->keep($made, (int) $company, $figure, [$from, $to, $currency], [...$result->toKept(), Restated::AFTER => true], $result->decimal(), $rests[$figure]['spoke'], $rests[$figure]['seen_to']);
                }
            }
        }
    }

    /**
     * What the file told of a company itself is never replaced by what was worked out later.
     *
     * @param  array{0: string, 1: string, 2: string}  $of  the first day, the last and the currency
     * @param  array<string, mixed>  $told
     * @param  list<array<string, mixed>>  $spoke
     * @param  array<string, int>  $seenTo
     */
    private function keep(AReportWasMade $made, int $company, string $figure, array $of, array $told, ?string $value, array $spoke, array $seenTo): void
    {
        $is = ['report_export_id' => $made->report->id, 'legal_entity_id' => $company, 'figure' => $figure, 'from_day' => $of[0], 'to_day' => $of[1], 'currency' => $of[2]];

        if (isset($told[Restated::AFTER]) && FabricToldFigure::query()->where($is)->exists()) {
            return;
        }

        FabricToldFigure::query()->updateOrCreate($is, [
            'figure_version' => Dictionary::versionOf(MetricRegistry::all()[$figure]), 'value' => $value, 'told' => $told, 'spoke' => $spoke, 'seen_to' => $seenTo, 'made_at' => $made->report->completed_at ?? now(),
        ]);
    }
}
