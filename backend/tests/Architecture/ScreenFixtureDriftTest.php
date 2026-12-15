<?php

declare(strict_types=1);

namespace Tests\Architecture;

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
}
