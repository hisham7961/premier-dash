<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Intelligence\MetricRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The screenshot fixtures are captured responses, and captured responses go stale.
 *
 * `tools/screens/fixtures/` answers the API while the real interfaces are photographed for
 * the visual record, and the mobile widget tests read the same files. Nothing regenerated or
 * checked them, so they drifted: the metric catalogue was captured at 43 metrics and the
 * registry had grown to 48, and three money figures were still labelled as they had been
 * before the two engines were made to name their basis. Two mobile assertions were green
 * against that snapshot while the application itself said something else — which is the
 * failure this test exists to prevent, because a screenshot of a stale label is worse than
 * no screenshot at all.
 *
 * Regenerate with the command in `tools/screens/README.md` when the registry changes.
 */
final class ScreenFixtureDriftTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../../../tools/screens/fixtures/analytics-metrics.json';

    #[Test]
    public function the_captured_metric_catalogue_is_the_catalogue_the_registry_serves(): void
    {
        self::assertFileExists(self::FIXTURE);

        /** @var array{data: list<array<string, mixed>>, meta: array<string, mixed>} $fixture */
        $fixture = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);

        $live = array_map(
            static fn ($metric): array => $metric->jsonSerialize(),
            array_values(MetricRegistry::all()),
        );

        $liveIds = array_column($live, 'id');
        $capturedIds = array_column($fixture['data'], 'id');

        self::assertSame(
            $liveIds,
            $capturedIds,
            'The captured catalogue holds different metrics, in a different order, from the registry.',
        );

        // Not only the ids: a label, a tax basis or an aggregation that has moved changes what
        // the photographed screen says, and that is the whole point of photographing it.
        self::assertSame($live, $fixture['data']);

        self::assertSame(count($liveIds), $fixture['meta']['total'] ?? null);
    }

    /**
     * The captured KPI dictionary is the dictionary the service publishes.
     *
     * The same guarantee for the other captured catalogue, and it was missing. `definitions.json`
     * is the recorded response of `/kpis/definitions`, and nothing kept it in step with
     * `KpiDefinitions`: four entries had been renamed in the source — `Cost of sales` to `Cost of
     * sales (books)` and three like it — and the fixture still carried the old names, so every
     * photographed card showed a title the application had stopped using. The web suite reads this
     * file to check that every key a card asks about resolves to a published derivation, so a
     * fixture that lags the dictionary also answers that question wrongly in both directions.
     */
    #[Test]
    public function the_captured_kpi_dictionary_is_the_dictionary_the_service_publishes(): void
    {
        $path = __DIR__.'/../../../tools/screens/fixtures/definitions.json';

        self::assertFileExists($path);

        /** @var array{data: array<string, array<string, mixed>>, meta: array<string, mixed>} $fixture */
        $fixture = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $live = KpiDefinitions::all();

        self::assertSame(
            array_keys($live),
            array_keys($fixture['data']),
            'The captured dictionary holds different figures, in a different order, from KpiDefinitions.',
        );

        self::assertSame($live, $fixture['data']);
        self::assertSame(count($live), $fixture['meta']['count'] ?? null);
    }
}
