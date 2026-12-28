<?php

declare(strict_types=1);

/**
 * Put this release to use in a rehearsal: what people and their guardians leave behind once the center is worked with.
 *
 *   php tools/upgrade/used.php DATABASE
 *
 * The invented business of tools/v7/world has to be there, see BUSINESS in rehearse.sh. The guardians of the connected
 * companies are turned on and look, by their own turn. The owner then deals with what they found as the pages would ask
 * for it: takes a matter over, chooses ways out of others, judges one, plans and saves a question in the new figures. All of it is
 * invented, and an older release has to see none of it.
 */
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\GuardLook;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$database = $argv[1] ?? '';

if (! str_contains($database, 'rehearsal')) {
    fwrite(STDERR, "{$database} is not named as a rehearsal.\n");
    exit(1);
}

$backend = getenv('BACKEND') ?: __DIR__.'/../../backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Console::class)->bootstrap();
restore_exception_handler();
config(['database.connections.pgsql.database' => $database, 'logging.default' => 'null', 'queue.default' => 'sync']);
DB::purge('pgsql');

$owner = User::query()->where('is_owner', true)->orderBy('id')->firstOrFail();
$token = $owner->createToken('rehearsal')->plainTextToken;
$refused = [];
$say = static function (string $method, string $address, array $body = []) use ($app, $token, &$refused): ?array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();
    $request = Request::create('/api/v1/'.$address, $method, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, JSON_THROW_ON_ERROR));
    $request->headers->set('Authorization', 'Bearer '.$token);
    $request->headers->set('Accept', 'application/json');
    $answer = $app->make(Kernel::class)->handle($request);

    if ($answer->getStatusCode() >= 300) {
        $refused[] = "{$answer->getStatusCode()} {$method} {$address}: ".mb_substr((string) $answer->getContent(), 0, 160);

        return null;
    }

    return json_decode((string) $answer->getContent(), true)['data'] ?? [];
};

$companies = DB::table('connect_sources')->distinct()->pluck('legal_entity_id');
$looks = 0;

foreach ($app->make(LegalEntityContext::class)->runUnscoped(static fn () => LegalEntity::query()->whereIn('id', $companies)->orderBy('id')->get()) as $company) {
    $app->make(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($app, $company): void {
        $app->make(GuardianDesk::class)->of(Knowledge::none($company));
        StrategyGuardian::query()->whereIn('guardian', Guardians::CONNECTED)->get()->each(static fn (StrategyGuardian $one) => $one->forceFill(['is_on' => true])->save());
    });

    foreach ($app->make(Turns::class)->due($company) as $one) {
        if ($one['part']->name() === GuardLook::NAME) {
            $app->make(Turns::class)->take((int) $company->id, GuardLook::NAME, $one['slot']);
            $looks++;
        }
    }
}

$due = now()->addDays(10)->toDateString();
$matters = DB::table('strategy_incidents')->whereIn('guardian', Guardians::CONNECTED)->where('state', 'open')->orderBy('id')->get(['id', 'legal_entity_id']);

foreach ($matters as $n => $matter) {
    $guard = "strategy/companies/{$matter->legal_entity_id}/guard";
    $way = DB::table('strategy_remedies')->where('incident_id', $matter->id)->orderBy('id')->value('id');

    match ($n % 3) {
        0 => $say('POST', "{$guard}/incidents/{$matter->id}/take", ['due_on' => $due]),
        1 => $way === null ? null : $say('POST', "{$guard}/remedies/{$way}/choose", ['because' => 'Invented for a rehearsal.', 'holder_id' => $owner->id, 'due_on' => $due]),
        2 => $say('POST', "{$guard}/incidents/{$matter->id}/close", ['verdict' => 'not_worth_it', 'note' => 'Invented for a rehearsal.']),
    };
}

$say('POST', 'saved-analyses', ['name' => 'Sales of the stores', 'definition' => ['metrics' => ['store_sales'], 'dimensions' => ['source'], 'range' => 'last_30_days']]);

$count = static fn (string $sql): int => (int) DB::selectOne("select count(*) as n from {$sql}")->n;
$new = "('".implode("', '", Guardians::CONNECTED)."')";
printf("   %d looks, %d matters of theirs, %d of them shared with a guardian of before; %d pieces of work, %d requests and %d notices about them\n", $looks, $matters->count(),
    $count("strategy_incidents where parts is not null and exists (select 1 from jsonb_object_keys(parts) k where k in {$new}) and exists (select 1 from jsonb_object_keys(parts) k where k not in {$new})"),
    $count("tasks where kind = 'strategy.guard.remedy'"), $count("approvals where subject_type = 'strategy_remedies'"), $count("notifications where type like 'strategy_incident%'"));

foreach ($refused as $one) {
    echo "   refused: {$one}\n";
}

exit($matters->isEmpty() ? 1 : 0);
