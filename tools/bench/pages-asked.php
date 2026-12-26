<?php

declare(strict_types=1);

/**
 * How the pages of a center are asked and told: the half `strategy-pages.php` and `workforce-pages.php` have in common,
 * so that a row of one can be read beside a row of the other. Each of them says which records it asks about and which
 * budget a page has.
 */
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

ini_set('memory_limit', '512M');
putenv('CACHE_STORE='.(getenv('CACHE_STORE') ?: 'array'));

require dirname(__DIR__, 2).'/backend/vendor/autoload.php';

final class PagesAsked
{
    private readonly Application $app;

    private string $token;

    private readonly int $answering;

    /** @var array<string, array{0: int, 1: float}>|null each statement with how often it was asked and how long that took */
    private ?array $heard = null;

    /** @var array<string, array<string, mixed>> what is told of each address */
    public array $told = [];

    /** @var array<string, string> */
    public array $broken = [];

    /** @var array<string, string> what there is no record of, by address */
    public array $without = [];

    /**
     * @param  array<string, int|string>  $options  what may be said on the line, with what stands in for it
     * @param  list<string>  $limiters  besides those every reader meets
     */
    public function __construct(public array $options, array $limiters = [])
    {
        $app = require dirname(__DIR__, 2).'/backend/bootstrap/app.php';
        $this->app = $app;
        $app->make(Kernel::class)->bootstrap();
        restore_exception_handler();

        foreach (array_slice($_SERVER['argv'], 1) as $argument) {
            if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
                fwrite(STDERR, "Unrecognised argument: {$argument}\n");
                exit(1);
            }

            $this->options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
        }

        config(['database.connections.pgsql.database' => $this->options['database']]);
        DB::purge('pgsql');
        require __DIR__.'/quiet.php';

        foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync', ...$limiters] as $limiter) {
            RateLimiter::for($limiter, static fn (): Limit => Limit::none());
        }

        DB::listen(function ($query): void {
            if ($this->heard !== null) {
                $this->heard[$query->sql] ??= [0, 0.0];
                $this->heard[$query->sql][0]++;
                $this->heard[$query->sql][1] += $query->time;
            }
        });
        $this->answering = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;
        $this->as($this->options['user'] > 0 ? User::query()->findOrFail($this->options['user']) : User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail());
    }

    /** Whoever asks from now on. */
    public function as(User $user): void
    {
        $token = $user->createToken('benchmark-'.bin2hex(random_bytes(4)));
        register_shutdown_function(static fn () => $token->accessToken->delete());
        $this->token = $token->plainTextToken;
    }

    /** @return array<string, list<string>> the addresses of each page, of those that were asked for */
    public function pages(string $file): array
    {
        $wanted = array_filter(explode(',', (string) $this->options['page']));

        return array_filter(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR),
            static fn (string $page): bool => $wanted === [] || array_filter($wanted, static fn (string $one): bool => str_contains($page, $one)) !== [], ARRAY_FILTER_USE_KEY);
    }

    /**
     * One request, as a browser sends it.
     *
     * @param  array<string, mixed>|null  $body  where something is sent
     * @return array<string, mixed>
     */
    public function ask(string $address, ?array $body = null): array
    {
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        $request = Request::create($address, $body === null ? 'GET' : 'POST', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->token, 'CONTENT_TYPE' => 'application/json'], content: $body === null ? null : json_encode($body));

        return $this->during(function () use ($request): array {
            $answer = $this->app->make(HttpKernel::class)->handle($request);

            return [$answer->getStatusCode(), (string) $answer->getContent(), $request];
        });
    }

    /**
     * What some work of the application costs, whatever it is. It hands back how it went and what came out.
     *
     * @param  Closure(): array{0: int, 1: string, 2: Request|null}  $work
     * @return array<string, mixed>
     */
    public function during(Closure $work): array
    {
        gc_collect_cycles();
        memory_reset_peak_usage();
        [$this->heard, $held, $before, $started] = [[], memory_get_usage(), $this->worked(), hrtime(true)];
        [$status, $said, $request] = $work();
        $ms = (hrtime(true) - $started) / 1e6;
        $asked = $this->heard;
        $this->heard = null;
        $request?->route()?->flushController();

        return [
            'ms' => $ms, 'work' => $this->worked() - $before, 'statements' => array_sum(array_column($asked, 0)), 'again' => $asked === [] ? 0 : max(array_column($asked, 0)),
            'mb' => (memory_get_peak_usage() - $held) / 1048576, 'kb' => strlen($said) / 1024, 'status' => $status, 'asked' => $asked, 'said' => $said,
        ];
    }

    /**
     * An address with nothing kept, and again as the next one, `--runs` times; of both the middle is told.
     *
     * @param  Closure(): array<string, mixed>|null  $asking  where it is no address that is asked
     */
    public function measure(string $name, string $where, ?Closure $asking = null): void
    {
        $asking ??= fn (): array => $this->ask($where);
        $first = $next = [];

        for ($run = 0; $run < max(1, (int) $this->options['runs']); $run++) {
            Cache::flush();
            $first[] = $asking();
            $next[] = $asking();
        }

        if (! in_array($first[0]['status'], [200, 201, 202], true)) {
            $this->broken[$name] = $first[0]['status'].' '.$where.' '.mb_substr($first[0]['said'], 0, 150);

            return;
        }

        $this->told[$name] = [
            'first' => self::middle(array_column($first, 'ms')), 'next' => self::middle(array_column($next, 'ms')), 'work' => round(min(array_column($first, 'work')), 1), 'work_next' => round(min(array_column($next, 'work')), 1),
            'statements' => $first[0]['statements'], 'statements_next' => $next[0]['statements'], 'again' => $first[0]['again'], 'mb' => round(max(array_column($first, 'mb')), 1), 'kb' => round($first[0]['kb'], 1),
        ];

        if ($this->options['show'] !== '') {
            $this->show($where, $first[0]['asked']);
        }
    }

    /**
     * How many rows the database read for it, by its own count. It is asked once more for that, inside a transaction
     * that is taken back, because the database tells what is its own only until it is over.
     *
     * @param  Closure(): array<string, mixed>  $asking
     */
    public function rows(Closure $asking): int
    {
        $count = static fn (): int => (int) DB::selectOne('select coalesce(sum(coalesce(seq_tup_read, 0) + coalesce(idx_tup_fetch, 0)), 0) as n from pg_stat_xact_user_tables')->n;
        DB::beginTransaction();

        try {
            $before = $count();
            Cache::flush();
            $asking();

            return $count() - $before;
        } finally {
            DB::rollBack();
            Cache::flush();
        }
    }

    /**
     * The table, page by page, and what of it is over its budget.
     *
     * @param  array<string, list<string>>  $pages  addresses by page
     * @param  Closure(string): int  $budget
     * @param  Closure(string): string  $short  an address as it is told
     * @param  bool  $withRows  whether the rows read and the size of the answer stand there as well
     * @return array<string, array<string, mixed>> by page, for the file
     */
    public function table(array $pages, Closure $budget, Closure $short, bool $withRows = false): array
    {
        printf("\n%-30s %8s %8s %8s %8s %6s %6s %5s%s  %s\n", 'page', 'first', 'next', 'together', 'budget', 'stmts', 'again', 'MB', $withRows ? sprintf(' %8s %7s', 'rows', 'KB') : '', 'slowest answer');
        $over = $byPage = [];

        foreach ($pages as $page => $asks) {
            $of = array_intersect_key($this->told, array_flip($asks));

            if ($of === []) {
                continue;
            }

            $name = str_starts_with($page, 'strategy.') || str_starts_with($page, 'workforce.') ? substr($page, (int) strpos($page, '.') + 1) : $page;
            uasort($of, static fn (array $a, array $b): int => $b['first'] <=> $a['first']);
            $byPage[$page] = $is = [
                'budget' => $budget($page), 'first' => reset($of)['first'], 'next' => max(array_column($of, 'next')), 'together' => round(array_sum(array_column($of, 'first')), 1), 'addresses' => count($of),
                'statements' => array_sum(array_column($of, 'statements')), 'again' => max(array_column($of, 'again')), 'mb' => max(array_column($of, 'mb')), 'slowest' => $short((string) array_key_first($of)),
            ] + ($withRows ? ['rows' => array_sum(array_column($of, 'rows')), 'kb' => round(array_sum(array_column($of, 'kb')), 1)] : []);
            $over += $is['first'] > $is['budget'] || $is['next'] > $is['budget'] ? [$page => $is] : [];
            printf("%-30s %8.0f %8.0f %8.0f %8d %6d %6d %5.0f%s  %s%s\n", $name, $is['first'], $is['next'], $is['together'], $is['budget'], $is['statements'], $is['again'], $is['mb'],
                $withRows ? sprintf(' %8d %7.0f', $is['rows'], $is['kb']) : '', mb_substr($is['slowest'], 0, 60), isset($over[$page]) ? '  OVER' : '');
        }

        printf("\n%d pages, %d addresses, %d over the budget; load of the machine %.1f\n", count($byPage), count($this->told), count($over), sys_getloadavg()[0]);

        foreach ($this->without as $address => $what) {
            printf("  not asked, there is no %s: %s\n", $what, $short($address));
        }

        foreach ($this->broken as $address => $what) {
            printf("  BROKEN %s: %s\n", $short($address), mb_substr($what, 0, 260));
        }

        return $byPage;
    }

    /** @param  array<string, mixed>  $besides */
    public function keep(array $byPage, array $besides = []): void
    {
        if ($this->options['json'] !== '') {
            file_put_contents((string) $this->options['json'], json_encode(['database' => $this->options['database'], 'runs' => $this->options['runs'], 'load' => sys_getloadavg()[0], 'pages' => $byPage, 'addresses' => $this->told] + $besides,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }
    }

    /** @param  array<string, array{0: int, 1: float}>  $asked */
    private function show(string $where, array $asked): void
    {
        printf("\n%s\n", $where);
        uasort($asked, getenv('BY') === 'times' ? static fn (array $a, array $b): int => $b[0] <=> $a[0] : static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        foreach (array_slice($asked, 0, (int) (getenv('LINES') ?: 6), true) as $sql => [$times, $took]) {
            printf("  %6.1f ms  %3d ×  %s\n", $took, $times, mb_substr((string) preg_replace('/\s+/', ' ', $sql), 0, (int) (getenv('WIDE') ?: 330)));
        }
    }

    /** How long the processors worked for us, here and in the database, in milliseconds. */
    private function worked(): float
    {
        $here = getrusage();

        return (int) @file_get_contents("/proc/{$this->answering}/schedstat") / 1e6 + ($here['ru_utime.tv_sec'] + $here['ru_stime.tv_sec']) * 1000 + ($here['ru_utime.tv_usec'] + $here['ru_stime.tv_usec']) / 1000;
    }

    /** @param  list<float>  $of */
    private static function middle(array $of): float
    {
        sort($of);

        return round($of[intdiv(count($of), 2)], 1);
    }
}
