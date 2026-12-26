#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Ask every address of the release before, as every kind of reader, and write down what each was given.
 *
 *   php tools/release/ask.php --backend=DIRECTORY --database=NAME --offers=FILE --out=FILE [--readers | --as=ACCOUNTS] [--same=FILE] [--only=PIECE] [--at=MOMENT]
 *
 * It is run twice over one installation: by the release before, and by this one once the installation
 * has been brought to it. `compare.py` then names what the first gave and the second does not: an address
 * that opens to somebody no more, a field that is missing, a figure that is withheld. `walk.sh` does all
 * of it.
 *
 * `--readers` makes the people who ask, and belongs to the first run. They are an owner, another who
 * reads Arabic, one person for each role that ships, one who was given every permission by hand and owns
 * nothing, one who was given none, and for each address one who holds exactly what it asks for. Who could
 * open something and now cannot is seen only by asking as them. Each of them also keeps what they may: a
 * dashboard, a report on a schedule, a scenario, a budget.
 *
 * What reads is asked with a period and the few words its page would send. What writes is asked with
 * nothing in it, and taken back: a refusal for want of a right comes before one for want of a value, so
 * the first is seen and nothing is done. A record that stands in an address is the reader's own where it
 * is somebody's, and else the oldest there is. `--same` names the answers of the first run, and asks for
 * the records it asked for. `--only` asks the addresses with these words in them and no others, once one
 * of them was mended for instance. The first answers are given whole then too: an address they do not
 * name is asked for another record, which may well answer otherwise.
 *
 * `--as=1,12,16` asks only what reads, as these accounts of the installation, and keeps each answer whole:
 * `compare.py --exact` holds two of those against each other word by word. `--at=2026-12-26T06:00:00Z` lets
 * the clock stand still, so that the second run is asked at the moment of the first.
 *
 * Not for an installation somebody uses: it makes accounts that open everything.
 */

use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

$options = getopt('', ['backend:', 'database:', 'offers:', 'out:', 'only:', 'same:', 'readers', 'as:', 'at:']);

foreach (['backend', 'database', 'offers', 'out'] as $needed) {
    isset($options[$needed]) || exit("Missing --{$needed}. The head of this file says how it is asked.\n");
}

$offers = json_decode((string) file_get_contents($options['offers']), true, flags: JSON_THROW_ON_ERROR);
// What is under no version is the browser's own: the page itself, the desk of the queues, a health check.
$offers['addresses'] = array_filter($offers['addresses'], static fn (string $address): bool => str_contains($address, ' v1/') && (! isset($options['as']) || str_starts_with($address, 'GET ')), ARRAY_FILTER_USE_KEY);
$same = isset($options['same']) ? json_decode((string) file_get_contents($options['same']), true, flags: JSON_THROW_ON_ERROR) : [];
$backend = (string) realpath($options['backend']);

// Nothing that other work on this machine shares, and nothing that leaves it.
foreach ([
    'DB_DATABASE' => $options['database'], 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'null',
    'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null', 'ODOO_PROVIDER' => 'mock', 'BROADCAST_CONNECTION' => 'null', 'APP_DEBUG' => 'true',
] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// What breaks here ends this with an error, for the script that runs it.
restore_exception_handler();
config(['queue.connections.null' => ['driver' => 'null']]);
Http::preventStrayRequests();

if (isset($options['at'])) {
    Carbon::setTestNow($options['at']);
    CarbonImmutable::setTestNow($options['at']);
}

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync', 'login', 'password-verify', 'two-factor'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

/* What is asked. */

$company = (int) DB::table('companies')->min('id');
$product = (int) DB::table('sales_order_items')->where('company_id', $company)->min('product_id');
$currency = (string) DB::table('companies')->where('id', $company)->value('currency_code');
$until = (string) DB::table('invoices')->max('invoice_date');
$from = date('Y-m-d', (int) strtotime($until.' -90 days'));
$sales = ['metrics' => ['revenue', 'order_count'], 'dimensions' => ['company'], 'range' => 'custom', 'start' => $from, 'end' => $until, 'visualisation' => 'bar'];
$cheaper = ['assumptions' => [['lever' => 'selling_price', 'change_percent' => '-10'], ['lever' => 'sales_volume', 'change_percent' => '5']]];
$year = date('Y');

/** Every address is asked for this period of the oldest company, */
$period = ['range' => 'custom', 'start' => $from, 'end' => $until, 'companies' => [$company], 'metrics' => ['revenue'], 'metric' => 'revenue', 'dimension' => 'product', 'limit' => 10];

/** and these with what else they answer nothing without. */
$words = [
    'GET v1/analytics/reorder/decisions/history' => ['company' => $company, 'product' => $product],
    'GET v1/analytics/what-if' => $cheaper,
    'POST v1/analytics/what-if' => [...$period, ...$cheaper],
    'POST v1/statistics/explore' => [...$period, 'definition' => $sales],
    'GET v1/search' => ['q' => 'in'],
] + array_fill_keys(
    array_map(static fn (string $of): string => 'GET v1/legal/entities/{entity}/'.$of, ['penalty-exposure', 'penalty-forecast', 'risk-heatmap', 'tax-position']),
    ['from' => $from, 'to' => $until],
);

/** What each reader keeps, where they may. */
$kept = [
    'v1/dashboards' => ['name' => 'Kept', 'template' => 'executive'],
    'v1/saved-analyses' => ['name' => 'Kept', 'definition' => $sales],
    'v1/reports/saved' => ['name' => 'Kept', 'report' => 'sales_by_product', 'dimensions' => ['brand'], 'range' => 'last_month', 'visualisation' => 'bar'],
    'v1/reports/schedules' => ['name' => 'Kept', 'report' => 'sales_by_product', 'format' => 'csv', 'cadence' => 'daily', 'hour' => 7],
    'v1/analytics/what-if/scenarios' => ['name' => 'Kept', ...$cheaper],
    'v1/analytics/cash-flow/assumptions' => ['company' => $company, 'direction' => 'inflow', 'label' => 'Kept', 'amount' => '100', 'amount_currency' => $currency, 'expected_on' => date('Y-m-d', strtotime('+20 days'))],
    'v1/analytics/reorder/decisions' => ['company' => $company, 'product' => $product, 'status' => 'rejected'],
    'v1/budgets' => ['company_id' => $company, 'measure' => 'operating_expenses', 'scope' => 'company', 'member_key' => (string) $company, 'period_type' => 'month', 'period_start' => date('Y-m-01', (int) strtotime($until)), 'amount' => '1000', 'currency_code' => $currency],
    'v1/budgets/plans' => ['company_id' => $company, 'name' => 'Kept', 'measure' => 'revenue', 'scope' => 'company', 'member_key' => (string) $company, 'fiscal_year' => $year, 'cadence' => 'annual', 'amount' => '10000', 'currency_code' => $currency],
    'v1/targets' => ['company_id' => $company, 'metric' => 'net_invoiced_sales', 'period_type' => 'month', 'period_start' => date('Y-m-01', (int) strtotime($until)), 'target_amount' => '250000', 'currency_code' => $currency],
];

/* Who asks. */

const IN_ARABIC = 'the owner, in Arabic';

/** The permissions an address asks for: the first of them where it says that one of several is enough. */
$asked = static fn (array $asks): array => array_values(array_map(
    static fn (string $gate): string => explode('|', substr($gate, 11))[0],
    array_filter($asks, static fn (string $gate): bool => str_starts_with($gate, 'permission:')),
));

/** A permission that refines another opens nothing without that one. */
$whole = static function (array $held): array {
    for ($at = 0; $at < count($held); $at++) {
        $parent = Permissions::refines($held[$at]);

        if ($parent !== null && ! in_array($parent, $held, true)) {
            $held[] = $parent;
        }
    }

    sort($held);

    return $held;
};

$token = static fn (string $name): string => hash('sha256', 'a reader of tools/release/ask.php: '.$name);
$kernel = $app->make(HttpKernel::class);

$ask = static function (string $verb, string $uri, string $reader, array $says = [], bool $keep = false) use ($app, $kernel, $token): array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();
    DB::beginTransaction();

    try {
        $response = $kernel->handle(Request::create('/api/'.$uri.($verb === 'GET' ? '?'.http_build_query($says) : ''), $verb, server: [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token($reader), 'HTTP_X_LOCALE' => $reader === IN_ARABIC ? 'ar' : 'en', 'CONTENT_TYPE' => 'application/json',
        ], content: $verb === 'GET' ? null : json_encode($says === [] ? new stdClass : $says)));
        $keep && $response->isSuccessful() && DB::commit();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    } catch (Throwable $broke) {
        return [599, ['error' => $broke::class, 'message' => $broke->getMessage()]];
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
    }
};

if (isset($options['readers'])) {
    $readers = ['the owner' => ['is_owner' => true], IN_ARABIC => ['is_owner' => true, 'locale' => 'ar'], 'every permission' => [], 'no permission' => []];
    $held = ['every permission' => Permissions::all()];

    foreach (Roles::catalogue() as $key => $role) {
        if ($role['permissions'] !== '*') {
            $readers["the role {$key}"] = ['role_id' => DB::table('roles')->where('key', $key)->value('id')];
        }
    }

    foreach ($offers['addresses'] as ['asks' => $asks]) {
        if (($keys = $whole($asked($asks))) !== []) {
            $readers[$name = 'only '.implode(' ', $keys)] = [];
            $held[$name] = $keys;
        }
    }

    $companies = DB::table('companies')->pluck('id');
    $permissions = DB::table('permissions')->pluck('id', 'key');
    DB::table('personal_access_tokens')->where('name', 'ask')->delete();
    DB::table('users')->where('username', 'like', 'ask-%')->delete();

    foreach ($readers as $name => $is) {
        $user = DB::table('users')->insertGetId([
            'name' => $name, 'username' => 'ask-'.substr($token($name), 0, 20), 'password' => '!', 'locale' => 'en', 'created_at' => now(), 'updated_at' => now(), ...$is,
        ]);

        DB::table('user_company_access')->insert($companies->map(static fn (int $id): array => ['user_id' => $user, 'company_id' => $id])->all());
        DB::table('permission_user')->insert(array_map(static fn (string $key): array => ['user_id' => $user, 'permission_id' => $permissions[$key], 'granted' => true], $held[$name] ?? []));
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => (new User)->getMorphClass(), 'tokenable_id' => $user, 'name' => 'ask', 'token' => hash('sha256', $token($name)),
            'abilities' => '["*"]', 'reauth_confirmed_at' => '2037-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // The oldest legal entity is made the company's that is asked for, or nobody but an owner may open it.
    DB::table('legal_entity_companies')->where('id', DB::table('legal_entity_companies')->where('legal_entity_id', DB::table('legal_entities')->min('id'))->min('id'))
        ->update(['company_id' => $company, 'link_state' => 'verified', 'verified_by' => $user, 'verified_at' => now()]);

    // The database lets an invented time zone stand, and the platform never took one.
    foreach (DB::select("select table_name as of, column_name as at from information_schema.columns where table_schema = 'public' and column_name ~ '(^|_)(time)?zone$'") as $zone) {
        DB::table($zone->of)->whereNotNull($zone->at)->whereNotIn($zone->at, timezone_identifiers_list())->update([$zone->at => 'UTC']);
    }

    foreach ($kept as $uri => $what) {
        $made = array_map(static fn (string $name): array => $ask('POST', $uri, $name, $what, true), array_keys($readers));
        $said = array_count_values(array_map(static fn (array $one): string => $one[0].' '.($one[1]['message'] ?? 'kept'), $made));
        printf("%s: %s\n", $uri, implode(', ', array_map(static fn (string $answer, int $times): string => "{$times} times {$answer}", array_keys($said), $said)));
    }

    // Of what only the platform makes for somebody, each reader has a copy of the one that is there.
    foreach (['ai_conversations', 'ai_attachments', 'report_exports', 'notifications'] as $table) {
        $one = (array) DB::table($table)->orderBy('id')->first();

        foreach ($one === [] ? [] : DB::table('users')->where('username', 'like', 'ask-%')->pluck('id') as $user) {
            $unlike = array_map(static fn (string $value): string => substr($value.'-'.$user, 0, 64), array_filter(array_intersect_key($one, ['download_token' => 1, 'dedupe_key' => 1])));
            DB::table($table)->insert(['user_id' => $user] + $unlike + array_diff_key($one, ['id' => 1]));
        }
    }
}

$people = DB::table('users')->where('username', 'like', 'ask-%')->orderBy('id')->pluck('id', 'name')->all();

if (isset($options['as'])) {
    $people = [];

    foreach (array_map(intval(...), explode(',', $options['as'])) as $id) {
        $people[$name = "account {$id}"] = $id;
        DB::table('personal_access_tokens')->updateOrInsert(['token' => hash('sha256', $token($name))], [
            'tokenable_type' => (new User)->getMorphClass(), 'tokenable_id' => $id, 'name' => 'ask',
            'abilities' => '["*"]', 'reauth_confirmed_at' => '2037-01-01', 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01',
        ]);
    }
}

/* Which record stands in an address. */

/** The table of a name that the action takes as a number or a word. */
$tables = [
    'order' => 'sales_orders', 'customer' => 'partners', 'supplier' => 'partners', 'entity' => 'legal_entities', 'pack' => 'country_packs',
    'version' => 'country_pack_versions', 'act' => 'legal_governance_acts', 'rule' => 'legal_rules', 'source' => 'legal_sources', 'case' => 'legal_cases',
    'scenario' => 'what_if_scenarios', 'conversation' => 'ai_conversations', 'attachment' => 'ai_attachments', 'export' => 'report_exports',
];
$word = ['report' => 'sales_by_product', 'panel' => 'product_ranking', 'batch' => '00000000-0000-0000-0000-000000000000', 'token' => 'nobody-was-given-this'];
$ties = [];

// Of several ties to one table the first counts: whose a record is stands before who has touched it since.
foreach (DB::select("select c.conrelid::regclass::text as on_table, a.attname as by, c.confrelid::regclass::text as to_table from pg_constraint c join pg_attribute a on a.attrelid = c.conrelid and a.attnum = any (c.conkey) where c.contype = 'f' and cardinality(c.conkey) = 1 order by a.attnum") as $tie) {
    $ties[$tie->on_table][$tie->to_table] ??= $tie->by;
}

/** The address with a record for each name in it: one of the record before it, of the company asked for, or of the reader. */
$filled = static function (string $path, array $kinds, int $reader) use ($tables, $word, $ties, $company): string {
    $chosen = ['companies' => $company, 'users' => $reader];

    return (string) preg_replace_callback('/\{(\w+)\??\}/', static function (array $name) use (&$chosen, $kinds, $tables, $word, $ties): string {
        $class = $kinds[$name[1]] ?? null;
        $table = $class === null ? ($tables[$name[1]] ?? null) : (new $class)->getTable();

        if ($table === null || ! Schema::hasTable($table)) {
            return $word[$name[1]] ?? '1';
        }

        if ($table === 'companies') {
            return (string) $chosen['companies'];
        }

        $all = DB::table($table)->orderBy('id');

        // Whoever the oldest order was taken from, or given to: a partner of its own need be neither.
        if ($table === 'partners') {
            $order = DB::table($name[1] === 'supplier' ? 'purchase_orders' : 'sales_orders')->where('company_id', $chosen['companies'])->whereNotNull('partner_odoo_id')->orderBy('id')->first();

            return (string) $all->where('odoo_id', $order->partner_odoo_id ?? 0)->value('id');
        }

        foreach (array_intersect_key($ties[$table] ?? [], $chosen) as $to => $by) {
            $of = (clone $all)->where($by, $chosen[$to]);
            $all = $of->exists() ? $of : $all;
        }

        return (string) ($chosen[$table] = $all->value('id') ?? 1);
    }, $path);
};

/** The records an action takes, by the name each has in the address. */
$records = static function (Address $route): array {
    $kinds = [];

    foreach ($route->signatureParameters() as $parameter) {
        $type = $parameter->getType();
        $kinds[$parameter->getName()] = $type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class) ? $type->getName() : null;
    }

    return $kinds;
};

/* What an answer holds. */

/**
 * Everything an answer says, by the way that leads to it. The lines of a list are one, and what is
 * named by a number, a day or a currency is a list as well.
 */
$read = static function (mixed $value, string $at = '') use (&$read): array {
    if (! is_array($value)) {
        return [$at => [$value]];
    }

    $found = $at === '' ? [] : [$at => [$value === [] ? 'empty' : 'filled']];
    $list = preg_grep('/^(\d+|\d{4}-\d\d(-\d\d)?|[A-Z]{3})$/', array_map(strval(...), array_keys($value)), PREG_GREP_INVERT) === [];

    foreach ($value as $key => $inner) {
        foreach ($read($inner, $list ? $at.'[]' : ltrim($at.'.'.$key, '.')) as $way => $said) {
            $found[$way] = [...($found[$way] ?? []), ...$said];
        }
    }

    return $found;
};

/** The kinds of value a field was seen with. Of how sure a figure is, and why it is missing, the word itself. */
$kinds = static fn (string $way, array $said): string => implode(', ', array_unique(array_map(static fn (mixed $value): string => match (true) {
    $value === null => 'nothing',
    is_bool($value) => 'yes or no',
    in_array($value, ['empty', 'filled'], true), preg_match('/(^|\.)(state|reason)$/', $way) === 1 => (string) $value,
    default => is_string($value) && ! is_numeric($value) ? 'words' : 'number',
}, $said)));

/** What one reader was given: every field with its kinds, and of the owner's answers what each of them said. */
$given = static function (array $all, bool $values) use ($kinds): array {
    $fields = $said = [];

    foreach ($all as $way => $each) {
        $fields[$way] = $kinds((string) $way, $each);
        $said[$way] = count($each) > 3 ? [...array_slice($each, 0, 3), 'and '.count($each).' in all: '.md5(json_encode($each))] : $each;
    }

    return ['fields' => $fields] + ($values ? ['values' => $said] : []);
};

$routes = [];

foreach (Route::getRoutes()->getRoutes() as $route) {
    foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
        $routes[$verb.' '.preg_replace('#^api/#', '', $route->uri())] = $route;
    }
}

$answers = [];
$began = microtime(true);

foreach ($offers['addresses'] as $address => ['asks' => $asks]) {
    if (isset($options['only']) && ! str_contains($address, $options['only'])) {
        continue;
    }

    if (! isset($routes[$address])) {
        $answers[$address] = ['gone' => true];

        continue;
    }

    [$verb, $path] = explode(' ', $address, 2);
    $of = $records($routes[$address]);
    $only = 'only '.implode(' ', $whole($asked($asks)));

    foreach ($people as $reader => $id) {
        if (str_starts_with($reader, 'only ') && $reader !== $only) {
            continue;
        }

        $says = [...($verb === 'GET' ? $period : []), ...($words[$address] ?? [])];

        if (str_ends_with($path, 'scenarios/compare')) {
            $says['ids'] = [DB::table('what_if_scenarios')->where('user_id', $id)->min('id') ?? 1];
        }

        $at = $same[$address][$reader]['at'] ?? $filled($path, $of, $id);
        [$status, $body] = $ask($verb, $at, $reader, $says);
        $answers[$address][$reader] = ['at' => $at, 'status' => $status] + match (true) {
            isset($options['as']) => ['body' => $body],
            $status >= 400 => array_filter(['error' => $body['error'] ?? null, 'said' => $body['debug'] ?? $body['message'] ?? null]),
            $verb !== 'GET' && ! isset($words[$address]) => [],
            default => $given($read($body), $reader === 'the owner'),
        };
    }
}

file_put_contents($options['out'], json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
printf("%d addresses asked in %d seconds\n", count($answers), (int) (microtime(true) - $began));
