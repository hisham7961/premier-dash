#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What every view and page of the Enterprise Connectivity & Operational Intelligence Center costs to open, as
 * `workforce-pages.php` says it of the workforce center: the same harness (`pages-asked.php`), the same columns, and
 * the middle and the 95th of several runs instead of the middle alone.
 *
 *   php tools/bench/center7-pages.php --database=pd_speed --runs=10 --json=storage/bench/center7.json
 *   php tools/bench/center7-pages.php --database=pd_speed --show=/views/facts      # what one address asks
 *   php tools/bench/center7-pages.php --database=pd_speed --page=views             # only the addresses whose name holds this
 *   DB_JIT=on php tools/bench/center7-pages.php --database=pd_speed                # with PostgreSQL making programs of our questions
 *
 * Every GET address of the center is taken from the router itself, so none is forgotten when one is added. What stands
 * in for `{entity}`, `{account}`, `{view}` and the rest is found by asking the list or the record it belongs to, so the
 * records measured are those of the company with most behind it, whatever world it is run over. An address for which
 * there is no record is named at the end and not counted.
 *
 * The aims of the brief: a list 700 ms, one record 1,000, what asks every register at once 2,000, the next reader 700,
 * and at most 90 questions of the database. It ends with 1 where an address breaks.
 */
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

require __DIR__.'/pages-asked.php';

$asked = new PagesAsked(['database' => 'pd_speed', 'runs' => 10, 'page' => '', 'json' => '', 'user' => 0, 'show' => '', 'entity' => 0, 'reader' => 'owner'], ['hooks']);
$options = $asked->options;
Queue::fake();

/** What asks every register at once; everything else is a list, or one record where its address ends in a name. */
const WIDE = ['views', 'views/facts', 'views/figures', 'views/what-if', 'center', 'center/hub-health'];
const BUDGET_LIST = 700;
const BUDGET_ONE = 1000;
const BUDGET_WIDE = 2000;
const MOST_QUESTIONS = 90;

// ── The center has to be on, and one company of it has to have most in it ─────────────────────

$owner = App\Models\User::query()->where('is_owner', true)->orderBy('id')->firstOrFail();
$switch = app(EnterpriseSwitch::class);

if (! $switch->isOn()) {
    fwrite(STDERR, "The center is off in {$options['database']}: turning it on to measure its pages.\n");
    $switch->turn(null, true, $owner, 'measuring the speed of the center');
}

$entity = $options['entity'] ?: (int) (DB::selectOne('select legal_entity_id as id from connect_accounts group by legal_entity_id order by count(*) desc, 1 limit 1')->id ?? 0);

if ($entity > 0 && ! $switch->isOnFor($entity)) {
    fwrite(STDERR, "The center is off for company {$entity}: turning it on to measure its pages.\n");
    $switch->turn(App\Models\LegalEntity::query()->withoutGlobalScopes()->findOrFail($entity), true, $owner, 'measuring the speed of the center');
}

if ($entity === 0) {
    fwrite(STDERR, "{$options['database']} holds no company with an account of the center.\n");
    exit(2);
}

// ── Every GET address of the center, the ones with least to fill in first ─────────────────────

$routes = [];

foreach (Route::getRoutes()->getRoutes() as $route) {
    if (in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'api/v1/enterprise/')) {
        $routes[] = $route->uri();
    }
}

$routes = array_values(array_unique($routes));
usort($routes, static fn (string $a, string $b): int => [substr_count($a, '{'), strlen($a)] <=> [substr_count($b, '{'), strlen($b)]);
// What was asked for is read over the addresses once the views have their own names, below, and not here: a view is
// only known by its name once the server has told it.

/** What stands in for a name in an address. `entity` is known; the rest is asked for. */
$records = ['entity' => $entity];

/** The first thing with an id under a key of this name, anywhere in an answer. */
$findIn = static function (mixed $tree, string $key) use (&$findIn): int|string|null {
    if (! is_array($tree)) {
        return null;
    }

    foreach ($tree as $name => $under) {
        if ($name === $key && is_array($under)) {
            $first = array_values(array_filter($under, is_array(...)))[0] ?? null;
            $found = is_array($first) ? ($first['id'] ?? $first['key'] ?? $first['name'] ?? null) : (is_scalar($under[0] ?? null) ? $under[0] : null);

            if ($found !== null) {
                return is_scalar($found) ? $found : null;
            }
        }

        $deeper = $findIn($under, $key);

        if ($deeper !== null) {
            return $deeper;
        }
    }

    return null;
};

/** The first id of a list answer. */
$firstOf = static function (string $where) use ($asked): int|string|null {
    $answer = $asked->ask($where);

    if (! in_array($answer['status'], [200, 201, 202], true)) {
        return null;
    }

    $said = json_decode($answer['said'], true);
    $rows = $said['data'] ?? $said;
    $rows = is_array($rows) && isset($rows['data']) && is_array($rows['data']) ? $rows['data'] : $rows;
    $first = is_array($rows) ? (array_values(array_filter($rows, is_array(...)))[0] ?? null) : null;

    return is_array($first) ? ($first['id'] ?? $first['key'] ?? $first['view'] ?? null) : null;
};

/** What an address asks for beside its companies, where a form request wants it. */
const BESIDES = [
    'api/v1/enterprise/views/facts' => 'figure={figure}',
    'api/v1/enterprise/views/what-if/scenarios/compare' => 'scenarios[]={scenario}',
];

/** The address with what is known put into it, and the name of the first thing there is none of. */
$filled = static function (string $uri) use (&$records, $entity): array {
    $missing = null;
    $put = static function (string $text) use (&$records, &$missing): string {
        return (string) preg_replace_callback('/\{(\w+)\??\}/', static function (array $m) use (&$records, &$missing): string {
            isset($records[$m[1]]) || $missing = $m[1];

            return (string) ($records[$m[1]] ?? 0);
        }, $text);
    };
    $where = '/'.$put($uri);
    $question = array_filter([str_contains($where, '/views') ? 'companies[]='.$entity : '', isset(BESIDES[$uri]) ? $put(BESIDES[$uri]) : '']);

    return [$where.($question === [] ? '' : '?'.implode('&', $question)), $missing];
};

/**
 * What stands in for a name, found by asking what it belongs to: the list of the same address without its last name,
 * or, where there is none, the record above it, where a key of that name is looked for.
 */
$resolve = static function (string $uri) use (&$records, $filled, $firstOf, $findIn, $asked): void {
    preg_match_all('/\{(\w+)\??\}/', $uri, $names);

    foreach ($names[1] as $name) {
        if (isset($records[$name])) {
            continue;
        }

        $above = preg_replace('#/\{'.$name.'\??\}.*$#', '', $uri);
        [$where, $missing] = $filled($above, $records);

        if ($missing !== null) {
            continue;
        }

        $found = $firstOf($where);

        if ($found === null) {
            // No list of its own: the record above is asked, and a key of this name is looked for in it.
            $answer = $asked->ask($where);
            $said = in_array($answer['status'], [200, 201, 202], true) ? json_decode($answer['said'], true) : null;
            $found = $said === null ? null : ($findIn($said, $name.'s') ?? $findIn($said, $name));
        }

        $found === null || $records[$name] = $found;
    }
};

// ── Measuring ────────────────────────────────────────────────────────────────────────────────

/** @param list<float> $of */
$at = static function (array $of, float $part): float {
    sort($of);
    $place = (int) ceil($part * count($of)) - 1;

    return round($of[max(0, min(count($of) - 1, $place))], 1);
};

$kind = static function (string $uri): string {
    $short = str_replace(['api/v1/enterprise/', 'companies/{entity}/'], '', $uri);
    // A view of the center is a page that asks every register it names at once.
    $isView = str_starts_with($short, 'views/') && ! str_contains($short, '{') && str_contains($short, '.');

    return in_array($short, WIDE, true) || $isView ? 'wide' : (str_ends_with($uri, '}') || str_ends_with($uri, '}/look') || str_ends_with($uri, '}/trace') ? 'one' : 'list');
};
$budget = static fn (string $uri): int => match ($kind($uri)) { 'wide' => BUDGET_WIDE, 'one' => BUDGET_ONE, default => BUDGET_LIST };
$short = static fn (string $uri): string => str_replace(['api/v1/enterprise/', 'companies/{entity}/'], ['', ''], $uri);

$runs = max(2, (int) $options['runs']);
$told = $broken = $without = [];
printf("center over %s, company %d, %d runs an address, load of the machine %.2f\n", $options['database'], $entity, $runs, sys_getloadavg()[0]);

// Every view of the center is a page of its own, so `views/{view}` stands once for each the server lists.
$views = [];
$list = $asked->ask('/api/v1/enterprise/views?companies[]='.$entity);

if (in_array($list['status'], [200, 201, 202], true)) {
    $said = json_decode($list['said'], true) ?? [];

    foreach ($said['data']['views'] ?? [] as $one) {
        is_array($one) && is_string($one['key'] ?? null) && $views[$one['key']] = true;
    }
    $views === [] || printf("%d views are told by the server\n", count($views));
}

if ($views !== [] && in_array('api/v1/enterprise/views/{view}', $routes, true)) {
    $routes = array_merge(
        array_values(array_diff($routes, ['api/v1/enterprise/views/{view}'])),
        array_map(static fn (string $view): string => 'api/v1/enterprise/views/'.$view, array_keys($views)),
    );
}

$routes = array_values(array_filter($routes, static fn (string $uri): bool => $options['page'] === '' || str_contains($uri, (string) $options['page'])));

foreach ($routes as $uri) {
    $resolve($uri);
    [$where, $missing] = $filled($uri);

    if ($missing !== null) {
        $without[$uri] = $missing;

        continue;
    }

    $first = $next = [];

    for ($run = 0; $run < $runs; $run++) {
        Cache::flush();
        $first[] = $asked->ask($where);
        $next[] = $asked->ask($where);
    }

    if (! in_array($first[0]['status'], [200, 201, 202], true)) {
        $broken[$uri] = $first[0]['status'].' '.mb_substr((string) $first[0]['said'], 0, 160);

        continue;
    }

    $told[$uri] = [
        'where' => $where, 'kind' => $kind($uri), 'budget' => $budget($uri),
        'first_p50' => $at(array_column($first, 'ms'), 0.5), 'first_p95' => $at(array_column($first, 'ms'), 0.95),
        'next_p50' => $at(array_column($next, 'ms'), 0.5), 'next_p95' => $at(array_column($next, 'ms'), 0.95),
        'statements' => $first[0]['statements'], 'statements_next' => $next[0]['statements'], 'again' => $first[0]['again'],
        'mb' => round(max(array_column($first, 'mb')), 1), 'kb' => round($first[0]['kb'], 1),
        'rows' => $asked->rows(fn (): array => $asked->ask($where)),
    ];
}

// ── What it came to ──────────────────────────────────────────────────────────────────────────

uasort($told, static fn (array $a, array $b): int => $b['first_p95'] <=> $a['first_p95']);
printf("\n%-54s %5s %8s %8s %8s %8s %6s %6s %5s %8s %7s\n", 'address', 'kind', 'first50', 'first95', 'next50', 'next95', 'stmts', 'again', 'MB', 'rows', 'KB');
$over = $tooMany = [];

foreach ($told as $uri => $is) {
    $isOver = $is['first_p95'] > $is['budget'] || $is['next_p95'] > BUDGET_LIST;
    $isOver && $over[$uri] = $is;
    $is['statements'] > MOST_QUESTIONS && $tooMany[$uri] = $is;
    printf("%-54s %5s %8.0f %8.0f %8.0f %8.0f %6d %6d %5.0f %8d %7.0f%s%s\n", mb_substr($short($uri), 0, 53), $is['kind'], $is['first_p50'], $is['first_p95'], $is['next_p50'], $is['next_p95'],
        $is['statements'], $is['again'], $is['mb'], $is['rows'], $is['kb'], $isOver ? '  OVER' : '', isset($tooMany[$uri]) ? '  ASKS' : '');
}

printf("\n%d addresses, %d over their aim, %d asking more than %d questions; load of the machine %.2f\n", count($told), count($over), count($tooMany), MOST_QUESTIONS, sys_getloadavg()[0]);

foreach ($without as $uri => $what) {
    printf("  not asked, there is no %s: %s\n", $what, $short($uri));
}

foreach ($broken as $uri => $what) {
    printf("  BROKEN %s: %s\n", $short($uri), $what);
}

if ($options['json'] !== '') {
    file_put_contents((string) $options['json'], json_encode([
        'database' => $options['database'], 'entity' => $entity, 'runs' => $runs, 'jit' => getenv('DB_JIT') ?: 'off',
        'load' => sys_getloadavg()[0], 'addresses' => $told, 'without' => $without, 'broken' => $broken,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}

exit($broken === [] ? 0 : 1);
