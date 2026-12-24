<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedOdoo;
use Tests\Support\InventedShop;
use Tests\TestCase;

/**
 * Three accounts of three releases, each reached over another protocol, on one installation at the same time.
 *
 * All three hold the same numbers of Odoo: the company is 1, the customer 700, the invoice 801. What June holds
 * is worked out by hand at {@see InventedShop}. Here the shop on 17.0 wrote no credit note, so 44 units and
 * 238.000, and the one on 15.0 counts in dirhams, on a release that does not say what is a down payment.
 *
 * The servers are {@see InventedOdoo}: what is shown here is how this platform treats them, and not that a real
 * Odoo 17.0 or 15.0 was ever read.
 */
final class ThreeReleasesAtOnceTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'the owner of three invented shops';

    private const NINETEEN = 'nineteen.odoo.example';

    private const SEVENTEEN = 'seventeen.odoo.example';

    private const FIFTEEN = 'fifteen.odoo.example';

    /** @var array<string, InventedOdoo> by their host */
    private array $servers;

    /** @var array<string, OdooConnection> by the host each was set up for */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        config(['odoo.resolve_dns' => false, 'odoo.allowed_hosts' => []]);

        $owner = $this->userWith([Permissions::ADMIN_VIEW], isOwner: true);
        $owner->forceFill(['password' => Hash::make(self::PASSWORD), 'two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($owner->fresh());

        InventedOdoo::answering($this->servers = [
            self::NINETEEN => new InventedOdoo('19.0', InventedShop::another('19.0', ['First Company' => 'Shop of 19', '"Units"' => '"Vials"', '"Dozens"' => '"Boxes of twelve"']), ['json2', 'jsonrpc', 'xmlrpc']),
            self::SEVENTEEN => new InventedOdoo('17.0', InventedShop::another('17.0', ['First Company' => 'Shop of 17', 'Amoxicillin 500mg' => 'Paracetamol 500mg', 'Al Noor Pharmacy' => 'Al Salam Clinic'], credited: false), ['jsonrpc', 'xmlrpc']),
            // Something in front of this one lets only the oldest way through.
            self::FIFTEEN => new InventedOdoo('15.0', InventedShop::another('15.0', ['First Company' => 'Shop of 15', 'Amoxicillin 500mg' => 'Ibuprofen 400mg', 'Al Noor Pharmacy' => 'Al Shifa Hospital', 'KWD' => 'AED']), ['xmlrpc']),
        ]);

        foreach (array_keys($this->servers) as $host) {
            $this->accounts[$host] = $this->setUpOnThePage($host);
        }

        $this->sideBySide('initial', array_values(array_diff(MapperRegistry::keys(), ['subscription_plans'])));
    }

    protected function tearDown(): void
    {
        CurrencyPrecision::flush();
        parent::tearDown();
    }

    #[Test]
    public function each_account_was_found_to_speak_the_protocol_its_own_server_has(): void
    {
        self::assertSame(
            [['json2', '19.0'], ['jsonrpc', '17.0'], ['xmlrpc', '15.0']],
            array_map(static fn (OdooConnection $account): array => [$account->protocol, $account->server_series], array_values($this->accounts)),
        );
        self::assertSame(['automatic', 'automatic', 'automatic'], array_map(static fn (OdooConnection $account): string => $account->protocol_mode, array_values($this->accounts)));

        // Every reading went the one way, and each server was given its own key and no other's.
        foreach ([self::NINETEEN => '/json/2/', self::SEVENTEEN => '/jsonrpc', self::FIFTEEN => '/xmlrpc/2/object'] as $host => $way) {
            self::assertGreaterThan(40, count(array_filter($this->servers[$host]->asked, static fn (string $path): bool => str_starts_with($path, $way))), $host);
        }

        Http::assertNotSent(fn (Request $request): bool => $this->carriesTheKeyOfAnother($request));
    }

    #[Test]
    public function the_same_numbers_in_three_accounts_are_three_records_each_under_its_own_names(): void
    {
        self::assertSame([['Shop of 19', 'KWD'], ['Shop of 17', 'KWD'], ['Shop of 15', 'AED']], $this->ofEach('companies', 1, 'name', 'currency_code'));
        self::assertSame([['Al Noor Pharmacy'], ['Al Salam Clinic'], ['Al Shifa Hospital']], $this->ofEach('partners', 700, 'name'));
        self::assertSame([['Amoxicillin 500mg'], ['Paracetamol 500mg'], ['Ibuprofen 400mg']], $this->ofEach('products', 601, 'name'));
        // Two invoices, one, and two; of their lines, the goods and the down payment and nothing of the cost.
        self::assertSame([2, 1, 2], $this->counted('invoices'));
        self::assertSame([5, 4, 5], $this->counted('invoice_items'));

        // No line hangs on another account's document, product or unit.
        foreach (['invoices' => 'invoice_id', 'products' => 'product_id', 'units_of_measure' => 'uom_id', 'companies' => 'company_id'] as $table => $key) {
            self::assertSame(0, DB::table('invoice_items as l')->join("{$table} as o", 'o.id', '=', "l.{$key}")->whereColumn('o.odoo_connection_id', '!=', 'l.odoo_connection_id')->count(), $table);
        }
    }

    #[Test]
    public function each_account_says_its_own_quantity_and_amount_and_how_sure_it_is(): void
    {
        self::assertSame(
            [['40', 'ok', '218.000', 'KWD'], ['44', 'ok', '238.000', 'KWD'], ['41', 'estimated', '218.000', 'AED']],
            array_map(function (string $host): array {
                $said = $this->figures([$host], $host === self::FIFTEEN ? 'AED' : 'KWD');

                return [$said['invoiced_qty']['value'], $said['invoiced_qty']['state'], $said['invoiced_revenue']['value'], $said['invoiced_revenue']['currency']];
            }, array_keys($this->servers)),
        );
        self::assertStringContainsString('whether they are a down payment', $this->figures([self::FIFTEEN], 'AED')['invoiced_qty']['basis']);
    }

    #[Test]
    public function over_several_accounts_only_what_goes_together_is_added(): void
    {
        // Both in dinars. Vials of one shop and units of another are not one quantity.
        $two = $this->figures([self::NINETEEN, self::SEVENTEEN]);
        self::assertSame(['456.000', 'ok'], [$two['invoiced_revenue']['value'], $two['invoiced_revenue']['state']]);
        self::assertSame([null, 'units_do_not_convert'], [$two['invoiced_qty']['value'], $two['invoiced_qty']['reason']]);

        // Both in units, of which one shop cannot say what was a down payment.
        $two = $this->figures([self::SEVENTEEN, self::FIFTEEN]);
        self::assertSame(['85', 'estimated'], [$two['invoiced_qty']['value'], $two['invoiced_qty']['state']]);

        // No rate for the dirham: no total, rather than one that is short of a shop.
        $all = $this->figures(array_keys($this->servers));
        self::assertSame([null, 'missing_exchange_rate'], [$all['invoiced_revenue']['value'], $all['invoiced_revenue']['reason']]);

        // A dirham is 0.08 dinars: 218.000 are 17.440, beside 218.000 and 238.000.
        $this->servers[self::FIFTEEN]->tables['res.currency.rate'] = [[
            'id' => 1, 'currency_id' => [2, 'KWD'], 'name' => '2026-06-01', 'rate' => 0.08, 'company_rate' => 0.08, 'company_id' => [1, 'Shop of 15'], 'write_date' => '2026-07-15 06:02:00',
        ]];
        $this->travel(5)->minutes();
        $this->sideBySide('incremental', ['currency_rates']);
        $all = $this->figures(array_keys($this->servers));
        self::assertSame(['473.440', 'ok'], [$all['invoiced_revenue']['value'], $all['invoiced_revenue']['state']]);
    }

    #[Test]
    public function an_account_that_answers_with_303_stops_alone_and_keeps_what_it_had(): void
    {
        $before = $this->figures([self::SEVENTEEN]);
        $this->servers[self::SEVENTEEN]->trouble = static fn () => Http::response('', 303, ['Location' => 'https://'.self::SEVENTEEN.'/web/database/selector']);

        // The customer of every shop has a new name in Odoo.
        foreach ($this->servers as $server) {
            $server->tables['res.partner'][0] = [...$server->tables['res.partner'][0], 'name' => 'Renamed in '.$server->release, 'write_date' => '2026-07-15 06:02:00'];
        }

        $this->travel(5)->minutes();
        $jobs = $this->sideBySide('incremental', ['partners'], mayFail: self::SEVENTEEN);

        self::assertSame(['succeeded', 'failed', 'succeeded'], array_map(static fn (array $of): string => $of['partners']->status, array_values($jobs)));
        self::assertSame([['Renamed in 19.0'], ['Al Salam Clinic'], ['Renamed in 15.0']], $this->ofEach('partners', 700, 'name'));
        self::assertSame([null, 1, null], array_map(
            static fn (OdooConnection $account): ?int => DB::table('sync_checkpoints')->where('odoo_connection_id', $account->id)->where('step_key', 'partners')->value('consecutive_failures') ?: null,
            array_values($this->accounts),
        ));

        // What it had is still there and still counts, and its page says what the matter is. The others have none.
        self::assertSame($before['invoiced_revenue']['value'], $this->figures([self::SEVENTEEN])['invoiced_revenue']['value']);
        self::assertSame(['redirect_to_database_selector'], array_column($this->diagnosed(self::SEVENTEEN), 'category'));
        self::assertSame([[], []], [$this->diagnosed(self::NINETEEN), $this->diagnosed(self::FIFTEEN)]);
    }

    // ── What the owner does ──────────────────────────────────────────────────────────────

    /** The steps of the page, in their order, for an account whose protocol is left to be found. */
    private function setUpOnThePage(string $host): OdooConnection
    {
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => $host])->assertSuccessful();
        $id = (int) $this->postJson('/api/v1/admin/odoo', ['name' => $host, 'base_url' => 'https://'.$host])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/odoo/$id/host-approval", ['host' => $host])->assertOk();
        $this->putJson("/api/v1/admin/odoo/$id/key", [
            'api_key' => $this->servers[$host]->key(), 'expires_at' => now()->addMonths(2)->toDateString(), 'current_password' => self::PASSWORD,
        ])->assertOk();

        if ($host !== self::NINETEEN) {
            $this->postJson("/api/v1/admin/odoo/$id/protocol", ['auth_login' => InventedOdoo::LOGIN])->assertOk();
            $this->patchJson("/api/v1/admin/odoo/$id", ['database_name' => InventedOdoo::DATABASE])->assertOk();
        }

        Cache::flush();
        $this->postJson("/api/v1/admin/odoo/$id/test", ['confirm' => true])->assertOk()->assertJsonPath('meta.capabilities_verified', true);
        $this->postJson("/api/v1/admin/odoo/$id/provider", ['provider' => 'json2', 'acknowledge_demo_data_replaced' => true, 'acknowledge_unverified_version' => true])->assertOk();
        $this->patchJson("/api/v1/admin/odoo/$id", ['is_active' => true])->assertOk();

        return OdooConnection::query()->findOrFail($id);
    }

    /**
     * One step of one account, then the same of the next, as the workers of the three do it.
     *
     * @param  list<string>  $steps
     * @return array<string, array<string, SyncJob>>
     */
    private function sideBySide(string $mode, array $steps, ?string $mayFail = null): array
    {
        $jobs = [];

        foreach ($steps as $step) {
            foreach ($this->accounts as $host => $account) {
                $job = (new SyncRunner($account, app(ProviderFactory::class)->for($account)))->run($step, $mode);
                self::assertTrue($job->status === 'succeeded' || $host === $mayFail, "{$host}, {$step}: {$job->error_summary}");
                $jobs[$host][$step] = $job;
            }
        }

        foreach ($this->accounts as $account) {
            (new PostSyncPasses($account))->runAll();
        }

        return $jobs;
    }

    // ── What is said here ────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $hosts
     * @return array<string, array<string, mixed>> of June, over the shops of these accounts together
     */
    private function figures(array $hosts, string $currency = 'KWD'): array
    {
        $companies = DB::table('companies')->whereIn('odoo_connection_id', array_map(fn (string $host): int => $this->accounts[$host]->id, $hosts))->pluck('id')->all();

        return $this->getJson('/api/v1/analytics/query?'.http_build_query([
            'metrics' => ['invoiced_qty', 'invoiced_revenue'], 'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30', 'companies' => $companies, 'currency' => $currency,
        ]))->assertOk()->json('data.totals');
    }

    /** @return list<array<string, mixed>> */
    private function diagnosed(string $host): array
    {
        return $this->getJson('/api/v1/admin/odoo/'.$this->accounts[$host]->id.'/diagnostics')->assertOk()->json('data.failures');
    }

    /** @return list<list<mixed>> the record of this number in each of the three */
    private function ofEach(string $table, int $number, string ...$columns): array
    {
        return array_map(
            static fn (OdooConnection $account): array => array_values((array) DB::table($table)->where('odoo_connection_id', $account->id)->where('odoo_id', $number)->sole($columns)),
            array_values($this->accounts),
        );
    }

    /** @return list<int> */
    private function counted(string $table): array
    {
        return array_map(static fn (OdooConnection $account): int => DB::table($table)->where('odoo_connection_id', $account->id)->count(), array_values($this->accounts));
    }

    private function carriesTheKeyOfAnother(Request $request): bool
    {
        $sent = implode(' ', array_merge(...array_values($request->headers()))).$request->body();

        foreach ($this->servers as $host => $server) {
            if ($host !== parse_url($request->url(), PHP_URL_HOST) && str_contains($sent, $server->key())) {
                return true;
            }
        }

        return false;
    }
}
