<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Closure;
use Generator;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;

/**
 * An empty folder for one piece of work, gone when the work is over.
 *
 * A browser that prints a page and a program that reads a scan both want a real path, and what lies
 * there meanwhile is not sealed. So it is never among the stored files. In the containers the temporary
 * directory is memory and not a disk (`docker-compose.prod.yml`).
 */
final class TemporaryFolder
{
    private const NAMED = 'premier-work-';

    /** Longer than anything that works in one may take. A folder older than this lost its process. */
    private const LOST_AFTER_SECONDS = 3 * 3600;

    /**
     * @template TResult
     *
     * @param  Closure(string): TResult  $work  given the path of the folder
     * @return TResult
     */
    public static function during(Closure $work): mixed
    {
        $folder = self::made();

        try {
            return $work($folder);
        } finally {
            (new Filesystem)->deleteDirectory($folder);
        }
    }

    /**
     * For work that hands out what it finds one after the other: the folder is there as long as somebody takes from it.
     *
     * @template TKey
     * @template TValue
     *
     * @param  Closure(string): Generator<TKey, TValue>  $work
     * @return Generator<TKey, TValue>
     */
    public static function whileItTells(Closure $work): Generator
    {
        $folder = self::made();

        try {
            yield from $work($folder);
        } finally {
            (new Filesystem)->deleteDirectory($folder);
        }
    }

    private static function made(): string
    {
        self::clearLost();
        $folder = sys_get_temp_dir().'/'.self::NAMED.bin2hex(random_bytes(12));

        return mkdir($folder, 0o700) ? $folder : throw new RuntimeException('There is no room for temporary files.');
    }

    /** A process that was killed took nothing away. The next one does, here, where it can see it. */
    private static function clearLost(): void
    {
        foreach (glob(sys_get_temp_dir().'/'.self::NAMED.'*', GLOB_ONLYDIR) ?: [] as $folder) {
            if ((int) @filemtime($folder) < time() - self::LOST_AFTER_SECONDS) {
                (new Filesystem)->deleteDirectory($folder);
            }
        }
    }
}
