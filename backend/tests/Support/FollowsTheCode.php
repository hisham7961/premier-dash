<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Str;

/**
 * Every class of the application, whom it names and who fulfils a contract, read from the code. So a test can ask where a
 * class may come to in the end, and through whom.
 */
trait FollowsTheCode
{
    use ReadsTheLegalCode;

    /** @var array<class-string, string>|null every class under app/, without its comments */
    private static ?array $code = null;

    /** Whether a class opens a connection, sends something or starts a program. */
    private static function isADoor(string $code): bool
    {
        return preg_match('/\bHttp::(?!fake|assert)|Http\\\\Client\\\\(?:Factory|PendingRequest)\b|\bGuzzleHttp\\\\Client\b|\bcurl_(?:multi_)?init\(|\bp?fsockopen\(|\bstream_socket_client\(|\bsocket_connect\('
            .'|(?:file_get_contents|fopen|copy)\(\s*[\'"](?:https?|ftps?|sftp):|\bftp_\w+\(|\bssh2_\w+\(|\bSoapClient\b|\bMail::|(?<![\w>:])mail\(|\bMailable\b|\bMailMessage\b|\bMailer\b|\bNotification::(?:send|route)|\bShouldBroadcast|\bBroadcast::'
            .'|\bProcess::(?!ERR|OUT)|\bnew Process\(|\bproc_open\(|\bpopen\(|\bshell_exec\(|\bpassthru\(|(?<![\w>:])(?:exec|system)\(|\bRedis::publish\(|\bLog::channel\([\'"]slack|disk\([\'"](?:s3|ftp|sftp)[\'"]\)/', $code) === 1;
    }

    /**
     * Each class that is come to from these, and the one that led to it; null for those it began with.
     *
     * @param  list<string>  $of
     * @param  list<class-string>  $stopAt  whose own ways are not followed
     * @return array<class-string, class-string|null>
     */
    private static function reachedFrom(array $of, array $stopAt = []): array
    {
        [$names, $fulfils] = self::followed();
        $wait = array_values(array_unique(array_filter($of, static fn (string $class): bool => isset(self::code()[$class]))));
        $from = array_fill_keys($wait, null);

        while (($class = array_shift($wait)) !== null) {
            if (in_array($class, $stopAt, true)) {
                continue;
            }

            foreach ([...$names[$class], ...($fulfils[$class] ?? [])] as $next) {
                if (! array_key_exists($next, $from)) {
                    $from[$next] = $class;
                    $wait[] = $next;
                }
            }
        }

        return $from;
    }

    /** @param  array<class-string, class-string|null>  $from */
    private static function way(string $class, array $from): string
    {
        $way = [$class];

        while (($class = $from[$class] ?? null) !== null) {
            $way[] = $class;
        }

        return implode(' < ', $way);
    }

    /** @return array{0: array<class-string, list<class-string>>, 1: array<class-string, list<class-string>>} whom a class names, and who fulfils a contract */
    private static function followed(): array
    {
        static $found = null;

        if ($found !== null) {
            return $found;
        }

        [$names, $fulfils] = [[], []];

        foreach (self::code() as $class => $code) {
            $space = Str::beforeLast($class, '\\');
            // What is brought in from elsewhere, `Illuminate\Database\Eloquent\Builder` for one, hides the class of that short name in the same namespace.
            preg_match_all('/^use (\w+(?:\\\\\w+)*)(?: as (\w+))?;/m', $code, $used, PREG_SET_ORDER);
            $short = [];

            foreach ($used as $one) {
                $short[$one[2] ?? class_basename($one[1])] = $one[1];
            }

            $body = (string) preg_replace('/^use App\\\\.*;$/m', '', $code);
            preg_match_all('/(?<![\w\\\\$>])([A-Z]\w+)\b/', $body, $said);
            preg_match_all('/\\\\(App\\\\[\w\\\\]+)/', $body, $whole);
            $there = static fn (string $name): bool => $name !== $class && isset(self::code()[$name]);
            $called = static fn (string $name): string => $short[$name] ?? $space.'\\'.$name;
            $names[$class] = array_values(array_unique(array_filter([...array_map($called, array_unique($said[1])), ...$whole[1]], $there)));

            if (preg_match('/^(?:final |readonly |abstract )*(?:class|enum) \w+[^{]*?\b(?:extends|implements)\b([^{]+)/m', $body, $above) === 1) {
                foreach (array_filter(array_map($called, preg_split('/[\s,]+|\bimplements\b/', $above[1], flags: PREG_SPLIT_NO_EMPTY) ?: []), $there) as $contract) {
                    // Every controller extends one class, and what one of them does is not done by the others.
                    if (preg_match('/^(?:interface |abstract class )/m', self::code()[$contract]) === 1 && ! str_starts_with($contract, 'App\Http\Controllers\\') && ! str_starts_with($contract, 'App\Models\\')) {
                        $fulfils[$contract][] = $class;
                    }
                }
            }
        }

        return $found = [$names, $fulfils];
    }

    /** @return array<class-string, string> */
    private static function code(): array
    {
        if (self::$code === null) {
            self::$code = [];

            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$code['App\\'.strtr(substr($file->getPathname(), strlen(app_path()) + 1, -4), '/', '\\')] = self::withoutItsComments((string) file_get_contents($file->getPathname()));
                }
            }
        }

        return self::$code;
    }
}
