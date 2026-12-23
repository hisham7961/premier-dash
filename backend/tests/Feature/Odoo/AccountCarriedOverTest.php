<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\AccountCheck;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\Company;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The owner's words are "Preserve the existing working account".
 *
 * An upgrade that asks of an account what earlier releases did not ask must not stop one that is being
 * read, and must not let one through that nobody has set up. So there are always two here.
 */
final class AccountCarriedOverTest extends TestCase
{
    use RefreshDatabase;

    /** Read for a year, and never asked what a new account is asked. */
    private OdooConnection $old;

    /** Added since, switched on, and not set up. */
    private OdooConnection $new;

    /** @var ?Closure(HttpRequest): mixed */
    private ?Closure $odoo = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['odoo.allowed_hosts' => ['tenant.odoo.example', 'second-account.odoo.com'], 'odoo.resolve_dns' => false]);
        Http::preventStrayRequests();
        Http::fake(fn (HttpRequest $request): mixed => ($this->odoo ?? self::inOrder(...))($request));

        [$this->old, , , $this->new] = $this->seedTwoConnections();

        foreach ([$this->old, $this->new] as $account) {
            $this->approveHost($account);
            $account->setApiKey('an-invented-key-0000000000000000000000');
            $account->forceFill(['provider' => 'json2', 'max_retries' => 0, 'api_key_expires_at' => now()->addMonth()])->save();
        }
        Company::query()->update(['is_selected' => true]);
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->old->id, 'model' => 'res.partner', 'step_key' => 'partners',
            'cursor_write_date' => now()->subHour(), 'last_success_at' => now()->subHour(), 'last_attempt_at' => now()->subHour(),
        ]);
    }

    #[Test]
    public function the_upgrade_marks_what_was_being_read_and_writes_down_who_allowed_its_host(): void
    {
        $upgrade = require database_path('migrations/2027_04_07_090000_an_account_that_worked_goes_on_after_an_upgrade.php');
        $upgrade->down();
        // Withdrawn here by somebody, whatever the server says about it.
        DB::table('odoo_authorized_hosts')->insert(['host' => 'second-account.odoo.com', 'authorized_at' => now()->subYear(), 'revoked_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $upgrade->up();

        self::assertNotNull($this->old->fresh()->carried_over_at);
        self::assertNull($this->new->fresh()->carried_over_at, 'nothing was ever read from this one');

        $recorded = OdooAuthorizedHost::query()->orderBy('host')->get()->keyBy('host');
        self::assertSame([OdooAuthorizedHost::BY_THE_SERVER, null, null], [$recorded['tenant.odoo.example']->origin, $recorded['tenant.odoo.example']->authorized_by, $recorded['tenant.odoo.example']->revoked_at]);
        self::assertSame(OdooAuthorizedHost::BY_A_PERSON, $recorded['second-account.odoo.com']->origin);
        self::assertNotNull($recorded['second-account.odoo.com']->revoked_at);
    }

    #[Test]
    public function it_goes_on_being_read_and_answers_for_itself_without_anybody(): void
    {
        $this->old->forceFill(['carried_over_at' => now()])->save();

        $this->aCycle();
        Bus::assertDispatched(SyncOdooStep::class, fn (SyncOdooStep $job): bool => $job->connectionId === $this->old->id);
        Bus::assertNotDispatched(SyncOdooStep::class, fn (SyncOdooStep $job): bool => $job->connectionId === $this->new->id);
        self::assertSame(OdooSetupGuide::CONNECTION_TESTED, OdooSetupGuide::blockingSynchronisation($this->new->fresh())['key']);

        $asked = $this->old->fresh();
        self::assertTrue(CapabilityLadder::storedIsVerified($asked));
        self::assertNull($this->new->fresh()->capability_ladder);

        // Asked once, and not with every minute that a cycle comes by.
        $questions = count(Http::recorded());
        $this->aCycle();
        self::assertCount($questions, Http::recorded());

        // What its user may do was read behind that, and from here on it is an account like any other.
        AccountCheck::readBehind($asked, app(ProviderFactory::class)->for($asked));
        self::assertNull($this->old->fresh()->carried_over_at);
        self::assertNull(OdooSetupGuide::blockingSynchronisation($this->old->fresh()));
    }

    /** A user who may change records is told of and does not stop an account that was being read. */
    #[Test]
    public function what_its_user_may_change_stays_open_on_the_page_and_stops_nothing(): void
    {
        $this->old->forceFill(['carried_over_at' => now()])->save();
        $this->odoo = static fn (HttpRequest $request): mixed => self::inOrder($request, mayChange: true);

        $this->aCycle();
        AccountCheck::readBehind($this->old->fresh(), app(ProviderFactory::class)->for($this->old->fresh()));

        $account = $this->old->fresh();
        self::assertSame(OdooSetupGuide::READ_ONLY_VERIFIED, OdooSetupGuide::for($account)['next']);
        self::assertTrue(OdooSetupGuide::for($account)['carried_over']);
        self::assertNull(OdooSetupGuide::blockingSynchronisation($account));
    }

    #[Test]
    public function a_server_that_does_not_answer_stops_nothing_and_one_that_refuses_does(): void
    {
        $this->old->forceFill(['carried_over_at' => now()])->save();

        $this->odoo = static fn (): mixed => Http::response('Bad Gateway', 502);
        $this->aCycle();
        Bus::assertDispatched(SyncOdooStep::class, fn (SyncOdooStep $job): bool => $job->connectionId === $this->old->id);
        self::assertNotNull($this->old->fresh()->carried_over_at);

        $this->travel(16)->minutes();
        $this->odoo = static fn (): mixed => Http::response(['message' => 'Access Denied'], 401);
        $this->aCycle();
        Bus::assertNotDispatched(SyncOdooStep::class);
        self::assertNull($this->old->fresh()->carried_over_at);
    }

    #[Test]
    public function an_account_that_is_given_another_key_shows_it_again_like_a_new_one(): void
    {
        $this->old->forceFill(['carried_over_at' => now()])->save();
        self::assertNull(OdooSetupGuide::blockingSynchronisation($this->old));

        AccountCheck::forget($this->old);
        self::assertSame(OdooSetupGuide::CONNECTION_TESTED, OdooSetupGuide::blockingSynchronisation($this->old)['key']);
    }

    /** What the scheduler does every minute, for both. */
    private function aCycle(): void
    {
        Bus::fake([SyncOdooStep::class, RunPostSyncPasses::class, RefreshOdooCapabilities::class]);

        foreach ([$this->old, $this->new] as $account) {
            (new RunOdooSyncCycle($account->id))->handle();
        }
    }

    /** An invented Odoo 19 in good order. */
    private static function inOrder(HttpRequest $request, bool $mayChange = false): mixed
    {
        [$model, $method] = array_slice(explode('/', (string) parse_url($request->url(), PHP_URL_PATH)), -2);

        return Http::response(match (true) {
            $method === 'has_access' => json_encode($mayChange || ($request->data()['operation'] ?? '') === 'read'),
            $method === 'search_count' => '2',
            $method === 'fields_get' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'currency_id' => ['type' => 'many2one'], 'write_date' => ['type' => 'datetime']],
            $model === 'ir.module.module' => [['id' => 1, 'latest_version' => '19.0.1.3']],
            $model === 'res.company' => [['id' => 1, 'name' => 'Invented Trading', 'currency_id' => [2, 'AED']], ['id' => 2, 'name' => 'Invented Services', 'currency_id' => [2, 'AED']]],
            default => [],
        });
    }
}
