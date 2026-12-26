<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use App\Domain\Platform\Restore\WaitingWork;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * Jobs of the workforce center that wait in a lane when an older release takes over.
 *
 * That release has no code for them: its workers would take one up, fail, and keep it among the failed. They wait as
 * they are and are put into their lane again when this release is back. Each looks at its record before it does
 * anything, so one whose work is over by then does nothing.
 */
final class JobsSetAside
{
    private const TABLE = 'set_aside_for_an_older_release';

    /** A job, an event or a record of the center, as it is written in a payload. */
    private const OF_THE_CENTER = '/App\\\\+(?:[A-Za-z]+\\\\+)*Workforce/';

    public function found(): int
    {
        return array_sum(array_map(count(...), array_map($this->in(...), WaitingWork::names())));
    }

    /** The workers have to be stopped: what they had in hand is lying in the lane then. */
    public function setAside(): int
    {
        $count = 0;

        foreach (WaitingWork::names() as $lane) {
            foreach ($this->in($lane) as [$key, $payload]) {
                // On record first. One that is there twice does its work once, one that is nowhere never does.
                DB::table(self::TABLE)->insert(['what' => 'job', 'kept_in' => $lane, 'record' => json_encode(['payload' => $payload], JSON_THROW_ON_ERROR), 'set_aside_at' => now()]);
                $redis = $this->queue()->getConnection();
                str_contains($key, ':delayed') || str_contains($key, ':reserved') ? $redis->zrem($key, $payload) : $redis->lrem($key, 1, $payload);
                $count++;
            }
        }

        return $count;
    }

    public function bringBack(): int
    {
        if (! Schema::hasTable(self::TABLE)) {
            return 0;
        }

        $jobs = DB::table(self::TABLE)->where('what', 'job')->orderBy('id')->get(['id', 'kept_in', 'record']);

        foreach ($jobs as $job) {
            $this->queue()->pushRaw(json_decode((string) $job->record, true, flags: JSON_THROW_ON_ERROR)['payload'], $job->kept_in);
            DB::table(self::TABLE)->where('id', $job->id)->delete();
        }

        return $jobs->count();
    }

    /** @return list<array{0: string, 1: string}> the place in Redis and the payload */
    private function in(string $lane): array
    {
        $redis = $this->queue()->getConnection();
        $key = $this->queue()->getQueue($lane);
        $found = [];

        foreach ([$key => $redis->lrange($key, 0, -1), "{$key}:delayed" => $redis->zrange("{$key}:delayed", 0, -1), "{$key}:reserved" => $redis->zrange("{$key}:reserved", 0, -1)] as $at => $payloads) {
            foreach ($payloads as $payload) {
                preg_match(self::OF_THE_CENTER, (string) $payload) === 1 && $found[] = [$at, (string) $payload];
            }
        }

        return $found;
    }

    private function queue(): RedisQueue
    {
        $queue = Queue::connection('redis');
        assert($queue instanceof RedisQueue);

        return $queue;
    }
}
