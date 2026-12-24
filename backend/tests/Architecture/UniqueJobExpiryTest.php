<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Jobs\RunPostSyncPasses;
use App\Jobs\SendPushNotification;
use App\Jobs\SyncOdooStep;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A unique job's lock must expire.
 *
 * `ShouldBeUnique` without `uniqueFor()` is not "unique for a while", it is unique for ever:
 * `Illuminate\Bus\UniqueLock::acquire()` resolves the duration to 0, and
 * `Illuminate\Cache\RedisLock::acquire()` takes its `setnx` branch for a zero duration, which
 * writes the key with no TTL at all. The lock is released in the job's `failed()` and after a
 * successful run — and in neither place when the worker is killed outright: OOM, container
 * eviction, `kill -9` during a deploy.
 *
 * `RunPostSyncPasses` is the tail of every sync chain and performs the cache-version bump and
 * the derived passes, so a stranded lock on it leaves the owner reading cached figures that no
 * longer match the mirror, with no error anywhere, until somebody notices and flushes a Redis
 * key by hand. Three of the four unique jobs were in that state.
 *
 * `ShouldBeUniqueUntilProcessing` is exempt: its lock is released the moment the job starts
 * processing, so a worker that dies mid-job has already let it go.
 */
final class UniqueJobExpiryTest extends TestCase
{
    #[Test]
    public function every_unique_job_declares_a_lock_that_expires(): void
    {
        $offenders = [];

        foreach ($this->uniqueJobs() as $class) {
            if (! method_exists($class, 'uniqueFor')) {
                $offenders[] = $class.' declares no uniqueFor()';
            }
        }

        self::assertSame([], $offenders, implode("\n", [
            'These take a lock with no expiry, so a worker killed without running failed() blocks',
            'the job for that account for ever:',
            ...$offenders,
            '',
            'Add `public function uniqueFor(): int` returning at least $timeout.',
        ]));
    }

    #[Test]
    public function the_lock_outlives_the_job_that_holds_it(): void
    {
        // A lock shorter than the job it guards is the other failure: it expires while the job
        // is still running and a second copy starts beside the first.
        $tooShort = [];

        foreach ($this->uniqueJobs() as $class) {
            if (! method_exists($class, 'uniqueFor')) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            $job = $reflection->newInstanceWithoutConstructor();
            $timeout = $reflection->hasProperty('timeout')
                ? $reflection->getProperty('timeout')->getDefaultValue()
                : null;

            if (is_int($timeout) && $job->uniqueFor() < $timeout) {
                $tooShort[] = $class.' uniqueFor()='.$job->uniqueFor().' < $timeout='.$timeout;
            }
        }

        self::assertSame([], $tooShort, implode("\n", $tooShort));
    }

    #[Test]
    public function the_guard_reads_the_jobs_it_is_about(): void
    {
        // A structural guard that found nothing would pass for ever.
        $unique = $this->uniqueJobs();

        self::assertContains(RunPostSyncPasses::class, $unique);
        self::assertContains(SyncOdooStep::class, $unique);
        self::assertNotContains(SendPushNotification::class, $unique);
    }

    /** @return list<class-string> */
    private function uniqueJobs(): array
    {
        $classes = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Jobs/{,*/}*.php', GLOB_BRACE) ?: [] as $path) {
            $class = 'App\\'.strtr(substr($path, strlen(dirname(__DIR__, 2).'/app/'), -4), '/', '\\');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            if ($reflection->isAbstract()
                || ! $reflection->implementsInterface(ShouldBeUnique::class)
                || $reflection->implementsInterface(ShouldBeUniqueUntilProcessing::class)) {
                continue;
            }

            $classes[] = $class;
        }

        return $classes;
    }
}
