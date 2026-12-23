<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * A model this Odoo does not have. Over JSON-2 that is a 404, and over the two older protocols a
 * sentence in an ordinary error. It is the same answer, and no failure of anything.
 */
final class ModelsAnAccountLacksTest extends TestCase
{
    use RefreshDatabase;

    private const PLANS = 'sale.subscription.plan';

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);
        $this->seedPermissions();
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['base_url' => 'https://odoo.example.test', 'database_name' => 'books', 'auth_login' => 'reader@example.test', 'max_retries' => 0]);
        $connection->setApiKey('test-key-not-real-0000000000000000abcd');
        $connection->save();
        $this->connection = $this->readyToSynchronise($connection->refresh());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function howItIsSaid(): array
    {
        return [
            'JSON-RPC' => [OdooProtocol::JSONRPC, "Object %s doesn't exist"],
            'XML-RPC' => [OdooProtocol::XMLRPC, "Object %s doesn't exist"],
            'JSON-RPC, to an Arabic user of Odoo 17' => [OdooProtocol::JSONRPC, 'الكائن %s غير موجود'],
            'XML-RPC, to an Arabic user of Odoo 17' => [OdooProtocol::XMLRPC, 'الكائن %s غير موجود'],
        ];
    }

    #[Test]
    #[DataProvider('howItIsSaid')]
    public function what_an_older_protocol_says_in_words_is_an_answer(string $protocol, string $sentence): void
    {
        $this->speaking($protocol, $sentence);
        $health = $this->connection->only(['health_state', 'circuit_state', 'consecutive_failures']);
        // Counted while the answer was still taken for a failure.
        $this->checkpoint('subscription_plans', self::PLANS, ['consecutive_failures' => 78]);

        foreach (['subscription_plans' => self::PLANS, 'quants' => 'stock.quant'] as $step => $model) {
            $job = $this->synchronise($step);
            self::assertSame(['skipped', "Model {$model} is not installed on this Odoo database."], [$job->status, $job->error_summary]);
            self::assertSame(OdooCapability::NOT_INSTALLED, OdooCapability::query()->where('model', $model)->sole()->obstacle());
        }

        self::assertSame([0, 0], [SyncError::query()->count(), SyncCheckpoint::query()->count()]);
        self::assertSame($health, $this->connection->refresh()->only(array_keys($health)));
        // Where the account needs the model, somebody can still ask for it again.
        self::assertSame(['quants'], RunOdooSyncCycle::failedSteps($this->connection, ['quants', 'subscription_plans']));
    }

    /** Another model is named, or the user was refused: neither says that this one is not there. */
    #[Test]
    public function any_other_error_is_still_a_failure(): void
    {
        foreach (["Object ir.exports doesn't exist", 'Object of type date is not JSON serializable'] as $sentence) {
            $this->speaking(OdooProtocol::JSONRPC, $sentence);
            self::assertSame('failed', $this->synchronise('subscription_plans')->status, $sentence);
        }

        self::assertSame([2, 0], [SyncError::query()->count(), OdooCapability::query()->count()]);
    }

    #[Test]
    public function it_is_not_asked_for_again_that_day_and_nobody_is_told_of_a_fault(): void
    {
        $this->speaking(OdooProtocol::JSONRPC, "Object %s doesn't exist");
        $this->synchronise('subscription_plans');

        Bus::fake();
        $cycle = fn () => (new RunOdooSyncCycle($this->connection->id, ['subscription_plans']))->handle();
        $cycle();
        Bus::assertNothingDispatched();

        $owner = $this->userWithEverything($this->connection->companies()->pluck('id')->all());
        $owner->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $seen = $this->actingAs($owner)->getJson("/api/v1/admin/odoo/{$this->connection->id}/capabilities")->assertOk();
        self::assertSame([[false, true]], array_map(static fn (array $row): array => [$row['needed'], $row['left_out']], $seen->json('data')));
        self::assertSame(0, $seen->json('meta.incomplete'));

        $status = $this->getJson("/api/v1/admin/sync/status?connection_id={$this->connection->id}")->assertOk();
        self::assertSame([['subscription_plans', OdooCapability::NOT_INSTALLED]], array_map(
            static fn (array $row): array => [$row['step_key'], $row['reason']], $status->json('data.not_offered'),
        ));
        self::assertSame([], $status->json('meta.failed_steps'));

        $this->travel(25)->hours();
        $cycle();
        Bus::assertChained([SyncOdooStep::class, RunPostSyncPasses::class]);
    }

    /** It is there and withheld. That is somebody's to put right, and stays where they can see it. */
    #[Test]
    public function a_model_that_exists_and_may_not_be_read_goes_on_failing(): void
    {
        $job = (new SyncRunner($this->connection, new TableOdooProvider(forbidden: [self::PLANS])))->run('subscription_plans');

        self::assertSame(['failed', 1, 1], [$job->status, SyncError::query()->count(), SyncCheckpoint::query()->where('consecutive_failures', 1)->count()]);
        self::assertSame(['subscription_plans'], RunOdooSyncCycle::failedSteps($this->connection, ['subscription_plans']));
    }

    /** What was read before the module went is still on the screens, and has to go on being called old. */
    #[Test]
    public function the_day_of_the_last_reading_is_kept_when_a_module_goes(): void
    {
        $this->checkpoint('subscription_plans', self::PLANS, ['last_success_at' => '2026-11-01 08:00:00']);
        $this->speaking(OdooProtocol::XMLRPC, "Object %s doesn't exist");

        self::assertSame('skipped', $this->synchronise('subscription_plans')->status);
        self::assertSame('2026-11-01 08:00:00', SyncCheckpoint::query()->sole()->last_success_at->toDateTimeString());
    }

    private function synchronise(string $step): SyncJob
    {
        return (new SyncRunner($this->connection, app(ProviderFactory::class)->for($this->connection)))->run($step);
    }

    /** @param  array<string, mixed>  $with */
    private function checkpoint(string $step, string $model, array $with): void
    {
        SyncCheckpoint::query()->create(['odoo_connection_id' => $this->connection->id, 'step_key' => $step, 'model' => $model, ...$with]);
    }

    /** An Odoo that knows the user and answers everything else with this sentence about the model asked for. */
    private function speaking(string $protocol, string $sentence): void
    {
        $this->connection->forceFill(['protocol' => $protocol])->save();
        Http::swap(new Factory);
        Http::fake(static function (HttpRequest $request) use ($protocol, $sentence): mixed {
            if ($protocol === OdooProtocol::XMLRPC) {
                $isLogin = str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/common');
                preg_match('/<string>((?:sale|stock)\.[a-z.]+)<\/string>/', $request->body(), $model);
                $answer = $isLogin
                    ? '<params><param><value><int>7</int></value></param></params>'
                    : '<fault><value><struct><member><name>faultCode</name><value><int>2</int></value></member><member><name>faultString</name>'
                        .'<value><string>'.htmlspecialchars(sprintf($sentence, $model[1] ?? ''), ENT_XML1).'</string></value></member></struct></value></fault>';

                return Http::response('<?xml version="1.0"?><methodResponse>'.$answer.'</methodResponse>', 200, ['Content-Type' => 'text/xml']);
            }

            $asked = $request->data()['params'] ?? [];

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, ...($asked['service'] ?? null) === 'common' ? ['result' => 7] : ['error' => [
                'code' => 200, 'message' => 'Odoo Server Error',
                'data' => ['name' => 'odoo.exceptions.UserError', 'message' => sprintf($sentence, $asked['args'][3] ?? '')],
            ]]]);
        });
    }
}
