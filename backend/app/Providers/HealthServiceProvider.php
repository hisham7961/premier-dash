<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * What `GET /up` is allowed to mean.
 *
 * `bootstrap/app.php` registers Laravel's health route at `/up`, and out of the box that route
 * answers 200 whenever the framework boots. Nothing else. The nginx container's healthcheck
 * probes it, `docs/RUNBOOK.md` names it as the first post-rollback check and `DEPLOYMENT.md`
 * calls it the "is it up" signal — so a green `/up` was being read as "the platform is
 * working" while it only ever proved that PHP parsed.
 *
 * The two failures that actually take the dashboard down are Postgres unreachable and Redis
 * unreachable: the first empties every figure on every screen, the second takes the sessions,
 * the cache and the queue with it. Neither moved `/up` off 200.
 *
 * Laravel dispatches `DiagnosingHealth` from inside that route for exactly this purpose: a
 * listener that throws turns the 200 into a failure. This one asks the two questions a
 * deployment can answer in a few milliseconds and no more — it opens the database connection
 * and runs `select 1`, and it pings Redis.
 *
 * ## Why it answers 503 and says almost nothing
 *
 * `ServiceUnavailableHttpException` so the response carries 503 rather than 500: 503 is what a
 * load balancer, an uptime monitor and an operator all read as "this instance is not ready",
 * and Docker's healthcheck reads the exit status of `wget` either way.
 *
 * The message names which dependency failed and the exception class, and nothing else — no
 * host, no credential, no SQL, no trace. `/up` is unauthenticated: it is reachable by anyone
 * who can reach the site, so it is the last place to describe the inside of the stack. The
 * detail goes to the log, where `SECURITY.md` §4 expects it.
 *
 * ## What it deliberately does not check
 *
 * Not Odoo, not the model gateway, not Horizon. All three are allowed to be down while the
 * dashboard is up and honest about them — an unreachable Odoo shows `failing` freshness per
 * model, an unreachable gateway makes the AI unavailable and changes nothing else. A health
 * endpoint that went red for them would turn a degraded platform into a stopped one, and on
 * the nginx healthcheck that means a restart loop. Horizon is checked where it runs, by the
 * `worker` container's own healthcheck in `infrastructure/docker-compose.prod.yml`.
 */
final class HealthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(DiagnosingHealth::class, function (): void {
            $failures = self::probe();

            if ($failures !== []) {
                throw new ServiceUnavailableHttpException(
                    null,
                    'A dependency this server needs is unavailable: '.implode('; ', $failures).'.',
                );
            }
        });
    }

    /**
     * The dependencies without which no screen in this platform can be right.
     *
     * Shared with `premier:health`, which is the same probe for a container that serves no
     * HTTP — the `php` and `scheduler` roles run this rather than asking nginx.
     *
     * @return list<string> one short phrase per failed dependency, empty when all are reachable
     */
    public static function probe(): array
    {
        $failures = [];

        try {
            // getPdo() alone establishes the connection; the select proves the server will
            // answer on it. A connection handed back from the pool after the server went away
            // satisfies the first and not the second.
            DB::connection()->getPdo();
            DB::connection()->select('select 1');
        } catch (Throwable $e) {
            $failures[] = 'database ('.class_basename($e).')';
        }

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $failures[] = 'redis ('.class_basename($e).')';
        }

        return $failures;
    }
}
