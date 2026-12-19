<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use Illuminate\Console\Command;

/**
 * Writes the metric catalogue that answers the API while the interfaces are photographed.
 *
 * `tools/screens/fixtures/analytics-metrics.json` was captured from a running server with curl,
 * and a captured payload goes quietly stale: it sat at 43 metrics while the registry held 48,
 * and three money figures kept the labels they had before the two financial engines were made
 * to name their basis. Two mobile assertions were green against that snapshot while the
 * application itself said something else.
 *
 * Deriving it from the registry removes the server, the demo dataset and the token from the
 * loop, so regenerating it is one command rather than an afternoon. `ScreenFixtureDriftTest`
 * fails if the committed copy and the registry disagree by so much as a label.
 */
class GenerateMetricsFixture extends Command
{
    protected $signature = 'premier:metrics-fixture';

    protected $description = 'Print the metric catalogue fixture used by the screenshot runner';

    public function handle(): int
    {
        $metrics = MetricRegistry::all();

        $groups = [];

        foreach ($metrics as $metric) {
            $groups[$metric->group][] = $metric->id;
        }

        // The same body AnalyticsController::metrics() returns, for a reader who may see every
        // figure. The fixture is a catalogue, not an answer: it holds no business figures at all.
        $this->output->writeln((string) json_encode([
            'data' => array_values(array_map(
                static fn ($metric): array => $metric->jsonSerialize(),
                $metrics,
            )),
            'meta' => [
                'groups' => $groups,
                'aggregations' => Aggregation::all(),
                'value_types' => ValueType::all(),
                'total' => count($metrics),
                'of' => count($metrics),
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
