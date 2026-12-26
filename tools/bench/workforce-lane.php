<?php

declare(strict_types=1);

/**
 * What goes on in the lane `workforce` while something is measured beside it. `beside-workforce.php` starts all of this.
 *
 *   --do=staff   four offices over the companies with the most invoices, eight employees in each at the terms of their role, and
 *                the center turned on. What other offices of the copy have under way is laid by, so that every run
 *                counted is one of these. Prints the offices.
 *   --do=give    gives pieces of work the way a page does, over the address: `--offices=1,2 --count=40 --from=0 --words=0`
 *   --do=feed    gives as long as it runs, so that there is always more waiting than there are workers
 *   --do=clock   what the clock of the server calls each minute
 *   --do=look    somebody with the picture of an office open: asks for events as often as the answer says, and writes
 *                down how long after it happened each one was there
 *   --do=stop    stops everything as `premier:workforce-stop` does, waits until nothing works, and lets it go on
 *
 * The work is real: orders on the board, runs that read the books of the copy, checks, results. With `--words=1` a
 * result is put into words as well. What answers then is this file under PHP's own server, on this machine: the same
 * sentence each time, PAUSE seconds after it was asked. It is no model, and no provider is asked.
 *
 * Every record is invented. It writes only into a database whose name says `bench`.
 */

use App\Domain\Access\Reauthentication;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Process\Process;

if (PHP_SAPI === 'cli-server') {
    usleep((int) ((float) (getenv('PAUSE') ?: 4) * 1_000_000));
    header('Content-Type: application/json');
    echo json_encode(['id' => 'prepared', 'object' => 'chat.completion', 'model' => 'prepared-answer', 'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => [
        'role' => 'assistant', 'content' => 'The period stands at what the books say, and the lines beside this name what moved.',
    ]]], 'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 20, 'total_tokens' => 920]]);

    return true;
}

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = ['do' => '', 'offices' => '', 'count' => 10, 'from' => 0, 'words' => 0, 'told' => '', 'gateway' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.*)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

// The name comes from the environment, because the workers beside this have it from there and from nowhere else.
if (! preg_match('/bench/i', (string) DB::connection()->getDatabaseName()) || config('queue.default') !== 'redis' || (string) config('database.redis.default.port') === '6379') {
    fwrite(STDERR, "This is started by beside-workforce.php, over a copy whose name says bench and a Redis of its own.\n");
    exit(1);
}

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync', 'strategy', 'workforce'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$ends = false;
pcntl_async_signals(true);
array_map(static function (int $signal) use (&$ends): void {
    pcntl_signal($signal, static function () use (&$ends): void {
        $ends = true;
    });
}, [SIGINT, SIGTERM, SIGHUP]);

$owner = User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail();
$offices = array_map(intval(...), array_filter(explode(',', $options['offices'])));

/** What an employee of each role is asked for: a kind of work whose skills read the books and ask no model. */
const WORK = [
    'financial_analyst' => 'finance_picture', 'expense_controller' => 'expense_review', 'sales_analyst' => 'sales_review', 'profitability_analyst' => 'what_earns', 'receivables_analyst' => 'receivables_check', 'customer_analyst' => 'customer_review', 'cash_flow_analyst' => 'cash_outlook',
];

$token = null;
$ask = static function (string $how, string $where, array $with = []) use ($app, $owner, &$token): array {
    if ($token === null) {
        $token = $owner->createToken('benchmark-'.bin2hex(random_bytes(4)));
        // Whoever reads the skills has just said their password again.
        Reauthentication::stamp($token->accessToken);
        register_shutdown_function(static fn () => $token->accessToken->delete());
    }

    $app->forgetScopedInstances();
    Auth::forgetGuards();
    $request = Request::create('/api/v1/workforce/'.$where, $how, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken], content: $with === [] ? null : json_encode($with, JSON_THROW_ON_ERROR));
    $answer = $app->make(HttpKernel::class)->handle($request);
    $request->route()?->flushController();

    if ($answer->getStatusCode() >= 300) {
        fwrite(STDERR, "{$how} {$where}: {$answer->getStatusCode()} ".mb_substr((string) $answer->getContent(), 0, 500)."\n");
        exit(1);
    }

    return json_decode((string) $answer->getContent(), true, flags: JSON_THROW_ON_ERROR);
};

/** How many of these offices are given one after the other, each about days of its own, so that no answer is one that was given before. */
$give = static function (int $from, int $count) use ($ask, $offices, $options): void {
    static $staff = null, $last = null;
    $staff ??= DB::table('workforce_deployments as d')->join('workforce_employees as e', 'e.id', 'd.employee_id')->whereIn('d.office_id', $offices)->where('e.name_en', 'like', 'Bench %')->orderBy('d.id')->get(['d.id', 'd.office_id', 'e.template_key'])->groupBy('office_id')->all();
    $last ??= Carbon::parse((string) DB::table('invoices')->max('invoice_date'));

    for ($n = $from; $n < $from + $count; $n++) {
        $office = $offices[$n % count($offices)];
        $round = intdiv($n, count($offices));
        $to = $staff[$office][$round % count($staff[$office])];
        $until = $last->copy()->subDays(($round * 3) % 1400);
        $ask('POST', "offices/{$office}/orders", [
            'title' => "Invented work {$n}", 'purpose' => "To know how it stood, for piece {$n}", 'to' => 'd'.$to->id, 'begins' => true, 'expects' => ['result' => 'What the books say', 'language' => 'en', 'words' => $options['words'] === 1],
            'input' => ['method' => WORK[$to->template_key], 'period' => ['from' => $until->copy()->subDays(30 + 15 * ($round % 4))->toDateString(), 'to' => $until->toDateString()]],
        ]);
    }
};

$underWay = static fn (): int => (int) DB::selectOne("select count(*) as n from workforce_runs where state in ('running', 'stopping') and lease_until > now()")->n;

if ($options['do'] === 'staff') {
    // The moment as the database has it: the columns keep whole seconds.
    DB::unprepared(<<<'SQL'
        create table if not exists bench_runs_seen (run_id bigint, office_id bigint, state text, at timestamptz default clock_timestamp());
        create or replace function bench_run_is_seen() returns trigger language plpgsql as $$ begin insert into bench_runs_seen (run_id, office_id, state) values (new.id, new.office_id, new.state); return null; end $$;
        drop trigger if exists bench_run_is_given on workforce_runs;
        create trigger bench_run_is_given after insert on workforce_runs for each row execute function bench_run_is_seen();
        drop trigger if exists bench_run_goes_on on workforce_runs;
        create trigger bench_run_goes_on after update of state on workforce_runs for each row when (old.state is distinct from new.state) execute function bench_run_is_seen();
        SQL);

    // Laid by, not ended: these records are only for the pages.
    DB::update("update workforce_runs set state = 'queued', lease = null, lease_until = null, not_before = now() + interval '30 days' where state <> 'ended'");
    DB::update('update workforce_orders set stage = ?, stage_reason = \'paused\' where stage in (?, ?, ?, ?)', [Stage::Paused->value, ...array_map(static fn (Stage $one): string => $one->value, [Stage::Queued, Stage::Running, Stage::Stopping, Stage::RetryScheduled])]);
    AppSetting::set('workforce.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $owner->id, 'reason' => null], 'workforce');
    $companies = array_column(DB::select('select l.legal_entity_id as id from legal_entity_companies l group by 1 order by (select count(*) from invoices i where i.company_id = min(l.company_id)) desc, 1 limit 4'), 'id');
    $made = [];

    foreach ($companies as $company) {
        app(OfficeContext::class)->upkeep(static function () use ($company, $owner, &$made): void {
            $office = app(OfficeDesk::class)->forCompany(LegalEntity::query()->withoutGlobalScopes()->findOrFail($company), $owner);
            $problems = $office->state === WorkforceOffice::ON ? [] : app(OfficeDesk::class)->put($office, WorkforceOffice::ON, $owner, 'Measured');

            if ($problems !== []) {
                fwrite(STDERR, implode(', ', $problems)."\n");
                exit(1);
            }

            foreach (array_keys(WORK) as $n => $role) {
                if (WorkforceEmployee::query()->where('home_office_id', $office->id)->where('name_en', 'Bench '.($n + 1))->exists()) {
                    continue;
                }

                $template = TemplateCatalogue::get($role);
                // The role leaves the model to whoever employs it; here a prepared answer may put a result into words.
                $terms = ['model' => ['policy' => 'balanced', 'allowed' => []]] + $template->terms();
                $employee = WorkforceEmployee::query()->create([
                    'kind' => WorkforceEmployee::DEDICATED, 'home_office_id' => $office->id, 'name_en' => 'Bench '.($n + 1), 'name_ar' => 'قياس '.($n + 1), 'title_en' => $template->names['en'] ?? $role, 'title_ar' => $template->names['ar'] ?? $role,
                    'template_key' => $role, 'template_version' => $template->version, 'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal'], 'created_by' => $owner->id,
                ]);
                $one = WorkforceDeployment::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'responsible_user_id' => $owner->id, 'reviewer_user_id' => $owner->id]);
                $version = WorkforceDeploymentVersion::query()->create([
                    'office_id' => $office->id, 'deployment_id' => $one->id, 'number' => 1, 'state' => WorkforceDeploymentVersion::APPROVED, 'terms' => $terms, 'digest' => hash('sha256', (string) json_encode($terms)),
                    'made_by' => $owner->id, 'approved_by' => $owner->id, 'approved_at' => now(), 'effective_at' => now(),
                ]);
                $one->forceFill(['state' => WorkforceDeployment::ACTIVE, 'version_id' => $version->id, 'level' => $terms['level']])->save();
            }

            $made[] = (int) $office->id;
        });
    }

    // The skills are read by somebody before they are used, as on their page.
    $new = array_values(array_filter($ask('GET', 'center/skills')['data']['skills'], static fn (array $one): bool => $one['needs_a_review']));
    $new === [] || $ask('POST', 'center/skills/reviews', ['skills' => array_map(static fn (array $one): array => array_intersect_key($one, ['key' => 1, 'version' => 1, 'seen' => 1]), $new), 'note' => 'Measured']);

    // The far end of the prepared answers stands on this machine and costs nothing.
    AiSettings::put(AiSettings::URL, $options['gateway']);
    AiSettings::put(AiSettings::KEY, 'nobody-reads-this', true);
    AiSettings::put(AiSettings::ENABLED, true);
    AiGateway::rememberProbe(true);
    AiRoutingStep::query()->delete();
    $provider = AiProvider::query()->firstOrCreate(['key' => 'prepared'], ['name' => 'Prepared answers', 'name_ar' => 'أجوبة معدة', 'kind' => 'openai', 'is_local' => true, 'max_classification' => Classification::CONFIDENTIAL, 'approved_at' => now(), 'is_enabled' => true]);
    $model = AiModel::query()->firstOrCreate(['gateway_name' => 'prepared-answer'], ['ai_provider_id' => $provider->id, 'name' => 'Prepared answer', 'name_ar' => 'جواب معد', 'supports_tools' => true, 'supports_json' => true, 'generation_ok' => true, 'generation_at' => now(), 'probe_ok' => true, 'probe_at' => now(), 'cost_input_per_million' => 0, 'cost_output_per_million' => 0, 'is_enabled' => true]);
    $profile = AiRoutingProfile::query()->firstOrCreate(['key' => 'chat'], ['name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true]);
    AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
    echo implode(',', $made), "\n";
}

if ($options['do'] === 'turn') {
    $was = app(WorkforceSwitch::class)->center();
    AppSetting::set('workforce.center', ['on' => $options['count'] === 1] + $was, 'workforce');
}

if ($options['do'] === 'give') {
    $give($options['from'], $options['count']);
}

if ($options['do'] === 'feed') {
    for ($given = $options['from']; ! $ends; usleep(500_000)) {
        $waits = (int) DB::selectOne("select count(*) as n from workforce_runs where state = 'queued' and not_before is null")->n;

        for (; $waits < 24 && ! $ends; $waits++, $given++) {
            $give($given, 1);
        }
    }
}

if ($options['do'] === 'clock') {
    for ($next = microtime(true); ! $ends; usleep(200_000)) {
        if (microtime(true) >= $next) {
            $next += 60;

            foreach (['turns', 'governance', 'desks'] as $one) {
                (new Process([PHP_BINARY, 'artisan', "premier:workforce-{$one}"], $backend, timeout: 300))->run();
            }
        }
    }
}

if ($options['do'] === 'look') {
    $at = $ask('GET', "offices/{$offices[0]}/now")['data'];
    [$seq, $known, $wait, $after, $asked] = [$at['seq'], $at['known'], $at['poll_after'], [], []];

    for ($next = microtime(true) + $wait; ! $ends; usleep(50_000)) {
        if (microtime(true) < $next) {
            continue;
        }

        $began = microtime(true);
        $said = $ask('GET', "offices/{$offices[0]}/events?after={$seq}&known={$known}")['data'];
        $there = microtime(true);
        $asked[] = round(($there - $began) * 1000, 1);

        foreach (DB::select('select at from workforce_events where office_id = ? and seq > ? and seq <= ?', [$offices[0], $seq, $said['seq']]) as $event) {
            $after[] = round(max(0, $there - (float) Carbon::parse($event->at)->format('U.u')) * 1000);
        }

        [$seq, $known, $wait] = [$said['seq'], $said['known'], $said['poll_after']];
        $next = $there + $wait;
        file_put_contents($options['told'], json_encode(['after' => $after, 'asked' => $asked, 'every' => $wait]));
    }
}

if ($options['do'] === 'stop') {
    $desk = app(HoldDesk::class);
    $working = $underWay();
    $began = microtime(true);
    [$hold, $problems] = app(OfficeContext::class)->upkeep(static function () use ($desk, $owner): array {
        app(OfficeContext::class)->enterAllOf($owner);

        return $desk->place(null, WorkforceHold::EVERYTHING, null, 'Measured', $owner, WorkforceHold::STOP, $desk->foresee(null, WorkforceHold::EVERYTHING, null, $owner, WorkforceHold::STOP)->warnings);
    });
    $said = microtime(true);

    while ($problems === [] && $underWay() > 0 && microtime(true) - $said < 120) {
        usleep(20_000);
    }

    $rests = microtime(true);
    // Nobody begins anything while it stands.
    sleep(4);
    echo json_encode(['working' => $working, 'problems' => $problems, 'said_ms' => round(($said - $began) * 1000), 'rests_ms' => round(($rests - $began) * 1000), 'left' => $underWay()]), "\n";
    $hold === null || app(OfficeContext::class)->upkeep(static fn (): array => $desk->lift($hold, null, $owner, 'Measured'));
}
