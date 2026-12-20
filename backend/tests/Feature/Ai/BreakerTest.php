<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Control\GatewayProbe;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Gateway\Breaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §24 — the circuit breaker: when Premier stops asking a gateway that has stopped answering.
 *
 * The defect this closes (GW-03) is not that a dead gateway fails. It is that it failed
 * *slowly*, once per caller: every question asked while the proxy was down paid the whole
 * sixty-second read timeout to discover what the previous question had already established,
 * and ten questions held ten workers for ten minutes between them.
 *
 * So the measurement below is not "did it fail" — it always failed — but **was the request
 * sent at all**. `$http->recorded()` answers that, and it is what each test asserts on.
 */
final class BreakerTest extends TestCase
{
    use RefreshDatabase;

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);

        config(['premier.ai.breaker' => [
            'enabled' => true,
            'failures' => 3,
            'cooldown_seconds' => 60,
            'window_seconds' => 120,
        ]]);

        Breaker::reset();
        $this->http = new Factory;
    }

    /**
     * A factory whose every call fails to connect, as a dead gateway does.
     *
     * `failedConnection()` rejects with Guzzle's own `ConnectException`, which is what the
     * client turns into `ConnectionException` — so the request is recorded as attempted, which
     * is the thing these tests measure.
     */
    private function dead(): Factory
    {
        $http = new Factory;
        $http->fake(['127.0.0.1:4000/*' => Factory::failedConnection('Connection refused')]);

        return $http;
    }

    /** A factory that answers normally. */
    private function alive(): Factory
    {
        $http = new Factory;
        $http->fake([
            '127.0.0.1:4000/*' => $http->response([
                'id' => 'chatcmpl-1',
                'model' => 'gpt-4o-mini',
                'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Fine.']]],
                'usage' => ['prompt_tokens' => 4, 'completion_tokens' => 2, 'total_tokens' => 6],
            ], 200),
        ]);

        return $http;
    }

    /** @return array{0: string, 1: int} The failure kind, and how many requests were sent. */
    private function ask(Factory $http): array
    {
        try {
            (new AiChat($http))->complete('gpt-4o-mini', [['role' => 'user', 'content' => 'Hello.']]);

            return ['ok', $http->recorded()->count()];
        } catch (AiGatewayException $e) {
            return [$e->failure, $http->recorded()->count()];
        }
    }

    // ─── it trips, and then it stops sending ───

    #[Test]
    public function the_first_failures_are_each_sent_and_the_one_after_the_threshold_is_not(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            [$failure] = $this->ask($http);
            $this->assertSame(AiFailure::UNREACHABLE, $failure, "call {$i} should have been attempted");
        }

        // The fourth caller is told in microseconds what the first waited a full timeout for,
        // and nothing leaves the machine.
        [$failure, $sent] = $this->ask($this->dead());

        $this->assertSame(AiFailure::CIRCUIT_OPEN, $failure);
        $this->assertSame(0, $sent, 'a request was sent while the breaker was open');
    }

    #[Test]
    public function the_refusal_says_the_request_was_never_sent_in_both_languages(): void
    {
        $said = AiFailure::describe(AiFailure::CIRCUIT_OPEN);

        $this->assertStringContainsString('paused', $said['en']);
        $this->assertStringContainsString('Nothing was sent', $said['en']);
        $this->assertStringContainsString('أُوقفت', $said['ar']);
        $this->assertNotSame($said['en'], AiFailure::describe('something_else')['en']);
    }

    #[Test]
    public function an_open_breaker_reports_how_long_is_left(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $state = Breaker::state();

        $this->assertSame('open', $state['state']);
        $this->assertNotNull($state['opens_in']);
        $this->assertLessThanOrEqual(60, $state['opens_in']);
        $this->assertGreaterThan(0, $state['opens_in']);

        try {
            (new AiChat($this->dead()))->complete('gpt-4o-mini', [['role' => 'user', 'content' => 'Hello.']]);
            $this->fail('the breaker should have refused the call');
        } catch (AiGatewayException $e) {
            // The wait is carried on the exception, so a caller can say how long rather than
            // "try again later" — the one piece of advice that tells the reader nothing.
            $this->assertNotNull($e->retryAfter);
            $this->assertGreaterThan(0, $e->retryAfter);
        }
    }

    // ─── what counts, and what does not ───

    #[Test]
    public function a_rate_limit_never_trips_it_however_many_arrive(): void
    {
        $http = new Factory;
        $http->fake([
            '127.0.0.1:4000/*' => $http->response(['error' => ['message' => 'Rate limit reached']], 429),
        ]);

        for ($i = 1; $i <= 6; $i++) {
            [$failure] = $this->ask($http);
            $this->assertSame(AiFailure::RATE_LIMITED, $failure);
        }

        // A gateway answering 429 is answering. Pausing every caller for a minute over a limit
        // that `retry-after` already measures would be an outage of our own making.
        $this->assertSame('closed', Breaker::state()['state']);
    }

    #[Test]
    public function a_question_the_gateway_answered_clears_the_run(): void
    {
        $dead = $this->dead();
        $this->ask($dead);
        $this->ask($dead);
        $this->assertSame(2, Breaker::state()['failures']);

        // A 404 is proof the gateway is up: it read the request and said no such model.
        $missing = new Factory;
        $missing->fake(['127.0.0.1:4000/*' => $missing->response(['error' => ['message' => 'not found']], 404)]);
        [$failure] = $this->ask($missing);

        $this->assertSame(AiFailure::MODEL_NOT_FOUND, $failure);
        $this->assertSame(0, Breaker::state()['failures'], 'an answered request should end the run of silence');

        // So the next two failures are the first two again, not the third and the trip.
        $this->ask($dead);
        [$failure] = $this->ask($dead);
        $this->assertSame(AiFailure::UNREACHABLE, $failure);
    }

    #[Test]
    public function a_successful_answer_closes_it(): void
    {
        $dead = $this->dead();
        $this->ask($dead);
        $this->ask($dead);

        [$failure] = $this->ask($this->alive());

        $this->assertSame('ok', $failure);
        $this->assertSame('closed', Breaker::state()['state']);
        $this->assertSame(0, Breaker::state()['failures']);
    }

    // ─── half-open: one trial, and no second run of slow failures ───

    #[Test]
    public function the_first_call_after_the_cooldown_is_let_through(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $this->assertSame(AiFailure::CIRCUIT_OPEN, $this->ask($this->dead())[0]);

        $this->travel(61)->seconds();

        // The trial. It is sent — that is the whole point of half-open — and when the gateway
        // answers, service resumes with no further waiting.
        $alive = $this->alive();
        [$failure, $sent] = $this->ask($alive);

        $this->assertSame('ok', $failure);
        $this->assertSame(1, $sent);
        $this->assertSame('closed', Breaker::state()['state']);
    }

    #[Test]
    public function a_trial_that_fails_trips_it_again_at_once(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $this->travel(61)->seconds();

        // One trial, still dead.
        [$failure, $sent] = $this->ask($this->dead());
        $this->assertSame(AiFailure::UNREACHABLE, $failure);
        $this->assertSame(1, $sent);

        // And the pause returns immediately rather than buying the dead gateway another run of
        // three full timeouts. This is what the counter being armed one short is for.
        [$failure, $sent] = $this->ask($this->dead());
        $this->assertSame(AiFailure::CIRCUIT_OPEN, $failure);
        $this->assertSame(0, $sent);
    }

    // ─── the things it must not touch ───

    #[Test]
    public function it_is_bound_to_the_configuration_it_tripped_against(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $this->assertSame(AiFailure::CIRCUIT_OPEN, $this->ask($this->dead())[0]);

        // A different gateway. The pause the old one earned is not evidence about this one,
        // exactly as a passed health check is not.
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4100');
        AiSettings::put(AiSettings::KEY, 'sk-premier-other-key-5678', true);

        $this->assertSame('closed', Breaker::state()['state']);
    }

    #[Test]
    public function being_switched_off_leaves_every_call_to_the_timeouts(): void
    {
        config(['premier.ai.breaker.enabled' => false]);

        $http = $this->dead();

        for ($i = 1; $i <= 6; $i++) {
            [$failure] = $this->ask($http);
            $this->assertSame(AiFailure::UNREACHABLE, $failure);
        }

        $this->assertSame(6, $http->recorded()->count());
        $this->assertSame('off', Breaker::state()['state']);
        $this->assertNull(Breaker::opensIn());
    }

    #[Test]
    public function an_unconfigured_gateway_still_says_so_rather_than_reporting_a_pause(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        AiSettings::put(AiSettings::ENABLED, false);

        // The configuration checks come first on purpose: "switched off" is a thing the owner
        // can act on, and "paused" would send them looking for an outage that is not there.
        $this->assertSame(AiFailure::DISABLED, $this->ask($this->dead())[0]);
    }

    #[Test]
    public function a_health_check_is_never_refused_and_clears_the_pause(): void
    {
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $this->assertSame('open', Breaker::state()['state']);

        $probe = new Factory;
        $probe->fake(['127.0.0.1:4000/*' => $probe->response(['status' => 'healthy'], 200, ['x-litellm-version' => '1.0.0'])]);

        $answer = (new GatewayProbe($probe))->health();

        $this->assertTrue($answer['ok']);
        $this->assertSame(1, $probe->recorded()->count(), 'the health check must not be held back by the breaker');
        $this->assertSame('closed', Breaker::state()['state']);
    }

    #[Test]
    public function the_dashboard_never_consults_it(): void
    {
        // The breaker lives entirely in the cache, under keys bound to the gateway's
        // fingerprint. Nothing else reads them, and a cold cache is a closed breaker — which
        // is the behaviour the application had before any of this existed.
        $http = $this->dead();

        for ($i = 1; $i <= 3; $i++) {
            $this->ask($http);
        }

        $this->assertNotNull(Cache::get('ai_breaker:'.AiGateway::fingerprint().':until'));

        Cache::flush();

        $this->assertSame('closed', Breaker::state()['state']);
        $this->assertSame('ok', $this->ask($this->alive())[0]);
    }

    #[Test]
    public function the_dials_are_clamped_so_a_mistyped_setting_cannot_disable_it(): void
    {
        config(['premier.ai.breaker' => ['enabled' => true, 'failures' => 0, 'cooldown_seconds' => 0, 'window_seconds' => 1]]);

        $this->assertSame(2, Breaker::threshold());
        $this->assertSame(5, Breaker::cooldown());
        // Never shorter than the cooldown, or the armed counter would expire before the trial.
        $this->assertGreaterThanOrEqual(Breaker::cooldown(), Breaker::window());

        config(['premier.ai.breaker' => ['enabled' => true, 'failures' => 9999, 'cooldown_seconds' => 999999, 'window_seconds' => 999999]]);

        $this->assertSame(50, Breaker::threshold());
        $this->assertSame(3600, Breaker::cooldown());
        $this->assertSame(3600, Breaker::window());
    }
}
