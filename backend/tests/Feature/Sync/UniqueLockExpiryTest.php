<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Jobs\VerifySyncCompleteness;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The lock a unique sync job takes, against the store that is actually used.
 *
 * `tests/Architecture/UniqueJobExpiryTest.php` holds the declaration. This holds the thing the
 * declaration is for, which no reading of the source can see: the key Redis ends up with has a
 * positive TTL. With `uniqueFor()` absent, `UniqueLock::acquire()` resolves the duration to 0
 * and `RedisLock` writes the key with `setnx` and no expiry — the lock survives the worker, the
 * deploy and the reboot, and every later run of that job for that account is dropped in silence.
 *
 * The suite runs on the array cache store, which has no notion of a key with no expiry at all,
 * so the redis store is asked for by name here. The test skips rather than fails where no Redis
 * is reachable: a false red on a developer machine would teach people to ignore it.
 */
final class UniqueLockExpiryTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{0:object, 1:string}> */
    private function jobs(): array
    {
        return [
            [new SyncOdooStep(1, 'partners'), 'SyncOdooStep'],
            [new RunPostSyncPasses(1), 'RunPostSyncPasses'],
            [new RefreshOdooCapabilities(1), 'RefreshOdooCapabilities'],
            [new VerifySyncCompleteness(1), 'VerifySyncCompleteness'],
        ];
    }

    #[Test]
    public function the_lock_every_unique_sync_job_takes_has_a_positive_ttl(): void
    {
        try {
            /** @var CacheRepository $store */
            $store = app('cache')->store('redis');
            $store->getStore()->connection()->ping();
        } catch (\Throwable $e) {
            self::markTestSkipped('No Redis reachable for the lock TTL check: '.$e->getMessage());
        }

        $lock = new UniqueLock($store);

        foreach ($this->jobs() as [$job, $name]) {
            // The key Laravel itself computes, prefixed the way RedisStore::lock() prefixes it.
            $key = $store->getStore()->getPrefix().UniqueLock::getKey($job);
            $redis = $store->getStore()->lockConnection();

            $redis->del($key);

            self::assertTrue($lock->acquire($job), $name.' could not take its own lock');

            $ttl = (int) $redis->ttl($key);

            self::assertGreaterThan(
                0,
                $ttl,
                $name.' holds '.$key.' with no expiry (ttl '.$ttl.'), so a worker killed without '
                .'running failed() blocks this job for that account until the key is removed by hand',
            );

            $lock->release($job);
        }
    }
}
