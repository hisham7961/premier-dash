<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\KpiService;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * What a cached figure is addressed by.
 *
 * A cache of money is only safe while its key names everything that decided the figure. Two
 * things go wrong otherwise, and they are different sizes: a key that misses the reporting
 * currency serves a stale number, and a key that misses the reader's permissions serves one
 * person's books to another. The second is the reason this suite enumerates rather than samples.
 *
 * Each test changes exactly one thing and requires the key to move. The list is the brief's:
 * reader permissions, company scope, metric definitions, reporting currency, tax presentation,
 * the date range, local settings, and the revision that moves when a sync replaces the rows or
 * corrects a rate.
 */
final class KpiCacheKeyTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    #[Test]
    public function two_readers_with_different_permissions_do_not_share_a_key(): void
    {
        $narrow = $this->userWith([Permissions::SALES_VIEW], [$this->first]);
        $wide = $this->userWith([Permissions::SALES_VIEW, Permissions::FINANCE_VIEW], [$this->first]);

        self::assertNotSame(
            $this->keyFor($this->metricContext($narrow, [$this->first])),
            $this->keyFor($this->metricContext($wide, [$this->first])),
        );
    }

    #[Test]
    public function a_reader_who_loses_a_permission_stops_reaching_the_answer_they_had(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW, Permissions::FINANCE_VIEW], [$this->first]);
        $before = $this->keyFor($this->metricContext($user, [$this->first]));

        $user->permissionOverrides()->detach();
        $fresh = User::query()->findOrFail($user->id);

        self::assertNotSame($before, $this->keyFor($this->metricContext($fresh, [$this->first])));
    }

    #[Test]
    public function the_company_scope_is_part_of_the_key(): void
    {
        $user = $this->userWithEverything([$this->first, $this->second]);

        self::assertNotSame(
            $this->keyFor($this->metricContext($user, [$this->first])),
            $this->keyFor($this->metricContext($user, [$this->first, $this->second])),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function variations(): array
    {
        return [
            'the reporting currency' => [['reportingCurrency' => 'USD']],
            'the tax presentation' => [['includeTax' => true]],
            'the date range' => [['range' => 'other']],
        ];
    }

    #[Test]
    #[DataProvider('variations')]
    public function one_question_asked_differently_is_a_different_key(array $change): void
    {
        $user = $this->userWithEverything([$this->first]);

        self::assertNotSame(
            $this->keyFor($this->metricContext($user, [$this->first])),
            $this->keyFor($this->metricContext($user, [$this->first], $change)),
        );
    }

    #[Test]
    public function a_settings_change_or_a_finished_sync_moves_every_key(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $before = $this->keyFor($this->metricContext($user, [$this->first]));

        // `KpiCacheVersion::bump()` is what a settings change calls, and what the post-sync job
        // calls when a cycle finishes — so new rows and corrected exchange rates both land here.
        KpiCacheVersion::bump();

        self::assertNotSame($before, $this->keyFor($this->metricContext($user, [$this->first])));
    }

    #[Test]
    public function the_metric_definitions_are_named_in_the_key(): void
    {
        $user = $this->userWithEverything([$this->first]);

        self::assertStringContainsString(
            ':m'.MetricRegistry::version().':',
            $this->keyFor($this->metricContext($user, [$this->first])),
            'a release that changes what a metric means must not serve the old meaning as the new',
        );
    }

    #[Test]
    public function the_view_being_asked_for_is_part_of_the_key(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $context = $this->metricContext($user, [$this->first]);

        self::assertNotSame($this->keyFor($context), $this->keyFor($context, 'sales'));
    }

    #[Test]
    public function a_cached_answer_says_when_it_was_computed_not_when_it_was_served(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $context = $this->metricContext($user, [$this->first]);

        $built = $this->remember($context, 'finance');

        $this->travel(45)->seconds();

        $served = $this->remember($context, 'finance', function (): array {
            self::fail('The answer was cached; this must not be recomputed.');
        });

        // The same payload, including the moment it was worked out. A cached figure that
        // claimed "now" would be presenting a 45-second-old number as a fresh measurement.
        self::assertSame($built['generated_at'], $served['generated_at']);
        self::assertNotSame(now()->toIso8601String(), $served['generated_at']);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  (callable(): array<string, mixed>)|null  $callback
     * @return array<string, mixed>
     */
    private function remember(MetricContext $context, string $view, ?callable $callback = null): array
    {
        $kpi = app(KpiService::class);
        $method = new ReflectionMethod(KpiService::class, 'remember');

        return $method->invoke($kpi, $context, $view, $callback ?? fn (): array => $kpi->meta($context));
    }

    /**
     * @param  list<int>  $companyIds
     * @param  array<string, mixed>  $change
     */
    private function metricContext(User $user, array $companyIds, array $change = []): MetricContext
    {
        $range = ($change['range'] ?? null) === 'other'
            ? DateRange::of('2026-01-01', '2026-01-31')
            : DateRange::of('2026-06-01', '2026-06-30');

        return MetricContext::from(
            $this->contextFor($user, $companyIds),
            $range,
            (string) ($change['reportingCurrency'] ?? 'KWD'),
            (bool) ($change['includeTax'] ?? false),
        );
    }

    private function keyFor(MetricContext $context, string $view = 'finance'): string
    {
        $method = new ReflectionMethod(KpiService::class, 'cacheKey');

        return $method->invoke(app(KpiService::class), $context, $view);
    }
}
