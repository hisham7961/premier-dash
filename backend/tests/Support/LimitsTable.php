<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use FilesystemIterator;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Horizon\ProvisioningPlan;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * `docs/LIMITS.md`, read back and held against the program.
 *
 * Every row names where its number is set, and the number is looked up there: a setting as it is
 * delivered, whatever this machine's own `.env` says; a constant; a limiter; a line of a server's file.
 */
final class LimitsTable
{
    private const LIMITS = '| What | Limit | Set by | When it is reached |';

    private const LANES = '| Lane | What runs on it | Workers | Longest job | Memory of one worker | Horizon warns after |';

    private const FILES = ['premier', 'odoo', 'platform', 'queue', 'horizon'];

    /** @var array<string, list<string>>|null */
    private static ?array $classes = null;

    private function __construct(private readonly string $text) {}

    public static function read(): self
    {
        return new self((string) file_get_contents(base_path('../docs/LIMITS.md')));
    }

    /** @return list<string> what does not agree, one sentence each */
    public function disagreements(): array
    {
        $wrong = [];

        foreach ($this->rows(self::LIMITS) as [$what, $limit, $source, $then]) {
            $found = self::sources($source);

            if ($then === '' || preg_match('/^\d/', $limit) !== 1) {
                $wrong[] = $what.': it names no number, or not what happens';
            }

            if ($found === []) {
                $wrong[] = $what.': it does not say where the number is set';
            }

            $values = array_filter($found, static fn (mixed $value): bool => $value !== null);

            if ($found !== [] && $values === []) {
                $wrong[] = $what.': nothing it names holds a number';
            }

            foreach ($values as $name => $value) {
                if (! self::says($limit, $value)) {
                    $wrong[] = $what.': '.$name.' is '.json_encode($value).' and the table says '.$limit;
                }
            }
        }

        return array_values(array_unique($wrong));
    }

    /** @return list<string> lanes whose row is missing or says something else */
    public function lanesThatDisagree(): array
    {
        $rows = [];

        foreach ($this->rows(self::LANES) as $row) {
            $rows[trim($row[0], '`')] = array_slice($row, 2);
        }

        $wrong = [];

        /** @var array<string, array<string, mixed>> $plan */
        $plan = ProvisioningPlan::get('limits')->plan['production'] ?? [];

        foreach ($plan as $supervisor) {
            foreach ((array) $supervisor['queue'] as $lane) {
                $is = [
                    (string) $supervisor['maxProcesses'],
                    number_format((int) $supervisor['timeout']).' seconds',
                    $supervisor['memory'].' MB',
                    ((array) config('horizon.waits'))[$supervisor['connection'].':'.$lane].' seconds',
                ];

                if (($rows[$lane] ?? null) !== $is) {
                    $wrong[] = $lane.' is '.implode(', ', $is).' and the table says '.implode(', ', $rows[$lane] ?? ['nothing']);
                }

                unset($rows[$lane]);
            }
        }

        return [...$wrong, ...array_map(static fn (string $lane): string => $lane.' is read by no worker', array_keys($rows))];
    }

    /**
     * Settings that are a number and stand in no row.
     *
     * @param  list<string>  $noLimits  names of settings that are a number and no ceiling; one that ends in a dot stands for all under it
     * @return list<string>
     */
    public function settingsNotNamed(array $noLimits): array
    {
        $numbers = array_filter(
            Arr::dot(Arr::only((array) config()->all(), ['premier', 'odoo', 'platform'])),
            static fn (mixed $value): bool => is_int($value) || is_float($value),
        );

        // A list of numbers is one setting and not as many as it has numbers.
        $names = array_unique(array_map(static fn (string $name): string => (string) preg_replace('/\.\d+$/', '', $name), array_keys($numbers)));

        return array_values(array_filter($names, fn (string $name): bool => ! str_contains($this->text, '`'.$name.'`')
            && ! in_array($name, $noLimits, true)
            && array_filter($noLimits, static fn (string $group): bool => str_ends_with($group, '.') && str_starts_with($name, $group)) === []));
    }

    /**
     * Variables that do nothing with Docker: named here and handed to no container, or handed over and read
     * by nothing. Whoever set one would see that nothing changes and not why.
     *
     * @return list<string>
     */
    public function variablesThatGoNowhere(): array
    {
        // What every container of the application is given: the list of settings and the one that takes it in.
        preg_match('/^x-app-settings:.*?(?=^x-app-base:)/ms', (string) file_get_contents(base_path('../infrastructure/docker-compose.prod.yml')), $given);
        preg_match_all('/^  ([A-Z][A-Z0-9_]+):|\b([A-Z][A-Z0-9_]+)(?=,)/m', (string) preg_replace('/#.*/', '', $given[0] ?? ''), $names);
        [$handed, $settings] = [array_filter([...$names[1], ...$names[2]]), array_filter($names[2])];

        preg_match_all('/`([A-Z][A-Z0-9_]+)`/', implode(' ', array_column($this->rows(self::LIMITS), 2)), $named);
        $read = implode('', array_map(static fn (string $file): string => (string) file_get_contents($file), glob(config_path('*.php')) ?: []));

        return [
            ...array_map(static fn (string $name): string => $name.' reaches no container', array_values(array_diff(array_unique($named[1]), $handed))),
            ...array_map(static fn (string $name): string => $name.' is handed over and read by nothing', array_values(array_filter($settings, static fn (string $name): bool => ! str_contains($read, "'".$name."'")))),
        ];
    }

    /** @return list<list<string>> */
    private function rows(string $heading): array
    {
        $rows = [];
        $within = false;

        foreach (explode("\n", $this->text) as $line) {
            if ($line === $heading) {
                $within = true;
            } elseif (! str_starts_with($line, '|')) {
                $within = false;
            } elseif ($within && ! str_starts_with($line, '|---')) {
                $rows[] = array_map(trim(...), explode(' | ', trim($line, '| ')));
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> every place a row names, and the number that stands there; null where it holds none */
    private static function sources(string $cell): array
    {
        $found = [];

        if (preg_match('/^`([\w.]+)` in `(infrastructure\/[^`]+)`$/', $cell, $m) === 1) {
            preg_match('/^\s*'.preg_quote($m[1], '/').'\s*=?\s*(\d+)([mMs]?)\s*;?\s*$/m', (string) file_get_contents(base_path('../'.$m[2])), $line);

            return [$m[1] => isset($line[1]) ? (int) $line[1] * (strtolower($line[2]) === 'm' ? 1024 * 1024 : 1) : 'not in the file'];
        }

        if (preg_match('/^limiter `([a-z-]+)`$/', $cell, $m) === 1) {
            return ['limiter '.$m[1] => self::allowed($m[1])];
        }

        preg_match_all('/`([^`]+)`/', $cell, $named);

        foreach ($named[1] as $name) {
            $found += match (true) {
                str_contains($name, '::') => [$name => self::constant(...explode('::', $name))],
                str_contains($name, '.') => [$name => self::setting($name, $named[1])],
                default => [],
            };
        }

        return $found;
    }

    /**
     * What a setting is delivered with. A variable of this machine does not count, so where the setting
     * has one its fallback is read out of the file, and the row has to name the variable.
     *
     * @param  list<string>  $named
     */
    private static function setting(string $key, array $named): mixed
    {
        if (! config()->has($key)) {
            return 'no such setting';
        }

        [$file, $last] = [explode('.', $key)[0], (string) preg_replace('/^.*\./', '', $key)];

        if (! in_array($file, self::FILES, true)) {
            return 'in no file of this installation';
        }

        preg_match_all("/'".preg_quote($last, '/')."'\s*=>(.*?)(?=\n\s*(?:'[\w.-]+'\s*=>|\],|\/[*\/])|\z)/s", (string) file_get_contents(config_path($file.'.php')), $declared);
        $variables = array_values(array_filter($named, static fn (string $name): bool => preg_match('/^[A-Z][A-Z0-9_]+$/', $name) === 1));
        $own = array_values(array_filter($declared[1], static fn (string $line): bool => str_contains($line, 'env(')));

        if ($variables === []) {
            return $own === [] || count($own) < count($declared[1]) ? config($key) : 'set by a variable the row does not name';
        }

        foreach ($own as $line) {
            if (preg_match("/env\(\s*'".$variables[0]."'\s*(?:,\s*([^()]+?)\s*,?\s*)?\)/s", $line, $m) === 1) {
                return isset($m[1]) ? self::written($m[1]) : null;
            }
        }

        return $variables[0].' is not its variable';
    }

    /** A fallback as it is written in a settings file: a number, a product of numbers, or a list in quotes. */
    private static function written(string $fallback): mixed
    {
        $fallback = trim($fallback, "' ");

        if (str_contains($fallback, ',')) {
            return array_map(intval(...), explode(',', $fallback));
        }

        return array_product(array_map(static fn (string $part): float => (float) str_replace('_', '', trim($part)), explode('*', $fallback)));
    }

    private static function constant(string $class, string $name): mixed
    {
        $holding = array_values(array_filter(self::classesCalled($class), static fn (string $full): bool => (new ReflectionClass($full))->hasConstant($name)));

        if (count($holding) !== 1) {
            return count($holding).' classes hold it';
        }

        $value = (new ReflectionClass($holding[0]))->getConstant($name);

        return match (true) {
            is_array($value) => count($value),
            str_ends_with($name, 'KILOBYTES') => $value * 1024,
            default => $value,
        };
    }

    /** @return list<string> */
    private static function classesCalled(string $short): array
    {
        if (self::$classes === null) {
            self::$classes = [];

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$classes[$file->getBasename('.php')][] = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(app_path()) + 1));
                }
            }
        }

        return array_values(array_filter(self::$classes[$short] ?? [], class_exists(...)));
    }

    /** @return list<string>|string what a limiter allows, to a guest and to somebody signed in */
    private static function allowed(string $limiter): array|string
    {
        $allows = RateLimiter::limiter($limiter);

        if ($allows === null) {
            return 'no such limiter';
        }

        $signedIn = Request::create('/');
        $signedIn->setUserResolver(static fn (): User => (new User)->forceFill(['id' => 1]));

        $limits = [...Arr::wrap($allows(Request::create('/'))), ...Arr::wrap($allows($signedIn))];

        return array_values(array_unique(array_map(static fn (object $limit): string => $limit->maxAttempts.match ($limit->decaySeconds) {
            60 => ' a minute',
            3600 => ' an hour',
            default => ' in '.$limit->decaySeconds.' seconds',
        }, $limits)));
    }

    /** Whether what stands in the second column is this value. */
    private static function says(string $limit, mixed $value): bool
    {
        if (is_array($value)) {
            return is_string($value[0]) ? in_array($limit, $value, true) : preg_match('/^'.implode(', ', $value).'\b/', $limit) === 1;
        }

        // An exact fraction is kept as text, so that it never becomes a binary one.
        $value = is_string($value) && is_numeric($value) ? (float) $value : $value;

        if (! is_int($value) && ! is_float($value) || preg_match('/^([\d,]+)(%| MB\b)?/', $limit, $m) !== 1) {
            return false;
        }

        $said = (float) str_replace(',', '', $m[1]) * match (trim($m[2] ?? '')) {
            'MB' => 1024 * 1024,
            '%' => 0.01,
            default => 1,
        };

        return abs($said - (float) $value) < 0.000001;
    }
}
