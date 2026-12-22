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
 *
 * `--over` is how many statements one address may run before it is named, `--kb` how large its answer
 * may be. Only what reads is asked, never what changes anything.
 *
 * The number in an address is one that is on record, of the first legal entity where the record is
 * somebody's. An address no record could be found for is named as not asked. An answer of 5xx ends the
 * run with 1.
 */

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = ['database' => 'premier_bench', 'path' => '', 'user' => 1, 'over' => 60, 'kb' => 500];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$one = static fn (string $sql): mixed => ((array) (DB::selectOne($sql) ?? ['x' => null]))['x'];
$entity = (int) $one('select min(legal_entity_id) as x from legal_entity_companies');
$company = (int) $one("select min(company_id) as x from legal_entity_companies where legal_entity_id = {$entity}");

/** What stands for each name in an address: a table, or the statement that finds the record. */
$of = static fn (string $table, string $more = ''): string => "select id as x from {$table} where legal_entity_id = {$entity} {$more} order by id desc limit 1";
$any = static fn (string $table): string => "select id as x from {$table} order by id desc limit 1";

$records = [
    'entity' => "select {$entity} as x",
    'legalEntity' => "select {$entity} as x",
    'approval' => $of('approvals'),
    'arrangement' => $of('intercompany_arrangements'),
    'case' => $of('legal_cases'),
    'change' => $any('legal_source_changes'),
    'check' => "select check_key as x from financial_audit_checks where company_id = {$company} order by id desc limit 1",
    'class' => "select 'goods' as x",
    'correspondence' => $of('legal_correspondence'),
    'dataset' => "select 'evidence' as x",
    'decision' => $of('legal_guardrail_decisions'),
    'document' => $of('legal_documents', 'and superseded_by_id is null'),
    'engagement' => $of('advisor_engagements'),
    'evaluation' => "select id as x from legal_obligation_evaluations where legal_entity_id = {$entity} order by id desc limit 1",
    'filing' => $of('legal_filings'),
    'form' => $any('filing_form_definitions'),
    'import' => $of('entity_book_imports'),
    'jurisdiction' => "select jurisdiction_id as x from legal_entities where id = {$entity}",
    'module' => "select module_key as x from compliance_records where legal_entity_id = {$entity} order by id desc limit 1",
    'notice' => $of('compliance_notices'),
    'obligation' => $of('legal_obligations', "and rule_kind <> 'manual'"),
    'pack' => $any('country_packs'),
    'party' => $of('related_parties'),
    'period' => "select id as x from legal_closing_periods where company_id = {$company} and status = 'approved' order by id desc limit 1",
    'policy' => $any('legal_guardrail_policies'),
    'presence' => $of('legal_entity_establishments'),
    'product' => "select id as x from products where company_id = {$company} or company_id is null order by id limit 1",
    'record' => $of('compliance_records'),
    'registration' => $of('legal_entity_registrations'),
    'requirement' => $of('compliance_requirements'),
    'risk' => $of('legal_risks'),
    'rule' => $any('legal_rules'),
    'run' => null,
    'scenario' => $any('legal_simulation_scenarios'),
    'source' => 'select legal_source_id as x from legal_source_versions order by id desc limit 1',
    'study' => $any('expansion_studies'),
    'taxonomy' => $any('filing_taxonomies'),
    'version' => $any('legal_rule_versions'),
    'working' => $of('tax_workings'),
    'workpaper' => $of('transfer_pricing_workpapers'),
];

$found = [];

foreach ($records as $name => $sql) {
    try {
        $found[$name] = $sql === null ? null : $one($sql);
    } catch (QueryException) {
        $found[$name] = null;
    }
}

// What an address will not answer without. The period is the last year there is trading in.
$until = new DateTimeImmutable((string) ($one('select max(invoice_date) as x from invoices') ?? 'today'));
$asked = [
    'from' => $until->modify('first day of january')->format('Y-m-d'), 'to' => $until->format('Y-m-d'),
    'period_from' => $until->modify('first day of january')->format('Y-m-d'), 'period_to' => $until->format('Y-m-d'),
    'start' => $until->modify('first day of january')->format('Y-m-d'), 'end' => $until->format('Y-m-d'),
    'year' => $until->format('Y'), 'jurisdiction_id' => $found['jurisdiction'], 'company_id' => $company,
    'q' => 'licence', 'country' => 'KW', 'date' => $until->format('Y-m-d'), 'on' => $until->format('Y-m-d'),
];

$user = User::query()->findOrFail($options['user']);
$token = $user->createToken('every-address')->plainTextToken;
$kernel = $app->make(HttpKernel::class);

$ask = static function (string $uri, array $query) use ($app, $kernel, $token): array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $started = hrtime(true);
    $response = $kernel->handle(Request::create('/'.$uri.'?'.http_build_query($query), 'GET', server: [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    ]));
    $took = (hrtime(true) - $started) / 1e6;
    DB::disableQueryLog();
    $log = DB::getQueryLog();
    $most = array_count_values(array_column($log, 'query'));
    arsort($most);

    return [
        'status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'ms' => $took,
        'queries' => count($log), 'most' => (int) (reset($most) ?: 0), 'which' => (string) (array_key_first($most) ?? ''),
    ];
};

$broken = 0;
$notAsked = [];
$refused = [];
$lines = [];

foreach (Route::getRoutes()->getRoutes() as $route) {
    $uri = $route->uri();

    if (! in_array('GET', $route->methods(), true) || ! str_starts_with($uri, 'api/v1/legal') || ($options['path'] !== '' && ! str_contains($uri, (string) $options['path']))) {
        continue;
    }

    $missing = null;
    $address = preg_replace_callback('/\{(\w+)\??\}/', static function (array $name) use ($found, &$missing): string {
        $missing ??= ($found[$name[1]] ?? null) === null ? $name[1] : null;

        return (string) ($found[$name[1]] ?? '');
    }, $uri);

    if ($missing !== null) {
        $notAsked[$missing][] = substr($uri, strlen('api/v1/legal/'));

        continue;
    }

    $query = str_contains($uri, '{entity}') || str_contains($uri, '{legalEntity}') ? ['companies' => 'all'] : ['companies' => 'all', 'entities' => 'all'];
    $answer = $ask($address, $query);

    // An address that says what it needs is asked again with it.
    if ($answer['status'] === 422 && is_array($errors = json_decode($answer['body'], true)['errors'] ?? null)) {
        $answer = $ask($address, $query + array_intersect_key($asked, $errors));
    }

    $short = substr($uri, strlen('api/v1/legal/'));

    // Said at once, because one that takes minutes is why the rest is not there yet.
    if ($answer['ms'] > 3000) {
        printf("SLOW    %s %.1fs, %d statements\n", $short, $answer['ms'] / 1000, $answer['queries']);
    }

    $broken += $answer['status'] >= 500 ? 1 : 0;

    if ($answer['status'] >= 500) {
        $told = json_decode($answer['body'], true)['debug'] ?? [];
        printf("BROKEN  %s\n        %s: %s\n", $short, $told['exception'] ?? $answer['status'], mb_substr((string) ($told['message'] ?? ''), 0, 200));
    } elseif ($answer['status'] >= 400) {
        $refused[$answer['status']][] = $short;
    } else {
        $lines[] = [$answer['queries'], strlen($answer['body']) / 1024, $answer['ms'], $answer['most'], $answer['which'], $short];
    }
}

$user->tokens()->where('name', 'every-address')->delete();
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
