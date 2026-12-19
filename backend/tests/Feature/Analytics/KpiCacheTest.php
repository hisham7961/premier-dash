<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\KpiService;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * One expiry, one computation.
 *
 * Every client polls on the same interval and every cached view expires on the same TTL, so
 * the miss arrives for all of them at once. Without a lock each of those requests recomputes
 * the whole view, and the dashboard's cold cost — around 230 ms and fifty queries against
 * the demo database — is paid once per concurrent reader instead of once.
 *
 * These tests hold the build lock themselves to stand in for the request that is already
 * computing, and set the wait to zero so the waiting behaviour is observed without the test
 * actually sitting out the production wait.
 */
final class KpiCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // KpiService resolves the active Odoo connection for its freshness line.
        $this->seedCompanies();

        config(['premier.kpi_build_wait_seconds' => 0]);
    }

    #[Test]
    public function a_cached_view_is_served_without_building_again(): void
    {
        $this->build('finance', fn (): array => ['figure' => 'cached']);

        $again = $this->build('finance', function (): array {
            self::fail('A cached view must not be rebuilt.');
        });

        self::assertSame(['figure' => 'cached'], $again);
    }

    #[Test]
    public function a_build_releases_its_lock_so_the_next_expiry_can_be_served(): void
    {
        self::assertInstanceOf(LockProvider::class, Cache::getStore());

        $this->build('sales', fn (): array => ['figure' => 'one']);

        $lock = Cache::lock($this->keyFor('sales').':build', 5);

        self::assertTrue($lock->get(), 'The build did not release its lock.');

        $lock->release();
    }

    #[Test]
    public function a_reader_that_gave_up_waiting_serves_the_value_the_builder_left(): void
    {
        // The request ahead of this one holds the lock and has just written its answer.
        $held = Cache::lock($this->keyFor('dashboard').':build', 30);
        self::assertTrue($held->get());
        Cache::put($this->keyFor('dashboard'), ['figure' => 'built by the other request'], 60);

        $served = $this->build('dashboard', function (): array {
            self::fail('The answer was already there; recomputing it is the waste being avoided.');
        });

        self::assertSame(['figure' => 'built by the other request'], $served);

        $held->release();
    }

    #[Test]
    public function a_reader_is_answered_even_when_the_builder_never_finishes(): void
    {
        // A holder that died, or one still working past the wait. Nothing was written, so
        // this request has to answer for itself rather than fail or hang.
        $held = Cache::lock($this->keyFor('inventory').':build', 30);
        self::assertTrue($held->get());

        $served = $this->build('inventory', fn (): array => ['figure' => 'computed locally']);

        self::assertSame(['figure' => 'computed locally'], $served);

        $held->release();
    }

    /**
     * @param  callable(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function build(string $view, callable $callback): array
    {
        $method = new ReflectionMethod(KpiService::class, 'build');

        return $method->invoke(app(KpiService::class), $this->keyFor($view), 60, $callback);
    }

    private function keyFor(string $view): string
    {
        return 'kpi:test:'.$view;
    }
}
