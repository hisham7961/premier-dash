<?php

declare(strict_types=1);

namespace App\Domain\Platform\Restore;

use Generator;
use Illuminate\Cache\RedisStore;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * What Redis goes on holding about a database that was replaced under it.
 *
 * Places held by work that is gone, and people who are signed in. Clearing the cache lets go of
 * neither: both are kept beside the queues, in the other of its two databases. Emptying that one
 * would take the workers' own records with it, so they are found by name.
 */
final class KeptInRedis
{
    /** What a held place is called at its beginning, and what it holds back until it lapses. */
    public const PLACES = [
        'odoo:sync:' => 'readings of an Odoo account',
        'laravel_unique_job:' => 'jobs that are queued once at a time',
        'laravel-queue-overlap:' => 'jobs that run one at a time',
        'framework/schedule-' => 'scheduled work',
        'legal-change-suggestion:' => 'suggestions about a changed text',
        'strategy.look.run.' => 'research for a company',
        'research-page:' => 'public pages being read',
    ];

    /** @return array<string, int> by what is held back */
    public function places(): array
    {
        $held = array_fill_keys(array_values(self::PLACES), 0);

        foreach ($this->names($this->locks()) as $name) {
            if (($what = self::placeOf($name)) !== null) {
                $held[$what]++;
            }
        }

        return $held;
    }

    public function letGo(): int
    {
        return $this->forget($this->locks(), static fn (string $name): bool => self::placeOf($name) !== null);
    }

    public function sessions(): int
    {
        return match (config('session.driver')) {
            'redis' => count(array_filter(iterator_to_array($this->names($this->sessionsAt()), false), self::isSession(...))),
            'database' => DB::table((string) config('session.table'))->count(),
            default => 0,
        };
    }

    public function endSessions(): int
    {
        return match (config('session.driver')) {
            'redis' => $this->forget($this->sessionsAt(), self::isSession(...)),
            'database' => DB::table((string) config('session.table'))->delete(),
            default => 0,
        };
    }

    /** Every answer worked out from the database that is gone. */
    public function emptyCache(): void
    {
        Cache::flush();
    }

    private static function placeOf(string $name): ?string
    {
        foreach (self::PLACES as $beginning => $what) {
            if (str_starts_with($name, $beginning)) {
                return $what;
            }
        }

        return null;
    }

    /** A session is kept under its number alone, which is all that tells it from anything else there. */
    private static function isSession(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', $name) === 1;
    }

    private function locks(): ?Connection
    {
        $store = Cache::store()->getStore();

        return $store instanceof RedisStore ? $store->lockConnection() : null;
    }

    private function sessionsAt(): Connection
    {
        return Redis::connection(config('session.connection') ?? 'default');
    }

    /** @param  callable(string): bool  $these */
    private function forget(?Connection $at, callable $these): int
    {
        $gone = 0;

        // Collected first: a scan over keys that are being removed may pass some by.
        foreach (array_filter(iterator_to_array($this->names($at), false), $these) as $name) {
            $gone += (int) $at?->del($this->prefix().$name);
        }

        return $gone;
    }

    /** @return Generator<int, string> without the two prefixes, and each once */
    private function names(?Connection $at): Generator
    {
        if ($at === null) {
            return;
        }

        $first = $at instanceof PhpRedisConnection && version_compare((string) phpversion('redis'), '6.1.0', '>=') ? null : '0';
        $whole = (string) config('database.redis.options.prefix').$this->prefix();
        $cursor = $first;
        $seen = [];

        do {
            $page = $at->scan($cursor, ['match' => addcslashes($whole, '*?[]\\').'*', 'count' => 1000]);

            if (! is_array($page)) {
                break;
            }

            [$cursor, $keys] = $page;

            foreach (array_diff((array) $keys, $seen) as $key) {
                $seen[] = $key;

                yield substr((string) $key, strlen($whole));
            }
        } while ((string) $cursor !== (string) $first);
    }

    private function prefix(): string
    {
        $store = Cache::store()->getStore();

        return $store instanceof RedisStore ? $store->getPrefix() : (string) config('cache.prefix');
    }
}
