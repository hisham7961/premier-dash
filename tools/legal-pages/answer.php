#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The server of `open.mjs` and of the phone's `legal_pages_first_day.dart`: a request on each line it is
 * given, an answer on each line it says.
 *
 *   php tools/legal-pages/answer.php DATABASE nobody|newcomer|adviser en|ar
 *
 * It is this checkout answering, with its own middleware, permissions and engines, on the first day of an
 * installation. `nobody` is the owner while there is no company yet. `newcomer` is the owner with one that
 * was connected this morning, and the legal entity it belongs to, with nothing recorded about either.
 * `adviser` comes from outside and was engaged for that entity this morning, for all there is to be
 * engaged for.
 *
 * All of it happens inside one transaction that is never kept, so the database is afterwards what it was.
 */

use App\Domain\Access\Engagement;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

[, $database, $who, $language] = $argv + [1 => '', 2 => '', 3 => 'en'];

if ($database === '' || ! in_array($who, ['nobody', 'newcomer', 'adviser'], true)) {
    fwrite(STDERR, "The head of this file says how it is asked.\n");
    exit(2);
}

// Nothing that other work on this machine shares, and nothing that leaves it.
foreach ([
    'DB_DATABASE' => $database, 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'null', 'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'null', 'ODOO_PROVIDER' => 'mock', 'BROADCAST_CONNECTION' => 'null', 'REDIS_PREFIX' => 'legal_pages_', 'APP_DEBUG' => 'true',
] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

$backend = dirname(__DIR__, 2).'/backend';
require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
config(['queue.connections.null' => ['driver' => 'null']]);
Http::preventStrayRequests();

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync', 'login', 'password-verify', 'two-factor'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

if (DB::table('users')->exists() || DB::table('companies')->exists()) {
    fwrite(STDERR, "{$database} is in use. This needs a database as `migrate` and `db:seed` leave it.\n");
    exit(2);
}

DB::beginTransaction();

$reader = $owner = User::query()->forceCreate(['name' => 'Reader', 'username' => 'reader', 'password' => '!', 'locale' => $language, 'is_owner' => true]);

if ($who !== 'nobody') {
    $company = Company::query()->create([
        'odoo_connection_id' => OdooConnection::query()->min('id'), 'odoo_id' => 1, 'name' => 'Cedar Example', 'legal_name' => 'Cedar Example',
        'country_code' => 'KW', 'currency_code' => 'KWD', 'is_active' => true, 'is_selected' => true, 'synced_at' => now(),
    ]);
    $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Cedar Example W.L.L.', 'name_ar' => 'سيدار مثال ذ.م.م', 'country_code' => 'KW', 'functional_currency' => 'KWD']);
    DB::table('legal_entity_companies')->insert([
        'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
        'link_state' => 'verified', 'verified_by' => $owner->id, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

if ($who === 'adviser') {
    $reader = User::query()->forceCreate([
        'name' => 'Adviser', 'username' => 'adviser', 'password' => '!', 'locale' => $language, 'role_id' => Role::query()->where('key', 'external_accountant')->valueOrFail('id'),
    ]);
    UserLegalEntityAccess::query()->create([
        'user_id' => $reader->id, 'legal_entity_id' => $entity->id, 'kind' => UserLegalEntityAccess::ADVISOR, 'granted_by' => $owner->id, 'purpose' => 'To go through the first year',
        'discipline' => 'accounting', 'areas' => Engagement::AREAS, 'may_take_copies' => true, ...array_fill_keys(array_column(Engagement::CATEGORIES, 'column'), true),
        'starts_at' => now(), 'expires_at' => now()->addMonth(),
    ]);
}

$token = bin2hex(random_bytes(20));
DB::table('personal_access_tokens')->insert([
    'tokenable_type' => $reader->getMorphClass(), 'tokenable_id' => $reader->id, 'name' => 'pages', 'token' => hash('sha256', $token), 'abilities' => '["*"]', 'created_at' => now(), 'updated_at' => now(),
]);

$say = static fn (array $what): int => print json_encode($what)."\n";
$say(['entity' => $entity->id ?? null]);

while (($line = fgets(STDIN)) !== false) {
    ['id' => $id, 'method' => $method, 'path' => $path, 'query' => $query, 'body' => $body] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

    $app->forgetScopedInstances();
    Auth::forgetGuards();
    DB::beginTransaction();

    try {
        $response = $app->make(HttpKernel::class)->handle(Request::create("/api/v1{$path}?{$query}", $method, server: [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_X_LOCALE' => $language, 'CONTENT_TYPE' => 'application/json',
        ], content: $body === null ? null : json_encode($body)));
        $say(['id' => $id, 'status' => $response->getStatusCode(), 'body' => (string) $response->getContent()]);
    } catch (Throwable $broke) {
        $say(['id' => $id, 'status' => 500, 'body' => json_encode(['error' => 'server_error', 'message' => $broke::class.': '.$broke->getMessage()])]);
    } finally {
        while (DB::transactionLevel() > 1) {
            DB::rollBack();
        }
    }
}

DB::rollBack();
