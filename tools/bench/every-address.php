#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Ask every address of the legal centre once, and say what it cost.
 *
 * `api.php` measures the requests somebody chose. This asks all the others: an address that breaks
 * once there are two records where the demonstration has one, that asks the database once for every
 * line it draws, or that sends a browser more than it can hold, shows here and in no test.
 *
 *   php tools/bench/every-address.php --database=premier_bench
 *   php tools/bench/every-address.php --database=premier_bench --path=entities --over=40
 *   php tools/bench/every-address.php --database=premier_bench --of=platform
 *
 * `--of=platform` asks the business pages and the administration too.
 * `--over` is how many statements one address may run before it is named, `--kb` how large its answer
 * may be. Only what reads is asked, never what changes anything.
 *
 * The number in an address is one that is on record, of the first legal entity where the record is
 * somebody's. An address no record could be found for is named as not asked. An answer of 5xx ends the
 * run with 1.
 */

use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Derived\DealingLine;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Support\OutwardRecords;
use App\Models\LegalDocumentLink;
use App\Models\Task;
use App\Models\User;
use App\Providers\Legal\RuleWorkings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

$options = ['database' => 'premier_bench', 'of' => 'legal', 'path' => '', 'user' => 0, 'over' => 60, 'kb' => 500];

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

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$one = static fn (string $sql): mixed => ((array) (DB::selectOne($sql) ?? ['x' => null]))['x'];
$entity = (int) $one('select min(legal_entity_id) as x from legal_entity_companies');
$company = (int) $one("select min(company_id) as x from legal_entity_companies where legal_entity_id = {$entity}");

/** Which table each foreign key leads to: `keys[table][column] = table`. A key of two columns is told by its own. */
$keys = [];

foreach (DB::select("select c.conrelid::regclass::text as of, a.attname as by, c.confrelid::regclass::text as to from pg_constraint c join pg_attribute a on a.attrelid = c.conrelid and a.attnum = any (c.conkey) join pg_attribute t on t.attrelid = c.confrelid and t.attnum = c.confkey[array_position(c.conkey, a.attnum)] where c.contype = 'f' and t.attname = 'id'") as $key) {
    $keys[$key->of][$key->by] = $key->to;
}

$columns = static function (string $table): array {
    static $known = [];

    return $known[$table] ??= DB::getSchemaBuilder()->getColumnListing($table);
};

/** The records a name in an address may stand for: those of the first legal entity, and where it has none, anybody's. */
$candidates = static function (string $table) use ($columns, $entity, $company): array {
    $of = array_filter(['legal_entity_id' => $entity, 'company_id' => $company], static fn (string $column): bool => in_array($column, $columns($table), true), ARRAY_FILTER_USE_KEY);
    $newest = static fn (array $where): array => DB::table($table)->where($where)->orderByDesc('id')->limit(6)->get()->all();

    return $newest(array_slice($of, 0, 1, true)) ?: $newest([]);
};

/** The record of one table that another one hangs from, however many steps up. */
$above = static function (string $table, object $row, string $wanted) use ($keys): mixed {
    $steps = [[$table, $row]];

    for ($far = 0; $steps !== [] && $far < 4; $far++) {
        $next = [];

        foreach ($steps as [$at, $held]) {
            foreach ($keys[$at] ?? [] as $column => $to) {
                if (($held->{$column} ?? null) === null) {
                    continue;
                }

                if ($to === $wanted) {
                    return $held->{$column};
                }

                $next[] = [$to, DB::table($to)->find($held->{$column})];
            }
        }

        $steps = array_values(array_filter($next, static fn (array $step): bool => $step[1] !== null));
    }

    return null;
};

// Whoever is bought from or sold to is named by the account and the number it has there.
$tradedWith = static fn (string $table): ?string => $one("select '=' || odoo_connection_id || ':' || partner_odoo_id as x from {$table} where company_id = {$company} and partner_odoo_id is not null order by id desc limit 1");

/**
 * What a name stands for where the action takes a number or a word and looks it up itself: a table, a
 * column of one, or a word as it is. Where a name has several meanings, the piece of the address it
 * stands in goes first.
 */
$looked = [
    'advisor' => 'user_legal_entity_access.user_id', 'dataset' => '=evidence', '/stays|module' => '=taxLedger',
    'engagement' => 'user_legal_entity_access', 'entity' => 'legal_entities', 'legalEntity' => 'legal_entities',
    'jurisdiction' => 'jurisdictions', 'source' => 'legal_sources', 'text' => 'legal_source_texts', 'pack' => 'country_packs',
    'packs|version' => 'country_pack_versions', 'rule' => 'legal_rules', 'rule-versions|version' => 'legal_rule_versions',
    'obligation' => 'legal_obligations', 'evaluation' => 'legal_obligation_evaluations', 'registration' => 'legal_entity_registrations',
    'drafts|version' => 'legal_correspondence_drafts.version', 'periods|number' => 'legal_closing_versions.number',
    'closing|document' => 'legal_closing_documents', 'import' => 'legal_accounting_imports', 'working' => 'calculation_artifacts',
    'study' => 'expansion_studies', 'scenario' => 'what_if_scenarios', 'simulations|run' => 'what_if_scenario_runs',
    'check' => 'books_audit_findings.check_key', 'finding' => 'books_audit_findings', 'sweep' => 'books_audit_sweeps',
    'module' => 'compliance_records.module_key', 'invoice' => 'invoices',
    'customer' => $tradedWith('invoices'), 'supplier' => $tradedWith('purchase_orders'), 'v1/orders|order' => 'sales_orders', 'connection' => 'odoo_connections',
    'v1/exports|export' => 'report_exports', 'errors|group' => 'platform_error_groups', 'consolidation|group' => 'consolidation_groups',
    'recovery' => 'account_recoveries', 'locales|code' => '=ar', 'v1/reports/{report}/schema|report' => '=profit_and_loss', 'v1/reports|report' => '=sales_by_customer', 'format' => '=json',
    'panels|panel' => '=customer_ranking',
];

/**
 * What may stand in an address, one set of values after another, or the name nothing was found for.
 *
 * Which kind of record a name is, the method that answers says. The last one is chosen first and the
 * others are what it hangs from, so that a version is asked for under its own pack.
 *
 * @return list<array<string, mixed>>|string
 */
$fillings = static function (Address $route) use ($candidates, $above, $looked, $entity): array|string {
    $kinds = [];
    $class = $route->getControllerClass();
    $action = $class === null
        ? new ReflectionFunction($route->getAction('uses'))
        : new ReflectionMethod($class, str_contains($route->getActionName(), '@') ? $route->getActionMethod() : '__invoke');

    foreach ($action->getParameters() as $parameter) {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class) ? $type->getName() : null;
        $kinds[$parameter->getName()] = $class === null ? null : (new $class)->getTable();
    }

    $sets = [[]];

    foreach (array_reverse($route->parameterNames()) as $name) {
        $told = $kinds[$name] ?? null;

        foreach ($looked as $where => $stands) {
            [$piece, $of] = str_contains($where, '|') ? explode('|', $where) : ['', $where];
            $told ??= $of === $name && str_contains($route->uri(), $piece) ? $stands : null;
        }

        // A page of the business calls a record by the name of its table.
        $told ??= Schema::hasTable($table = Str::snake(Str::plural($name))) ? $table : null;

        if ($told === null) {
            return $name;
        }

        if (str_starts_with($told, '=')) {
            $sets = array_map(static fn (array $set): array => [...$set, $name => ['', null, substr($told, 1)]], $sets);

            continue;
        }

        [$table, $column] = [...explode('.', $told), 'id'];
        $grown = [];

        foreach ($sets as $set) {
            $rows = [];

            foreach ($set as [$of, $row]) {
                $id = $rows === [] && $row !== null ? $above($of, $row, $table) : null;
                $rows = $id === null ? $rows : [DB::table($table)->find($id)];
            }

            // The company itself where nothing further along says whose it is, and its own country.
            $rows = array_filter($rows) ?: match ($table) {
                'legal_entities' => [DB::table($table)->find($entity)],
                'jurisdictions' => [DB::table($table)->find(DB::table('legal_entities')->where('id', $entity)->value('jurisdiction_id'))],
                default => $candidates($table),
            };

            // A business that has only just been brought to this release may have no legal entity yet.
            foreach (array_filter($rows) as $row) {
                $grown[] = [...$set, $name => [$table, $row, $row->{$column}]];
            }
        }

        if ($grown === []) {
            return $name;
        }

        $sets = array_slice($grown, 0, 6);
    }

    return array_map(static fn (array $set): array => array_map(static fn (array $chosen): mixed => $chosen[2], $set), $sets);
};

// What an address will not answer without. The period is the last year there is trading in.
$until = new DateTimeImmutable((string) ($one('select max(invoice_date) as x from invoices') ?? 'today'));
[$first, $last] = [$until->modify('first day of january')->format('Y-m-d'), $until->format('Y-m-d')];
$place = (int) $one("select jurisdiction_id as x from legal_entities where id = {$entity}");
$asked = [
    'from' => $first, 'to' => $last, 'period_from' => $first, 'period_to' => $last, 'start' => $first, 'end' => $last,
    'year' => $until->format('Y'), 'month' => $until->format('Y-m'), 'date' => $last, 'on' => $last, 'as_of' => $last, 'q' => 'licence', 'search' => 'customer',
    'jurisdiction_id' => $place, 'jurisdiction_ids' => [$place], 'country' => 'KW', 'company_id' => $company, 'entity' => $entity,
    'ids' => array_column(DB::select("select id from what_if_scenarios where legal_entity_id = {$entity} order by id limit 2"), 'id'),
    'tax_type' => TaxType::CORPORATE_INCOME, 'askable|kind' => array_key_first(AdviceSubject::AREA), 'link-targets|kind' => array_key_first(LegalDocumentLink::KINDS),
    'outward|kind' => OutwardRecords::kinds()[0], 'tax-working|kind' => RuleWorkings::KINDS[0], 'tasks|kind' => Task::OBLIGATION_EVIDENCE,
    'of' => DealingLine::OF[0],
];
// Several companies by number, where every one of them is not taken for an answer.
$several = implode(',', array_column(DB::select("select distinct legal_entity_id as id from legal_entity_companies where link_state = 'verified' order by 1 limit 4"), 'id'));

$user = $options['user'] > 0
    ? User::query()->findOrFail($options['user'])
    : User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail();
// The pages an outside adviser has are nobody else's, so they are asked as one who was let in.
$adviser = User::query()->find($one("select user_id as x from user_legal_entity_access where kind = 'advisor' and revoked_at is null and expires_at > now() order by (legal_entity_id = {$entity}) desc, id desc limit 1"));
$tokens = [];

foreach (array_filter([$user, $adviser]) as $reader) {
    $tokens[$reader->id] = $reader->createToken('every-address')->plainTextToken;
}

$kernel = $app->make(HttpKernel::class);

$ask = static function (string $uri, array $query, string $token) use ($app, $kernel): array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $started = hrtime(true);
    $request = Request::create('/'.$uri.'?'.http_build_query($query), 'GET', server: [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    ]);
    $response = $kernel->handle($request);
    $took = (hrtime(true) - $started) / 1e6;
    // A route keeps its controller, and that one the companies and entities of the first time it was asked.
    $request->route()?->flushController();
    DB::disableQueryLog();
    $log = DB::getQueryLog();
    $most = array_count_values(array_column($log, 'query'));
    arsort($most);

    return [
        'status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'ms' => $took,
        'queries' => count($log), 'most' => (int) (reset($most) ?: 0), 'which' => (string) (array_key_first($most) ?? ''),
    ];
};

/** @return list<string> what an answer says is missing, by the names of the fields */
$wants = static function (string $body): array {
    $told = json_decode($body, true);
    $missing = array_filter($told['problems'] ?? [], static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'missing:'));

    return array_values(array_unique([
        ...array_map(static fn (string|int $field): string => explode('.', (string) $field)[0], array_keys($told['errors'] ?? [])),
        ...array_map(static fn (string $one): string => substr($one, strlen('missing:')), $missing),
    ]));
};

$under = $options['of'] === 'platform' ? 'api/v1/' : 'api/v1/legal/';
$broken = 0;
$notAsked = [];
$refused = [];
$lines = [];

foreach (Route::getRoutes()->getRoutes() as $route) {
    $uri = $route->uri();

    if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, $under) || ($options['path'] !== '' && ! str_contains($uri, (string) $options['path']))) {
        continue;
    }

    $short = substr($uri, strlen($under));
    $filled = $fillings($route);

    if (is_string($filled)) {
        $notAsked[$filled][] = $short;

        continue;
    }

    $outside = str_starts_with($uri, 'api/v1/legal/portal/') && $adviser !== null;
    $query = match (true) {
        // An adviser is held to one company already, and may not put several together.
        $outside => [],
        str_contains($uri, '{entity}') || str_contains($uri, '{legalEntity}') => ['companies' => 'all'],
        default => ['companies' => 'all', 'entities' => 'all'],
    };
    $as = $tokens[$outside ? $adviser->id : $user->id];

    // The next record where the first is not there for the reader, or not in the state the address is about.
    foreach ($filled as $values) {
        $address = preg_replace_callback('/\{(\w+)\??\}/', static fn (array $name): string => rawurlencode((string) $values[$name[1]]), $uri);
        $answer = $ask($address, $query, $as);

        // An address that says what it needs is asked again with it.
        if ($answer['status'] === 422) {
            foreach ($wants($answer['body']) as $field) {
                $here = array_values(array_filter(array_keys($asked), static fn (string $of): bool => str_ends_with($of, '|'.$field) && str_contains($uri, explode('|', $of)[0])))[0] ?? $field;
                $query = isset($asked[$here]) ? [$field => $asked[$here]] + $query : $query;
            }

            $answer = $ask($address, $query, $as);
        }

        // Without a company the books asked for are the entity's own, and one that is on Odoo has none.
        if ($answer['status'] === 404 && str_contains($uri, '{entity}') && ! $outside && $company > 0) {
            $named = $ask($address, ['company_id' => $company] + $query, $as);
            $answer = $named['status'] === 404 ? $answer : $named;
        }

        if (in_array($answer['status'], [404, 422], true) && ($query['entities'] ?? null) === 'all') {
            $answer = $ask($address, ['entities' => $several] + $query, $as);
        }

        if (! in_array($answer['status'], [403, 404, 409], true)) {
            break;
        }
    }

    // Said at once, because one that takes minutes is why the rest is not there yet.
    if ($answer['ms'] > 3000) {
        printf("SLOW    %s %.1fs, %d statements\n", $short, $answer['ms'] / 1000, $answer['queries']);
    }

    $broken += $answer['status'] >= 500 ? 1 : 0;

    if ($answer['status'] >= 500) {
        $told = json_decode($answer['body'], true)['debug'] ?? [];
        printf("BROKEN  %s\n        %s: %s\n", $short, $told['exception'] ?? $answer['status'], mb_substr((string) ($told['message'] ?? ''), 0, 200));
    } elseif ($answer['status'] >= 400) {
        $told = json_decode($answer['body'], true);
        $refused[$answer['status']][] = $short.(is_array($told['errors'] ?? null) ? ' ('.implode(', ', array_keys($told['errors'])).')' : '');
    } else {
        $lines[] = [$answer['queries'], strlen($answer['body']) / 1024, $answer['ms'], $answer['most'], $answer['which'], $short];
    }
}

foreach (array_filter([$user, $adviser]) as $reader) {
    $reader->tokens()->where('name', 'every-address')->delete();
}

usort($lines, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

printf("\n%8s %8s %8s %8s  %s\n", 'queries', 'one of', 'KB', 'ms', 'address');

foreach ($lines as [$queries, $kb, $ms, $most, $which, $short]) {
    if ($queries > $options['over'] || $kb > $options['kb']) {
        printf("%8d %8d %8.0f %8.0f  %s\n%38s%s\n", $queries, $most, $kb, $ms, $short, '', mb_substr((string) preg_replace('/\s+/', ' ', $which), 0, 130));
    }
}

printf("\n%d addresses answered, %d broke.\n", count($lines), $broken);

foreach ($refused as $status => $which) {
    printf("Answered %d: %s\n", $status, implode(', ', $which));
}

foreach ($notAsked as $name => $which) {
    printf("Not asked, no %s on record: %s\n", $name, implode(', ', $which));
}

exit($broken > 0 ? 1 : 0);
