#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What the pages of the strategic center cost to open: every address a page asks for, as a browser asks it.
 *
 *   php tools/bench/strategy-pages.php --database=premier_bench
 *   php tools/bench/strategy-pages.php --database=premier_bench --runs=5 --page=rival,portfolio --json=center.json
 *   php tools/bench/strategy-pages.php --database=premier_bench --show=rival-changes      # what is asked again and what takes long
 *
 * Which addresses belong to which page stands in `strategy-pages.json`, which `asked-by-pages.mjs` takes from the client
 * itself. A number in an address is that of the record with most behind it, in the company with most in its center.
 * Each address is asked with nothing kept, which is the first reader after a change, and then again `--runs` times,
 * which are the next ones; of both the middle is told. Beside the time: how long the processors worked, how many
 * statements ran, how often the one asked most was asked, how much memory it took and how large the answer is.
 *
 * A page is ready when its slowest answer is there, so that is what is held against its budget. The budgets are those of
 * `legal-cases.php`: 700 ms a list, 1000 ms one record with everything about it, 2000 ms what asks every register at once.
 *
 * It ends with 1 where an address breaks or answers with nothing it should have. A budget passed over is named, not hidden.
 */
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

ini_set('memory_limit', '512M');
putenv('CACHE_STORE='.(getenv('CACHE_STORE') ?: 'array'));

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = ['database' => 'premier_bench', 'runs' => 3, 'page' => '', 'json' => '', 'user' => 0, 'show' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');
require __DIR__.'/quiet.php';

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync', 'strategy'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

/** What the shell asks counts what waits in every company of the reader. */
const EVERY = 'strategy.(what opening the platform asks)';
/** What asks every register at once, and what shows one record. Everything else is a list. */
const WIDE = ['tower', 'portfolio', 'portfolioCompare', 'portfolioCapital', 'health', 'briefing', 'office', 'workspace', 'comingUp'];
const ONE = ['site', 'readPage', 'run', 'portfolioRecord', 'request', 'brand', 'find', 'watchlist', 'watched', 'presenceSite', 'rival', 'entry', 'market', 'partner', 'opportunity', 'paper', 'guardian', 'incident', 'plan', 'analysis',
    'capitalOption', 'boardSession', 'decision', 'brief', 'officer', 'brandScore', 'coverage', 'knowledge', 'onboarding', 'settings'];

$pages = json_decode((string) file_get_contents(__DIR__.'/strategy-pages.json'), true, flags: JSON_THROW_ON_ERROR);
$wanted = array_filter(explode(',', $options['page']));
$pages = array_filter($pages, static fn (string $page): bool => $wanted === [] || array_filter($wanted, static fn (string $one): bool => str_contains($page, $one)) !== [], ARRAY_FILTER_USE_KEY);

// ── The records under test ───────────────────────────────────────────────────────────────────

$one = static fn (string $sql, array $with = []): int|string|null => ($row = DB::selectOne($sql, $with)) === null ? null : $row->id;
$entity = $one('select legal_entity_id as id from strategy_opportunities group by 1 order by count(*) desc, 1 limit 1');

if ($entity === null) {
    fwrite(STDERR, "{$options['database']} holds nothing of the center: load tools/bench/strategy-records.php first.\n");
    exit(2);
}

$on = array_column(DB::select('select legal_entity_id as id from strategy_companies where is_on order by 1'), 'id');
/** Of this company the record the most others hang from, or the last one. */
$most = static fn (string $table, string $child, string $column): int|string|null => $one("select r.id from {$table} r where r.legal_entity_id = ? order by (select count(*) from {$child} c where c.{$column} = r.id) desc, r.id limit 1", [$entity]);
$last = static fn (string $table, string $and = 'true'): int|string|null => $one("select id from {$table} where legal_entity_id = ? and {$and} order by id desc limit 1", [$entity]);
$records = [
    'entity' => $entity,
    // One that is a competitor and a partner, because both pages show it. The research beside it adds changes to others.
    'party' => $one("select strategy_party_id as id from strategy_rival_changes c where legal_entity_id = ? group by 1 order by exists (select 1 from strategy_party_roles r where r.strategy_party_id = c.strategy_party_id
        and r.role in ('".implode("', '", PartnerDesk::ROLES)."')) desc, count(*) desc, 1 limit 1", [$entity]),
    'opportunity' => $most('strategy_opportunities', 'strategy_opportunity_signs', 'opportunity_id'), 'paper' => $most('strategy_papers', 'strategy_paper_versions', 'strategy_paper_id'),
    'plan' => $most('strategy_plans', 'strategy_plan_readings', 'strategy_plan_id'), 'decision' => $most('strategy_decisions', 'strategy_decision_steps', 'decision_id'),
    'session' => $most('strategy_board_sessions', 'strategy_board_voices', 'session_id'), 'incident' => $most('strategy_incidents', 'strategy_incident_steps', 'incident_id'),
    'brief' => $last('strategy_briefs', "kind = 'weekly'"), 'run' => $most('strategy_research_runs', 'strategy_research_steps', 'strategy_research_run_id'), 'analysis' => $most('strategy_analyses', 'strategy_analysis_items', 'strategy_analysis_id'),
    'brand' => $last('strategy_brands'), 'find' => $last('strategy_finds'), 'watchlist' => $most('strategy_watchlists', 'strategy_watch_items', 'strategy_watchlist_id'), 'item' => $last('strategy_watch_items'),
    'place' => $most('strategy_presence_places', 'strategy_site_checks', 'strategy_presence_place_id'), 'option' => $last('strategy_capital_options'), 'market' => $last('strategy_markets'), 'entry' => $last('strategy_market_entries'),
    'guardian' => $one('select guardian as id from strategy_guardians where legal_entity_id = ? order by (select count(*) from strategy_guard_runs r where r.guardian_id = strategy_guardians.id) desc limit 1', [$entity]),
    'host' => $one('select research_host_id as id from research_pages group by 1 order by count(*) desc, 1 limit 1'), 'page' => $one('select research_page_id as id from research_page_versions group by 1 order by count(*) desc, 1 limit 1'),
    'record' => $one('select min(id) as id from strategy_group_views'), 'approval' => $one("select max(id) as id from approvals where legal_entity_id = ? and operation like 'strategy.%'", [$entity]),
    'meeting' => $last('strategy_meetings'), 'gap' => $last('strategy_market_gaps'), 'advice' => $last('strategy_presence_advice'), 'offer' => $last('strategy_offers'), 'asset' => $last('strategy_assets'),
];

/** The address with this database's records in it, or the name of what there is none of. */
$filled = static function (string $address) use ($records, $entity, $on): array {
    $missing = null;
    [$where, $question] = [...explode('?', $address, 2), ''];
    $where = (string) preg_replace_callback('/\{(\w+)\??\}/', static function (array $m) use ($records, &$missing): string {
        $missing = isset($records[$m[1]]) ? $missing : $m[1];

        return (string) ($records[$m[1]] ?? 0);
    }, $where);
    // Another company of the group, or several, are those of this database.
    $question = (string) preg_replace(['/\b(entities(?:\[\])?=)[\d,]+/', '/\b(entity=)\d+/', '/\b(place=)\d+/'], ['${1}'.implode(',', $on), '${1}'.$entity, '${1}'.$records['place']], $question);

    return [$where.($question === '' ? '' : '?'.$question), $missing];
};

// ── Asked ────────────────────────────────────────────────────────────────────────────────────

$user = $options['user'] > 0 ? User::query()->findOrFail($options['user']) : User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail();
$token = $user->createToken('benchmark-'.bin2hex(random_bytes(4)));
register_shutdown_function(static fn () => $token->accessToken->delete());
$kernel = $app->make(HttpKernel::class);

$heard = null;
DB::listen(static function ($query) use (&$heard): void {
    if ($heard !== null) {
        $heard[$query->sql] ??= [0, 0.0];
        $heard[$query->sql][0]++;
        $heard[$query->sql][1] += $query->time;
    }
});

$answering = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;
$worked = static function () use ($answering): float {
    $here = getrusage();

    return (int) @file_get_contents("/proc/{$answering}/schedstat") / 1e6 + ($here['ru_utime.tv_sec'] + $here['ru_stime.tv_sec']) * 1000 + ($here['ru_utime.tv_usec'] + $here['ru_stime.tv_usec']) / 1000;
};

$ask = static function (string $address) use ($app, $kernel, $token, $worked, &$heard): array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();
    $request = Request::create($address, 'GET', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken]);
    gc_collect_cycles();
    memory_reset_peak_usage();
    [$heard, $held, $before, $started] = [[], memory_get_usage(), $worked(), hrtime(true)];
    $answer = $kernel->handle($request);
    $ms = (hrtime(true) - $started) / 1e6;
    $asked = $heard;
    $heard = null;
    $request->route()?->flushController();

    return [
        'ms' => $ms, 'work' => $worked() - $before, 'statements' => array_sum(array_column($asked, 0)), 'again' => $asked === [] ? 0 : max(array_column($asked, 0)),
        'mb' => (memory_get_peak_usage() - $held) / 1048576, 'kb' => strlen((string) $answer->getContent()) / 1024, 'status' => $answer->getStatusCode(), 'asked' => $asked,
    ];
};

$middle = static function (array $of): float {
    sort($of);

    return round($of[intdiv(count($of), 2)], 1);
};

$runs = max(1, (int) $options['runs']);
$addresses = array_values(array_unique(array_merge(...array_values($pages))));
$told = $broken = $without = [];
// The classes of the application are read once, and by no reader.
$ask($filled($addresses[0])[0]);

foreach ($addresses as $address) {
    if ($options['show'] !== '' && ! str_contains($address, $options['show'])) {
        continue;
    }

    [$where, $missing] = $filled($address);

    if ($missing !== null) {
        $without[$address] = $missing;

        continue;
    }

    $first = $next = [];

    for ($run = 0; $run < $runs; $run++) {
        Cache::flush();
        $first[] = $ask($where);
        $next[] = $ask($where);
    }

    if ($first[0]['status'] !== 200) {
        $broken[$address] = $first[0]['status'].' '.$where;

        continue;
    }

    $told[$address] = [
        'first' => $middle(array_column($first, 'ms')), 'next' => $middle(array_column($next, 'ms')), 'work' => round(min(array_column($first, 'work')), 1), 'work_next' => round(min(array_column($next, 'work')), 1),
        'statements' => $first[0]['statements'], 'statements_next' => $next[0]['statements'], 'again' => $first[0]['again'], 'mb' => round(max(array_column($first, 'mb')), 1), 'kb' => round($first[0]['kb'], 1),
    ];

    if ($options['show'] !== '') {
        printf("\n%s\n", $where);
        uasort($first[0]['asked'], static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        foreach (array_slice($first[0]['asked'], 0, (int) (getenv('LINES') ?: 6), true) as $sql => [$times, $took]) {
            printf("  %6.1f ms  %3d ×  %s\n", $took, $times, mb_substr((string) preg_replace('/\s+/', ' ', $sql), 0, (int) (getenv('WIDE') ?: 330)));
        }
    }
}

// ── Page by page ─────────────────────────────────────────────────────────────────────────────

$short = static fn (string $address): string => str_replace(['/api/v1/strategy/companies/{entity}/', '/api/v1/strategy/', '/api/v1/'], ['', '', '/'], $address);
printf("\n%-30s %8s %8s %8s %8s %6s %6s %5s  %s\n", 'page', 'first', 'next', 'together', 'budget', 'stmts', 'again', 'MB', 'slowest answer');
$over = $byPage = [];

// What the application asks once, when it is opened, is a row of its own.
$asked = array_count_values(array_merge(...array_values(json_decode((string) file_get_contents(__DIR__.'/strategy-pages.json'), true))));
$shell = array_keys(array_filter($asked, static fn (int $times): bool => $times > 60));
$pages = [EVERY => $shell, ...array_map(static fn (array $asks): array => array_values(array_diff($asks, $shell)), $pages)];

foreach ($pages as $page => $asks) {
    $of = array_intersect_key($told, array_flip($asks));

    if ($of === []) {
        continue;
    }

    $name = substr($page, 9);
    $budget = in_array($name, WIDE, true) ? 2000 : ($page === EVERY || in_array($name, ONE, true) ? 1000 : 700);
    uasort($of, static fn (array $a, array $b): int => $b['first'] <=> $a['first']);
    $byPage[$page] = [
        'budget' => $budget, 'first' => reset($of)['first'], 'next' => max(array_column($of, 'next')), 'together' => round(array_sum(array_column($of, 'first')), 1), 'addresses' => count($of),
        'statements' => array_sum(array_column($of, 'statements')), 'again' => max(array_column($of, 'again')), 'mb' => max(array_column($of, 'mb')), 'slowest' => $short((string) array_key_first($of)),
    ];
    $is = $byPage[$page];
    $over += $is['first'] > $budget || $is['next'] > $budget ? [$page => $is] : [];
    printf("%-30s %8.0f %8.0f %8.0f %8d %6d %6d %5.0f  %s%s\n", $name, $is['first'], $is['next'], $is['together'], $budget, $is['statements'], $is['again'], $is['mb'], mb_substr($is['slowest'], 0, 60), isset($over[$page]) ? '  OVER' : '');
}

printf("\n%d pages, %d addresses, %d over the budget; load of the machine %.1f\n", count($byPage), count($told), count($over), sys_getloadavg()[0]);

foreach ($without as $address => $what) {
    printf("  not asked, there is no %s: %s\n", $what, $short($address));
}

foreach ($broken as $address => $what) {
    printf("  BROKEN %s: %s\n", $short($address), mb_substr($what, 0, 150));
}

if ($options['json'] !== '') {
    file_put_contents($options['json'], json_encode(['database' => $options['database'], 'runs' => $runs, 'load' => sys_getloadavg()[0], 'pages' => $byPage, 'addresses' => $told], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}

exit($broken === [] ? 0 : 1);
