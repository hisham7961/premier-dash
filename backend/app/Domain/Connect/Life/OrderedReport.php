<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Connect\Contracts\Page;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Where a report stands that a provider began to write when somebody tried an account. Whoever tries again asks for that
 * one and orders no second. It is a place in a line, and nothing of what the report will say.
 */
final readonly class OrderedReport
{
    /** So long a provider may take over it. */
    private const HOURS = 24;

    public function __construct(private Cache $cache) {}

    /**
     * Taken out, so that one the provider does not know any more is asked for once and then ordered anew.
     *
     * @param  list<int>  $right  the rows of the right it was ordered with: another right may be that of another shop
     * @return array<string, mixed>|null as the reader gave it with {@see Page::$cursor}
     */
    public function take(int $account, int $source, string $dataset, string $manifest, array $right): ?array
    {
        return $this->cache->pull(self::key(func_get_args()));
    }

    /**
     * @param  list<int>  $right
     * @param  array<string, mixed>|null  $place
     */
    public function keep(int $account, int $source, string $dataset, string $manifest, array $right, ?array $place): void
    {
        $place === null || $this->cache->put(self::key(array_slice(func_get_args(), 0, -1)), $place, now()->addHours(self::HOURS));
    }

    /** @param  list<mixed>  $of */
    private static function key(array $of): string
    {
        return 'connect:ordered:'.hash('sha256', (string) json_encode($of));
    }
}
