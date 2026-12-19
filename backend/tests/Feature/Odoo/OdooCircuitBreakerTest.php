<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Exceptions\CircuitOpenException;
use Carbon\CarbonImmutable;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Odoo circuit breaker, behaviour by behaviour.
 *
 * The whole suite touched the breaker in exactly one place, which asserted its state string and
 * nothing else — so the threshold, the refusal, the cooldown expiring into a single half-open
 * probe, closing on a successful probe and the doubling back-off were all unheld. Nothing is
 * wrong today; these pass on the baseline, which is the point. They are here so that a
 * regression in the RECOVERY path cannot go unnoticed: a breaker that trips and never half-opens
 * stops the mirror for that account for good, and the freshness banner would attribute that to a
 * stale mirror rather than to a circuit that never reopened.
 *
 * `CarbonImmutable::setTestNow()` is cleared in tearDown rather than per test: a case that fails
 * mid-way would otherwise leave the clock frozen for every test after it.
 */
final class OdooCircuitBreakerTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function breaker(string $key = 'probe'): CircuitBreaker
    {
        return new CircuitBreaker(new Repository(new ArrayStore), $key, 5, 60, 900);
    }

    #[Test]
    public function the_threshold_is_a_threshold(): void
    {
        $b = $this->breaker('t1');

        for ($i = 0; $i < 4; $i++) {
            $b->recordFailure();
        }

        self::assertSame('closed', $b->state(), '4 of 5 failures must not trip it');
        $b->assertClosed();

        $b->recordFailure();
        self::assertSame('open', $b->state(), 'the fifth failure trips it');
    }

    #[Test]
    public function an_open_circuit_refuses_the_call_and_says_how_long(): void
    {
        $b = $this->breaker('t2');

        for ($i = 0; $i < 5; $i++) {
            $b->recordFailure();
        }

        try {
            $b->assertClosed();
            self::fail('an open circuit must refuse');
        } catch (CircuitOpenException $e) {
            self::assertArrayHasKey('retry_after_seconds', $e->context);
            self::assertGreaterThan(0, $e->context['retry_after_seconds']);
        }
    }

    #[Test]
    public function the_cooldown_ends_in_a_single_half_open_probe(): void
    {
        $b = $this->breaker('t3');

        for ($i = 0; $i < 5; $i++) {
            $b->recordFailure();
        }

        self::assertSame('open', $b->state());

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
        self::assertSame('half_open', $b->state(), 'the cooldown expiring must yield a probe');
        $b->assertClosed(); // half_open does not refuse
        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function a_probe_that_succeeds_closes_the_circuit_and_clears_the_count(): void
    {
        $b = $this->breaker('t4');

        for ($i = 0; $i < 5; $i++) {
            $b->recordFailure();
        }

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
        self::assertSame('half_open', $b->state());

        $b->recordSuccess();

        self::assertSame('closed', $b->state());
        self::assertSame(0, $b->failures());
        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function a_probe_that_fails_reopens_at_once_and_waits_longer(): void
    {
        $b = $this->breaker('t5');

        for ($i = 0; $i < 5; $i++) {
            $b->recordFailure();
        }

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
        self::assertSame('half_open', $b->state());

        $b->recordFailure(); // one failure in half_open re-opens
        self::assertSame('open', $b->state());

        // The cooldown has doubled: 61s after the first trip is not enough now.
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(61));
        self::assertSame('open', $b->state(), 'the second cooldown must be longer than the first');

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(60));
        self::assertSame('half_open', $b->state(), '120s after the second trip it probes again');
        CarbonImmutable::setTestNow();
    }
}
