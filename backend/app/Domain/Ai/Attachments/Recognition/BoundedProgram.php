<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * A program started to look at a file somebody else made.
 *
 * Such a file is what most likely breaks the program that opens it, or makes it run without end. So it
 * is started without a shell, in a folder of its own, with none of the settings and keys this process
 * carries, and with no more time and memory than it is given.
 */
final class BoundedProgram
{
    private const FOLDERS = ['/usr/local/bin', '/usr/bin', '/bin'];

    /** Several times what a page takes. A small file can unfold into a picture of many gigabytes. */
    private const MEMORY = 2 * 1024 ** 3;

    /** The full path of a program, or null where it is not installed. */
    public static function find(string $name): ?string
    {
        foreach ([...explode(PATH_SEPARATOR, (string) getenv('PATH')), ...self::FOLDERS] as $folder) {
            if ($folder !== '' && is_file($folder.'/'.$name) && is_executable($folder.'/'.$name)) {
                return $folder.'/'.$name;
            }
        }

        return null;
    }

    /**
     * @param  non-empty-list<string>  $command  the full path of the program and what it is told
     * @return string|null what it wrote, or null where it failed or ran out of time or memory
     */
    public static function run(array $command, string $folder, float $seconds): ?string
    {
        $process = new Process($command, $folder, self::environment($folder), timeout: $seconds);

        try {
            self::withLimitedMemory($process->start(...));

            return $process->wait() === 0 ? $process->getOutput() : null;
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /**
     * A name with `false` is taken out of what the program inherits. The password of the database and
     * the key of the installation stand among those names.
     *
     * @return array<string, string|false>
     */
    private static function environment(string $folder): array
    {
        return [
            ...array_fill_keys(array_keys($_ENV + getenv()), false),
            'PATH' => implode(PATH_SEPARATOR, self::FOLDERS),
            'HOME' => $folder,
            'TMPDIR' => $folder,
            'LC_ALL' => 'C.UTF-8',
            // One page takes one processor. The others are for people who are waiting.
            'OMP_THREAD_LIMIT' => '1',
        ];
    }

    /** A program keeps the limit it was born with. This process has its own back at once. */
    private static function withLimitedMemory(callable $start): void
    {
        [$soft, $hard] = array_map(
            static fn (int|string $limit): int => is_int($limit) ? $limit : POSIX_RLIMIT_INFINITY,
            array_values(posix_getrlimit(POSIX_RLIMIT_AS) ?: ['unlimited', 'unlimited']),
        );

        posix_setrlimit(POSIX_RLIMIT_AS, self::MEMORY, $hard);

        try {
            $start();
        } finally {
            posix_setrlimit(POSIX_RLIMIT_AS, $soft, $hard);
        }
    }
}
