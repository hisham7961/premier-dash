<?php

declare(strict_types=1);

/**
 * Whether an older release still answers on the schema of this one.
 *
 *   php tools/upgrade/addresses.php BACKEND DATABASE FILE      the first time writes down how each address answers
 *                                                              every later time compares with that
 *
 * BACKEND is the folder of the older release: its code is asked, not that of this checkout. Every address
 * that reads and names no record is asked as the owner, and what each answered is taken back again. It ends
 * with 1 where one answers with another status than before.
 */
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;

[, $backend, $database, $file] = $argv + [1 => '', 2 => '', 3 => ''];

if (! str_contains($database, 'rehearsal')) {
    fwrite(STDERR, "{$database} is not named as a rehearsal.\n");
    exit(1);
}

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Console::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();
config(['database.connections.pgsql.database' => $database, 'logging.default' => 'null']);
DB::purge('pgsql');
DB::beginTransaction();

$owner = User::query()->orderBy('id')->firstOrFail();
$owner->forceFill(['must_change_password' => false, 'is_owner' => true, 'is_active' => true])->save();
$token = $owner->createToken('rehearsal')->plainTextToken;
$company = DB::table('companies')->min('id');
$kernel = $app->make(Kernel::class);
$answers = [];

foreach (Route::getRoutes()->getRoutes() as $route) {
    if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1') || str_contains($route->uri(), '{')) {
        continue;
    }

    $app->forgetScopedInstances();
    Auth::forgetGuards();
    $request = Request::create('/'.$route->uri(), 'GET', ['from' => '2026-01-01', 'to' => '2026-12-22', 'date' => '2026-12-01', 'company_id' => $company, 'q' => 'a']);
    $request->headers->set('Authorization', 'Bearer '.$token);
    $request->headers->set('Accept', 'application/json');
    DB::beginTransaction();

    try {
        $answer = $kernel->handle($request);
        $status = $answer->getStatusCode();

        if ($answer instanceof StreamedResponse) {
            ob_start();
            $answer->sendContent();
            ob_end_clean();
        }
    } catch (Throwable $broke) {
        $status = $broke::class;
    }

    while (DB::transactionLevel() > 1) {
        DB::rollBack();
    }

    // A limit on how often one person may ask is no answer to what is asked here.
    $answers[$route->uri()] = $status;
}

DB::rollBack();
ksort($answers);

if (! is_file($file)) {
    file_put_contents($file, json_encode($answers, JSON_THROW_ON_ERROR));
    printf("   %d addresses asked\n", count($answers));
    exit(0);
}

$before = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
$other = array_filter($answers, static fn (int|string $status, string $uri): bool => $status !== ($before[$uri] ?? null), ARRAY_FILTER_USE_BOTH);

printf("   %d of %d addresses answer as they did on their own schema\n", count($answers) - count($other), count($answers));

foreach ($other as $uri => $status) {
    printf("   %s: %s before, %s now\n", $uri, $before[$uri] ?? 'nothing', $status);
}

exit($other === [] ? 0 : 1);
