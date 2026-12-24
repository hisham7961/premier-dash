<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Jobs\SyncOdooStep;
use Laravel\Horizon\ProvisioningPlan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A reservation must outlive the job holding it.
 *
 * `queue.connections.redis.retry_after` is how long Redis keeps a job reserved before handing
 * the same payload out again. Laravel's own guidance is that it must exceed the longest a job
 * can run; this deployment had it at 90 seconds against a sync supervisor whose timeout is 1860
 * and two sync jobs that declare 1800.
 *
 * What that produced was not a slow sync, it was a false failure: the reservation expired under
 * a step that was still running, Redis re-delivered the same payload, the second delivery came
 * back with `attempts = 2`, and with `tries: 1` on every sync job it was dropped as
 * max-attempts-exceeded. The chain's catch callback then marked the SyncRun `failed` and
 * abandoned its remaining steps — while the work itself ran to completion. Every step of an
 * initial import and most of a nightly reconcile is longer than ninety seconds, so this was the
 * default path, not an edge.
 *
 * A comment would not have held it, because the two numbers live in different files and neither
 * one is obviously about the other.
 */
final class QueueTimeoutTest extends TestCase
{
    #[Test]
    public function retry_after_exceeds_every_supervisor_timeout_and_every_job_timeout(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        self::assertGreaterThan(0, $retryAfter, 'the redis queue declares no retry_after at all');

        $tooLong = [];

        // The merged plan, not `horizon.defaults`: an environment block can raise a timeout as
        // easily as it can lower a process count.
        foreach (ProvisioningPlan::get('master')->parsed as $environment => $supervisors) {
            foreach ($supervisors as $name => $options) {
                if ($options->timeout !== null && (int) $options->timeout >= $retryAfter) {
                    $tooLong[] = "{$environment}.{$name} timeout={$options->timeout}";
                }
            }
        }

        foreach ((array) config('horizon.defaults', []) as $name => $supervisor) {
            if ((int) ($supervisor['timeout'] ?? 0) >= $retryAfter) {
                $tooLong[] = "defaults.{$name} timeout=".(int) $supervisor['timeout'];
            }
        }

        foreach ($this->jobTimeouts() as $class => $timeout) {
            if ($timeout >= $retryAfter) {
                $tooLong[] = "{$class} \$timeout={$timeout}";
            }
        }

        self::assertSame([], $tooLong, implode("\n", [
            "queue.connections.redis.retry_after is {$retryAfter}s, which is not longer than:",
            ...$tooLong,
            '',
            'Redis hands a job out again once its reservation expires, so each of these can be',
            'delivered twice while the first copy is still running — and every sync job sets',
            'tries = 1, so the second delivery is dropped as max-attempts-exceeded and reported',
            'as a failure that did not happen.',
        ]));
    }

    #[Test]
    public function the_guard_reads_a_non_empty_set_of_jobs(): void
    {
        // Without this the test above would pass just as well against a reflector that found
        // no job classes, which is how a structural guard goes quiet without going red.
        $timeouts = $this->jobTimeouts();

        self::assertNotEmpty($timeouts);
        self::assertArrayHasKey(SyncOdooStep::class, $timeouts);
        self::assertGreaterThan(0, $timeouts[SyncOdooStep::class]);
    }

    /**
     * The declared `$timeout` of every job class, by name.
     *
     * @return array<class-string, int>
     */
    private function jobTimeouts(): array
    {
        $timeouts = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Jobs/{,*/}*.php', GLOB_BRACE) ?: [] as $path) {
            $class = 'App\\'.strtr(substr($path, strlen(dirname(__DIR__, 2).'/app/'), -4), '/', '\\');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->hasProperty('timeout')) {
                continue;
            }

            $timeout = $reflection->getProperty('timeout')->getDefaultValue();

            if (is_int($timeout)) {
                $timeouts[$class] = $timeout;
            }
        }

        return $timeouts;
    }
}
