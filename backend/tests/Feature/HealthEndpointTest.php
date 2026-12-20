<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\HealthServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RedisException;
use Tests\TestCase;

/**
 * `GET /up` has to be able to go red.
 *
 * Before this, it could not. Laravel's health route answers 200 whenever the framework boots,
 * and nothing in this application listened to the `DiagnosingHealth` event it dispatches — so
 * the endpoint that `docs/RUNBOOK.md` names as the first post-rollback check, that
 * `DEPLOYMENT.md` calls the "is it up" signal, and that the nginx container probes every
 * thirty seconds, returned 200 with Postgres unreachable and Redis unreachable alike.
 *
 * These cases assert the three things the deployment surface rests on: that a healthy stack
 * answers 200, and that each of the two dependencies failing on its own answers 503. Both
 * failure cases return 200 on a tree without `HealthServiceProvider`.
 */
final class HealthEndpointTest extends TestCase
{
    #[Test]
    public function up_answers_200_when_the_database_and_redis_both_answer(): void
    {
        // Not vacuous: the probe really does run against the live test dependencies here, and
        // this is the case that would catch a listener that threw on a working stack.
        self::assertSame([], HealthServiceProvider::probe());

        $this->get('/up')->assertOk();
    }

    #[Test]
    public function up_answers_503_when_the_database_cannot_be_reached(): void
    {
        DB::shouldReceive('connection')
            ->andThrow(new PDOException('SQLSTATE[08006] could not connect to server'));

        $this->get('/up')->assertStatus(503);
    }

    #[Test]
    public function up_answers_503_when_redis_cannot_be_reached(): void
    {
        Redis::shouldReceive('connection')
            ->andThrow(new RedisException('Connection refused'));

        $this->get('/up')->assertStatus(503);
    }

    #[Test]
    public function the_failure_does_not_describe_the_inside_of_the_stack(): void
    {
        // `/up` is unauthenticated. The message names the dependency and the exception class
        // so an operator reading `docker inspect` learns which half is down; it must not carry
        // the host, the credential or the driver's own sentence, any of which would be read by
        // whoever can reach the site.
        DB::shouldReceive('connection')
            ->andThrow(new PDOException('SQLSTATE[08006] could not connect to server: '
                .'host=db.internal user=premier password=hunter2'));

        $body = $this->get('/up')->assertStatus(503)->getContent();

        self::assertIsString($body);
        self::assertStringNotContainsString('db.internal', $body);
        self::assertStringNotContainsString('hunter2', $body);
        self::assertStringNotContainsString('SQLSTATE', $body);
    }

    #[Test]
    public function the_artisan_probe_agrees_with_the_endpoint(): void
    {
        // The `php` and `scheduler` containers serve no port, so their Docker healthcheck runs
        // `premier:health` instead of asking nginx. Same probe, same verdict.
        $this->artisan('premier:health')->assertSuccessful();

        DB::shouldReceive('connection')
            ->andThrow(new PDOException('SQLSTATE[08006] could not connect to server'));

        $this->artisan('premier:health')->assertFailed();
    }
}
