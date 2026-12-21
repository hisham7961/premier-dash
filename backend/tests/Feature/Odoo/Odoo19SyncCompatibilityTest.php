<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Sync\DataSource;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncFailure;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use App\Models\UnitOfMeasure;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Odoo 19 live-sync compatibility.
 *
 * Eight models failed with HTTP 500 against the owner's Odoo 19 Online instance:
 * account.account, account.fiscal.position, res.partner, account.payment,
 * purchase.order.line, sale.order.line, stock.move and uom.uom. Each of them is registered
 * with a field Odoo 19 no longer has (`deprecated`/`company_id`, `country_code`, `mobile`,
 * `ref`/`is_internal_transfer`, `product_uom`, `product_uom_id`, `category_id`/`factor_inv`/
 * `uom_type`), no field map had been discovered, and the sync sent the registry's whole list.
 * Odoo's ORM answers an unknown field with `ValueError("Invalid field ...")`, which JSON-2
 * serialises as a 500.
 *
 * Every Odoo request here goes to Http::fake. The `fields_get` answers come from
 * tests/Fixtures/odoo19/fields_get.json, generated from the field definitions in the official
 * odoo/odoo 19.0 source; the error bodies follow `odoo/http.py`'s `serialize_exception`. This
 * proves the client's behaviour against those shapes — it is not a test against the owner's
 * live instance, which this environment never contacts.
 */
final class Odoo19SyncCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'odoo19-test-key-not-real-0000000000000000';

    private const BASE = 'https://odoo.example.test';

    private OdooConnection $connection;

    /** @var list<array{model: string, method: string, body: array<string, mixed>, headers: array<string, mixed>}> */
    private array $calls = [];

    /** @var array<string, array<string, mixed>> */
    private static array $fieldsGet = [];

    protected function setUp(): void
    {
        parent::setUp();

        [$this->connection] = $this->seedCompanies();

        Company::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 3,
            'name' => 'Third Company',
            'currency_code' => 'SAR',
            'country_code' => 'SA',
            'is_active' => true,
            'sequence' => 3,
        ]);

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill([
            'base_url' => self::BASE,
            'provider' => 'json2',
            'database_name' => null,
            'max_retries' => 2,
        ]);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();

        // An account a real owner would have: the address on this installation's list and approved
        // for this account, a live call recorded, read-only access confirmed, a company selected.
        // Without it the preflight refuses to queue a cycle at all, which is what it is for.
        //
        // After the key, not before: `setApiKey()` clears `verified_at`, deliberately — a replaced
        // key has never been proven against the server — so installing one and then claiming the
        // account is verified is the order a real setup follows too.
        $this->connection = $this->readyToSynchronise($this->connection->refresh());

        // The destination is approved for this account, which is what the owner does in the
        // Integration Center; `HostApprovalTest` covers what happens when it is not.
        $this->approveHost($this->connection);

        self::$fieldsGet = json_decode((string) file_get_contents(base_path('tests/Fixtures/odoo19/fields_get.json')), true);
    }

    /**
     * Models the fixture cannot be expected to contain, because base Odoo 19 does not have them.
     *
     * Two reasons, and they are different reasons.
     *
     * A `discovery` model is registered only so the subscription probe may ask whether it exists:
     * `sale.subscription` was removed in 17 and the two contract models belong to a community
     * module, so a stock Odoo 19 answers 404 for all three. Nothing is mirrored from them, and
     * `SubscriptionSourceTest` covers that condition instead.
     *
     * A model declaring a `module` IS mirrored, and ships with an Odoo app that a base install
     * does not have — `sale.subscription.plan` comes with the enterprise `sale_subscription`
     * module. The fixture is a `fields_get` dump of base Odoo 19, so it has no entry for one, and
     * a test asserting the fixture holds its fields would be asserting something about the
     * fixture rather than about Odoo. What actually protects the mirror there is capability
     * discovery: `SyncRunner` reports the step skipped, with the model named, on any database
     * that does not have it, and `SubscriptionMirrorTest` is where that is checked.
     *
     * @param  array<string, mixed>  $spec
     */
    private static function notInBaseOdoo19(array $spec): bool
    {
        return $spec['tier'] === 'discovery' || isset($spec['module']);
    }

    // ── Field compatibility ────────────────────────────────────────────────────────────

    #[Test]
    public function every_registered_model_keeps_its_required_fields_in_odoo_19(): void
    {
        foreach (ModelRegistry::all() as $model => $spec) {
            if (self::notInBaseOdoo19($spec)) {
                continue;
            }

            $fields = self::$fieldsGet[$model] ?? [];

            foreach ($spec['required'] as $field) {
                self::assertArrayHasKey($field, $fields, "{$model}.{$field} is required by the registry but absent from Odoo 19");
            }
        }
    }

    #[Test]
    public function the_fields_odoo_19_removed_are_never_requested_from_any_model(): void
    {
        $removed = [
            'res.partner' => ['mobile'],
            'uom.uom' => ['category_id', 'factor_inv', 'uom_type'],
            'account.account' => ['company_id', 'deprecated'],
            'account.fiscal.position' => ['country_code'],
            'account.payment' => ['is_internal_transfer', 'ref'],
            'sale.order.line' => ['product_uom'],
            'purchase.order.line' => ['product_uom'],
            'stock.move' => ['product_uom_id'],
        ];

        foreach (ModelRegistry::all() as $model => $spec) {
            if (self::notInBaseOdoo19($spec)) {
                continue;
            }

            $capability = $this->capability($model, self::$fieldsGet[$model]);
            $requested = CapabilityDiscovery::fieldsFor($model, $capability);

            foreach ($requested as $field) {
                self::assertArrayHasKey($field, self::$fieldsGet[$model], "{$model}: '{$field}' would be requested but Odoo 19 has no such field");
            }

            foreach ($removed[$model] ?? [] as $field) {
                self::assertNotContains($field, $requested, "{$model}: '{$field}' was removed in Odoo 19");
            }
        }

        // And the replacements are what is read instead.
        self::assertContains('product_uom_id', CapabilityDiscovery::fieldsFor('sale.order.line', $this->capability('sale.order.line', self::$fieldsGet['sale.order.line'])));
        self::assertContains('product_uom', CapabilityDiscovery::fieldsFor('stock.move', $this->capability('stock.move', self::$fieldsGet['stock.move'])));
        self::assertContains('memo', CapabilityDiscovery::fieldsFor('account.payment', $this->capability('account.payment', self::$fieldsGet['account.payment'])));
        self::assertContains('company_ids', CapabilityDiscovery::fieldsFor('account.account', $this->capability('account.account', self::$fieldsGet['account.account'])));
    }

    #[Test]
    public function a_sync_discovers_the_field_map_first_and_requests_only_what_odoo_has(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn () => [
                ['id' => 7, 'name' => 'Gulf Pharmacy', 'phone' => false, 'company_id' => false, 'commercial_partner_id' => [7, 'Gulf Pharmacy'], 'customer_rank' => 3, 'supplier_rank' => 0, 'write_date' => '2026-12-01 08:00:00'],
            ],
        ]);

        $job = $this->runner()->run('partners', 'initial');

        self::assertSame('succeeded', $job->status, (string) $job->error_summary);
        self::assertSame(['fields_get', 'search_count', 'search_read'], array_column($this->calls, 'method'));

        $read = $this->callsTo('res.partner', 'search_read')[0];
        self::assertNotContains('mobile', $read['body']['fields']);
        self::assertContains('phone', $read['body']['fields']);
        self::assertSame('write_date asc, id asc', $read['body']['order']);

        $partner = Partner::query()->withoutGlobalScopes()->where('odoo_id', 7)->firstOrFail();
        self::assertNull($partner->mobile, 'a field Odoo 19 does not have is null, not invented');
    }

    #[Test]
    public function a_failed_discovery_requests_nothing_rather_than_the_static_field_list(): void
    {
        $this->fakeOdoo([
            'res.partner/fields_get' => fn () => Http::response('<html><body>502 Bad Gateway</body></html>', 502),
        ]);

        $job = $this->runner()->run('partners', 'initial');

        self::assertSame('failed', $job->status);
        self::assertSame('discovery', $job->stage);
        self::assertSame([], $this->callsTo('res.partner', 'search_read'), 'no blind search_read after a failed discovery');
    }

    #[Test]
    public function a_missing_required_field_fails_the_model_by_name_instead_of_dropping_it(): void
    {
        $fields = self::$fieldsGet['sale.order.line'];
        unset($fields['price_subtotal']);

        $this->fakeOdoo(['sale.order.line/fields_get' => fn () => $fields]);

        $job = $this->runner()->run('sales_order_lines', 'initial');

        self::assertSame('failed', $job->status);
        self::assertSame('validation', $job->stage);
        self::assertStringContainsString('price_subtotal', (string) $job->error_summary);
        self::assertSame([], $this->callsTo('sale.order.line', 'search_read'));

        $error = SyncError::query()->firstOrFail();
        self::assertSame('missing_required_fields', $error->error_code);
        self::assertSame('price_subtotal', $error->context['field']);
        self::assertSame('deterministic', $error->context['retry']);
    }

    #[Test]
    public function missing_optional_fields_are_left_out_and_the_model_still_syncs(): void
    {
        $fields = self::$fieldsGet['res.partner'];
        unset($fields['vat'], $fields['customer_rank'], $fields['supplier_rank']);

        $this->fakeOdoo([
            'res.partner/fields_get' => fn () => $fields,
            'res.partner/search_read' => fn () => [['id' => 9, 'name' => 'Desert Clinic', 'write_date' => '2026-12-01 08:00:00']],
        ]);

        $job = $this->runner()->run('partners', 'initial');

        self::assertSame('succeeded', $job->status);
        $requested = $this->callsTo('res.partner', 'search_read')[0]['body']['fields'];
        self::assertNotContains('vat', $requested);
        self::assertNotContains('customer_rank', $requested);

        $capability = OdooCapability::query()->where('model', 'res.partner')->firstOrFail();
        self::assertContains('vat', $capability->missing_fields);
    }

    #[Test]
    public function a_field_hidden_from_the_integration_user_is_treated_as_absent(): void
    {
        // Odoo's fields_get drops a field behind a group the user is not in — stock.quant's
        // `value` needs stock.group_stock_manager. The sync must not ask for it.
        $fields = self::$fieldsGet['stock.quant'];
        unset($fields['value'], $fields['currency_id']);

        $this->fakeOdoo(['stock.quant/fields_get' => fn () => $fields]);

        $this->runner()->run('quants', 'initial');

        $requested = $this->callsTo('stock.quant', 'search_read')[0]['body']['fields'] ?? [];
        self::assertNotContains('value', $requested);
    }

    // ── Diagnostics and retry classification ───────────────────────────────────────────

    #[Test]
    public function an_invalid_field_500_is_diagnosed_sanitised_and_not_retried(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn () => Http::response([
                'name' => 'builtins.ValueError',
                'message' => "Invalid field 'mobile' on 'res.partner'",
                'arguments' => ["Invalid field 'mobile' on 'res.partner'"],
                'context' => [],
                'debug' => "Traceback (most recent call last):\n  File \"/home/odoo/src/odoo/odoo/http.py\"\nValueError: Invalid field 'mobile' on 'res.partner' ".self::KEY,
            ], 500),
        ]);

        $before = CarbonImmutable::parse('2026-11-30 00:00:00');
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'model' => 'res.partner',
            'step_key' => 'partners',
            'company_id' => null,
            'cursor_write_date' => $before,
            'backfill_complete' => true,
        ]);

        $job = $this->runner()->run('partners', 'incremental');

        self::assertSame('failed', $job->status);
        self::assertSame('read', $job->stage);
        self::assertCount(1, $this->callsTo('res.partner', 'search_read'), 'a deterministic 500 must not be retried in a loop');

        $error = SyncError::query()->firstOrFail();
        self::assertSame('invalid_field', $error->error_code);
        self::assertSame('res.partner', $error->context['model']);
        self::assertSame('search_read', $error->context['method']);
        self::assertSame(500, $error->context['http_status']);
        self::assertSame('builtins.ValueError', $error->context['odoo_exception']);
        self::assertSame('mobile', $error->context['field']);
        self::assertSame('read', $error->context['stage']);
        self::assertSame('deterministic', $error->context['retry']);

        $stored = json_encode([$error->message, $error->context, $job->error_summary]);
        self::assertStringNotContainsString('Traceback', (string) $stored);
        self::assertStringNotContainsString(self::KEY, (string) $stored);
        self::assertStringNotContainsString('/home/odoo', (string) $stored);

        $checkpoint = SyncCheckpoint::query()->where('step_key', 'partners')->firstOrFail();
        self::assertSame($before->toDateTimeString(), $checkpoint->cursor_write_date->toDateTimeString(), 'a failed read never moves the checkpoint');
        self::assertSame('deterministic', $checkpoint->last_failure_kind);
        self::assertSame(1, $checkpoint->consecutive_failures);

        // One model's bad request does not open the breaker for every other model.
        self::assertSame('closed', $this->connection->fresh()->circuit_state ?? 'closed');
    }

    #[Test]
    public function a_gateway_failure_is_transient_and_is_retried(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn () => Http::response('<html>503 Service Unavailable</html>', 503),
        ]);

        $job = $this->runner()->run('partners', 'initial');

        self::assertSame('failed', $job->status);
        self::assertCount(3, $this->callsTo('res.partner', 'search_read'), 'max_retries = 2, so three attempts');
        self::assertSame('transient', SyncCheckpoint::query()->where('step_key', 'partners')->value('last_failure_kind'));
    }

    #[Test]
    public function the_diagnosis_names_the_field_in_every_way_odoo_19_phrases_it(): void
    {
        self::assertSame('mobile', OdooErrorDiagnostics::fieldFrom("Invalid field 'mobile' on 'res.partner'", 'res.partner'));
        self::assertSame('factor_inv', OdooErrorDiagnostics::fieldFrom("Invalid field 'factor_inv' on model 'uom.uom'", 'uom.uom'));
        self::assertSame('company_id', OdooErrorDiagnostics::fieldFrom('Invalid field account.account.company_id in condition (\'company_id\', \'in\', [1, 2, 3])', 'account.account'));
        self::assertNull(OdooErrorDiagnostics::fieldFrom('Access to unauthorized or invalid companies.', 'res.partner'));
    }

    #[Test]
    public function a_diagnosis_never_carries_business_values(): void
    {
        $diagnosis = OdooErrorDiagnostics::diagnose('res.partner', 'search_read', 500, (string) json_encode([
            'name' => 'odoo.exceptions.ValidationError',
            'message' => "The partner 'Fatima Al-Sabah' (fatima@example.com, +965 5555 1234) is invalid\nTraceback: secret",
            'debug' => 'Traceback (most recent call last): ...',
        ]));

        self::assertSame('deterministic', $diagnosis['retry']);
        self::assertStringNotContainsString('Fatima', (string) $diagnosis['odoo_message']);
        self::assertStringNotContainsString('fatima@example.com', (string) $diagnosis['odoo_message']);
        self::assertStringNotContainsString('5555', (string) $diagnosis['odoo_message']);
        self::assertStringNotContainsString('Traceback', (string) $diagnosis['odoo_message']);
        self::assertArrayNotHasKey('debug', $diagnosis);

        $busy = OdooErrorDiagnostics::diagnose('sale.order', 'search_read', 500, (string) json_encode([
            'name' => 'psycopg2.errors.SerializationFailure', 'message' => 'could not serialize access',
        ]));
        self::assertSame('transient', $busy['retry']);
    }

    // ── Connection details ────────────────────────────────────────────────────────────

    #[Test]
    public function an_empty_database_name_sends_no_database_header(): void
    {
        $this->fakeOdoo();
        $this->runner()->run('currencies', 'initial');

        foreach ($this->calls as $call) {
            self::assertArrayNotHasKey('X-Odoo-Database', $call['headers']);
            self::assertSame(['Bearer '.self::KEY], $call['headers']['Authorization']);
        }

        $this->calls = [];
        $this->connection->forceFill(['database_name' => 'your-company-db'])->save();
        $this->fakeOdoo();
        $this->runner()->run('currencies', 'initial');

        self::assertSame(['your-company-db'], $this->calls[0]['headers']['X-Odoo-Database']);
    }

    #[Test]
    public function changing_the_server_or_the_key_forgets_the_field_map(): void
    {
        $this->capability('res.partner', self::$fieldsGet['res.partner']);

        CapabilityDiscovery::invalidate($this->connection);

        $capability = OdooCapability::query()->where('model', 'res.partner')->firstOrFail();
        $discovery = new CapabilityDiscovery(app(OdooProvider::class), $this->connection);
        self::assertTrue($discovery->isStale($capability));
    }

    // ── Multi-company ─────────────────────────────────────────────────────────────────

    #[Test]
    public function every_authorised_company_is_in_the_context_and_the_domain(): void
    {
        $this->fakeOdoo();

        $this->runner()->run('partners', 'initial');

        $read = $this->callsTo('res.partner', 'search_read')[0]['body'];
        self::assertSame([1, 2, 3], $read['context']['allowed_company_ids']);
        self::assertContains(['company_id', 'in', [1, 2, 3]], $read['domain']);
        // A partner with no company is shared, and stays visible.
        self::assertContains(['company_id', '=', false], $read['domain']);
    }

    #[Test]
    public function the_chart_of_accounts_is_read_one_company_at_a_time_through_company_ids(): void
    {
        $this->fakeOdoo([
            'account.account/search_read' => function (array $body) {
                $company = $body['context']['allowed_company_ids'][0];

                return match ($company) {
                    1 => [['id' => 10, 'code' => '101000', 'name' => 'Cash KW', 'account_type' => 'asset_cash', 'company_ids' => [1], 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
                        ['id' => 99, 'code' => '400000', 'name' => 'Shared Sales', 'account_type' => 'income', 'company_ids' => [1, 2], 'active' => true, 'write_date' => '2026-12-01 08:00:00']],
                    2 => [['id' => 20, 'code' => '101100', 'name' => 'Cash AE', 'account_type' => 'asset_cash', 'company_ids' => [2], 'active' => false, 'write_date' => '2026-12-01 08:00:00'],
                        ['id' => 99, 'code' => '400000', 'name' => 'Shared Sales', 'account_type' => 'income', 'company_ids' => [1, 2], 'active' => true, 'write_date' => '2026-12-01 08:00:00']],
                    3 => [['id' => 30, 'code' => '101200', 'name' => 'Cash SA', 'account_type' => 'asset_cash', 'company_ids' => [3], 'active' => true, 'write_date' => '2026-12-01 08:00:00']],
                };
            },
        ]);

        $job = $this->runner()->run('accounts', 'initial');

        self::assertSame('succeeded', $job->status, (string) $job->error_summary);

        $reads = $this->callsTo('account.account', 'search_read');
        self::assertSame([[1], [2], [3]], array_map(fn (array $c) => $c['body']['context']['allowed_company_ids'], $reads));

        foreach ($reads as $read) {
            self::assertNotContains('company_id', $read['body']['fields']);
            self::assertNotContains('deprecated', $read['body']['fields']);
            self::assertSame('company_ids', $read['body']['domain'][0][0], 'the domain filters on company_ids, the field Odoo 19 has');
        }

        $codes = DB::table('accounting_accounts')->orderBy('odoo_id')->pluck('code', 'odoo_id')->all();
        self::assertSame(['10' => '101000', '20' => '101100', '30' => '101200', '99' => '400000'], array_map('strval', $codes) + []);
        self::assertSame(1, DB::table('accounting_accounts')->where('odoo_id', 99)->count(), 'a shared account is mirrored once');
        self::assertTrue((bool) DB::table('accounting_accounts')->where('odoo_id', 20)->value('deprecated'), 'an archived account (active = false) is deprecated');

        $companyOf = fn (int $odooId) => (int) DB::table('companies')->where('id', DB::table('accounting_accounts')->where('odoo_id', $odooId)->value('company_id'))->value('odoo_id');
        self::assertSame(3, $companyOf(30));
        self::assertSame(1, $companyOf(99));
    }

    // ── Units of measure ──────────────────────────────────────────────────────────────

    #[Test]
    public function odoo_19_units_convert_through_their_reference_tree(): void
    {
        // As uom/data/uom_data.xml defines them in 19.0: Units is a root, Dozens is 12 Units,
        // kg is a root, g is 0.001 kg. `factor` is Odoo's computed size in the root unit.
        $this->fakeOdoo([
            'uom.uom/search_read' => fn () => [
                ['id' => 1, 'name' => 'Units', 'relative_uom_id' => false, 'relative_factor' => 1.0, 'factor' => 1.0, 'parent_path' => '1/', 'rounding' => 0.01, 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 2, 'name' => 'Dozens', 'relative_uom_id' => [1, 'Units'], 'relative_factor' => 12.0, 'factor' => 12.0, 'parent_path' => '1/2/', 'rounding' => 0.01, 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 12, 'name' => 'kg', 'relative_uom_id' => false, 'relative_factor' => 1.0, 'factor' => 1.0, 'parent_path' => '12/', 'rounding' => 0.01, 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 13, 'name' => 'g', 'relative_uom_id' => [12, 'kg'], 'relative_factor' => 0.001, 'factor' => 0.001, 'parent_path' => '12/13/', 'rounding' => 0.01, 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
            ],
        ]);

        $job = $this->runner()->run('units_of_measure', 'initial');
        self::assertSame('succeeded', $job->status, (string) $job->error_summary);

        $requested = $this->callsTo('uom.uom', 'search_read')[0]['body']['fields'];
        foreach (['category_id', 'factor_inv', 'uom_type'] as $legacy) {
            self::assertNotContains($legacy, $requested);
        }

        (new PostSyncPasses($this->connection))->runAll();

        $dozen = UnitOfMeasure::query()->where('odoo_id', 2)->firstOrFail();
        self::assertSame('reference:1', $dozen->unit_group);
        self::assertSame(0, bccomp_safe((string) $dozen->factor_inv, '12'), 'one dozen is twelve units — Odoo 19 factor is reference units per unit');
        self::assertNull($dozen->factor, 'the legacy factor is not derived for a 19.0 unit');
        self::assertSame('Units', $dozen->reference_name);

        $gram = UnitOfMeasure::query()->where('odoo_id', 13)->firstOrFail();
        self::assertSame('reference:12', $gram->unit_group);
        self::assertSame('kg', $gram->reference_name);

        // Pieces and dozens add up in pieces; kilograms never join them.
        $alias = UnitBasis::ALIAS;
        $groups = DB::table('units_of_measure as '.$alias)
            ->whereIn($alias.'.odoo_id', [1, 2])
            ->selectRaw('count(distinct '.UnitBasis::group($alias).') as n')
            ->value('n');
        self::assertSame(1, (int) $groups);

        $total = DB::table('units_of_measure as '.$alias)
            ->whereIn($alias.'.odoo_id', [1, 2])
            ->whereRaw(UnitBasis::usable($alias))
            ->selectRaw('sum(1 * '.UnitBasis::toReference($alias).') as total')
            ->value('total');
        self::assertSame(0, bccomp_safe((string) $total, '13'), 'one unit and one dozen are thirteen units');

        self::assertNotSame($dozen->unit_group, $gram->unit_group, 'mass and count never convert into each other');
    }

    #[Test]
    public function a_root_unit_whose_own_factor_is_not_one_is_rescaled_into_itself(): void
    {
        $this->fakeOdoo([
            'uom.uom/search_read' => fn () => [
                ['id' => 40, 'name' => 'Box', 'relative_uom_id' => false, 'relative_factor' => 10.0, 'factor' => 10.0, 'parent_path' => '40/', 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 41, 'name' => 'Pallet', 'relative_uom_id' => [40, 'Box'], 'relative_factor' => 50.0, 'factor' => 500.0, 'parent_path' => '40/41/', 'active' => true, 'write_date' => '2026-12-01 08:00:00'],
            ],
        ]);

        $this->runner()->run('units_of_measure', 'initial');
        (new PostSyncPasses($this->connection))->runAll();

        self::assertSame(0, bccomp_safe((string) UnitOfMeasure::query()->where('odoo_id', 41)->value('factor_inv'), '50'), 'a pallet is fifty boxes');
        self::assertSame(0, bccomp_safe((string) UnitOfMeasure::query()->where('odoo_id', 40)->value('factor_inv'), '1'));
        self::assertSame('Box', UnitOfMeasure::query()->where('odoo_id', 41)->value('reference_name'));
    }

    #[Test]
    public function a_legacy_unit_keeps_its_category_semantics(): void
    {
        $this->capability('uom.uom', ['id' => [], 'name' => [], 'category_id' => [], 'factor' => [], 'factor_inv' => [], 'uom_type' => [], 'write_date' => []]);
        $this->fakeOdoo([
            'uom.uom/fields_get' => fn () => ['id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'category_id' => ['type' => 'many2one'], 'factor' => ['type' => 'float'], 'factor_inv' => ['type' => 'float'], 'uom_type' => ['type' => 'selection'], 'write_date' => ['type' => 'datetime']],
            'uom.uom/search_read' => fn () => [
                ['id' => 1, 'name' => 'Units', 'category_id' => [1, 'Unit'], 'factor' => 1.0, 'factor_inv' => 1.0, 'uom_type' => 'reference', 'write_date' => '2026-12-01 08:00:00'],
                ['id' => 2, 'name' => 'Dozens', 'category_id' => [1, 'Unit'], 'factor' => 0.08333333333333333, 'factor_inv' => 12.0, 'uom_type' => 'bigger', 'write_date' => '2026-12-01 08:00:00'],
            ],
        ]);

        $this->runner()->run('units_of_measure', 'initial');
        (new PostSyncPasses($this->connection))->runAll();

        $dozen = UnitOfMeasure::query()->where('odoo_id', 2)->firstOrFail();
        self::assertSame('category:1', $dozen->unit_group);
        self::assertSame(0, bccomp_safe((string) $dozen->factor_inv, '12'));
        self::assertSame('Units', $dozen->reference_name);
    }

    // ── Status and recovery ───────────────────────────────────────────────────────────

    #[Test]
    public function an_empty_model_succeeds_and_a_failed_one_is_never_reported_as_succeeded(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn () => Http::response(['name' => 'builtins.ValueError', 'message' => "Invalid field 'mobile' on 'res.partner'"], 500),
        ]);

        $empty = $this->runner()->run('currencies', 'initial');
        $failed = $this->runner()->run('partners', 'initial');

        self::assertSame('succeeded', $empty->status);
        self::assertSame(0, (int) $empty->records_read);
        self::assertSame('failed', $failed->status);

        $partners = SyncCheckpoint::query()->where('step_key', 'partners')->firstOrFail();
        self::assertNull($partners->last_success_at, 'a model that never synced has no success time to show as fresh');
        self::assertFalse($partners->backfill_complete);
        self::assertSame(['partners'], RunOdooSyncCycle::failedSteps($this->connection, ['currencies', 'partners']));
    }

    #[Test]
    public function a_retry_of_a_failed_model_keeps_what_was_imported_and_links_it_up(): void
    {
        // A payment mirrored while res.partner was failing: Odoo's partner id kept, link null.
        $company = Company::query()->where('odoo_id', 1)->firstOrFail();
        DB::table('payments')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 900, 'company_id' => $company->id,
            'payment_type' => 'inbound', 'state' => 'paid', 'date' => '2026-12-01', 'amount' => '150.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'partner_odoo_id' => 7, 'partner_id' => null,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // First attempt fails on the removed field; the retry, with a correct field map,
        // succeeds. One fake for both: Laravel keeps the first registered stub.
        $broken = true;
        $this->fakeOdoo([
            'res.partner/search_read' => function () use (&$broken) {
                return $broken
                    ? Http::response(['name' => 'builtins.ValueError', 'message' => "Invalid field 'mobile' on 'res.partner'"], 500)
                    : [['id' => 7, 'name' => 'Gulf Pharmacy', 'write_date' => '2026-12-01 08:00:00']];
            },
        ]);
        $this->runner()->run('partners', 'initial');
        self::assertSame(1, DB::table('payments')->count(), 'previously imported records survive a failed model');

        $broken = false;
        $mode = RunOdooSyncCycle::retryMode($this->connection, 'partners');
        self::assertSame('initial', $mode, 'a model that never completed is re-read whole');

        $job = $this->runner()->run('partners', $mode);
        self::assertSame('succeeded', $job->status, (string) $job->error_summary);

        (new PostSyncPasses($this->connection))->runAll();

        $partnerId = Partner::query()->withoutGlobalScopes()->where('odoo_id', 7)->value('id');
        self::assertSame($partnerId, DB::table('payments')->where('odoo_id', 900)->value('partner_id'));

        $checkpoint = SyncCheckpoint::query()->where('step_key', 'partners')->firstOrFail();
        self::assertSame(0, $checkpoint->consecutive_failures);
        self::assertNull($checkpoint->last_failure_kind);
        self::assertTrue($checkpoint->backfill_complete);
        self::assertSame([], RunOdooSyncCycle::failedSteps($this->connection, ['partners']));
    }

    #[Test]
    public function the_scheduler_does_not_resend_a_deterministically_failing_request(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id, 'model' => 'res.partner', 'step_key' => 'partners',
            'company_id' => null, 'consecutive_failures' => 1, 'last_failure_kind' => 'deterministic',
            'last_attempt_at' => now()->subMinutes(30), 'backfill_complete' => false,
        ]);
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id, 'model' => 'sale.order', 'step_key' => 'sales_orders',
            'company_id' => null, 'consecutive_failures' => 1, 'last_failure_kind' => 'transient',
            'last_attempt_at' => now()->subMinutes(30), 'backfill_complete' => false,
        ]);

        Bus::fake();
        (new RunOdooSyncCycle($this->connection->id, ['partners', 'sales_orders'], 'incremental', true))->handle();

        Bus::assertChained([
            fn (SyncOdooStep $job) => $job->stepKey === 'sales_orders',
            RunPostSyncPasses::class,
        ]);
    }

    #[Test]
    public function the_owner_can_retry_only_the_failed_models(): void
    {
        $this->seedPermissions();
        $admin = $this->userWithEverything();
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);

        SyncJob::query()->create(['odoo_connection_id' => $this->connection->id, 'model' => 'res.partner', 'step_key' => 'partners', 'mode' => 'initial', 'status' => 'failed', 'started_at' => now()]);
        SyncJob::query()->create(['odoo_connection_id' => $this->connection->id, 'model' => 'res.currency', 'step_key' => 'currencies', 'mode' => 'initial', 'status' => 'succeeded', 'started_at' => now()]);
        SyncJob::query()->create(['odoo_connection_id' => $this->connection->id, 'model' => 'uom.uom', 'step_key' => 'units_of_measure', 'mode' => 'initial', 'status' => 'partial', 'started_at' => now()]);

        Bus::fake();

        $this->postJson('/api/v1/admin/sync/run', ['failed_only' => true])
            ->assertStatus(202)
            ->assertJsonPath('data.steps', ['partners', 'units_of_measure']);

        Bus::assertDispatched(RunOdooSyncCycle::class, fn (RunOdooSyncCycle $job) => $job->failedOnly && $job->stepKeys === ['partners', 'units_of_measure']);
    }

    // ── Demo and live ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_demo_badge_follows_the_data_source_not_the_environment_flag(): void
    {
        config(['premier.demo_mode' => true]);

        $this->connection->forceFill(['provider' => 'mock'])->save();
        self::assertSame('demo', DataSource::describe()['state']);

        $this->connection->forceFill(['provider' => 'json2'])->save();
        self::assertSame('live', DataSource::describe()['state'], 'PREMIER_DEMO_MODE alone does not make live data demo');
        self::assertFalse(DataSource::isDemo());
    }

    #[Test]
    public function demo_leftovers_after_going_live_are_reported_as_mixed_and_never_deleted(): void
    {
        $switchedAt = CarbonImmutable::now()->subDay();

        // Demo rows written before the switch…
        DB::table('partners')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 5001, 'name' => 'Demo Customer',
            'synced_at' => $switchedAt->subHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('companies')->update(['synced_at' => now()]);

        AuditLog::query()->create([
            'action' => 'odoo.provider_switched', 'actor_type' => 'user',
            'subject_type' => OdooConnection::class, 'subject_id' => (string) $this->connection->id,
            'context' => ['from' => 'mock', 'to' => 'json2'], 'created_at' => $switchedAt,
        ]);

        self::assertSame('mixed', DataSource::describe()['state']);
        self::assertTrue(DataSource::isDemo(), 'a mirror holding demo leftovers is not labelled live');
        self::assertSame(1, DataSource::residue($this->connection)['partners']);

        $this->artisan('odoo:data-source')->assertSuccessful();
        self::assertSame(1, DB::table('partners')->where('odoo_id', 5001)->count(), 'reporting deletes nothing');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    // ── A redirect is not a result ─────────────────────────────────────────────────────

    /**
     * The owner's second account, reproduced from the one thing that explains every symptom.
     *
     * `allow_redirects` is false on every Odoo request — deliberately, because following one could
     * leave the allowlisted host — so a 3xx arrives at `interpret()` as the response. Nothing below
     * 400 was handled, so it fell through to the success path and `$response->json()` answered
     * `null`. Then every caller turned that null into an answer of its own.
     *
     * An Odoo Online database answers a request it will not authenticate by redirecting to its
     * login page. So an account whose key that database does not accept reported, all at once: a
     * connection test saying *"Connected. 0 company(ies) visible"*, a health state of **healthy**,
     * and thirty-three datasets failing with *"Odoo returned no field definitions"*. One missing
     * branch, every symptom.
     */
    #[Test]
    public function a_login_redirect_is_refused_rather_than_read_as_an_empty_answer(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): mixed => Http::response('', 303, [
                'Location' => self::BASE.'/web/login',
            ]),
        ]);

        $refused = null;

        try {
            app(OdooProvider::class)->fieldsGet('account.move');
        } catch (OdooException $e) {
            $refused = $e;
        }

        self::assertNotNull($refused, 'a redirect must not be read as an answer');

        /*
         * And it says WHICH redirect. "A redirect, so probably the key" was true and not
         * actionable: Odoo sends the login page when it knows the database and will not
         * authenticate, its database selector when it does not know which database to use, and a
         * proxy sends you somewhere else entirely — three different things to go and fix. An owner
         * told to reissue a key while Odoo is asking which database to use reissues keys for ever.
         */
        self::assertSame('redirect_to_login', $refused->errorCode);
        self::assertStringContainsString('redirect', $refused->getMessage());
        self::assertStringContainsString('will not authenticate', $refused->getMessage());
        self::assertStringContainsString('/web/login', $refused->getMessage(), 'and where it pointed');
        self::assertSame(
            SyncFailure::PERMANENT,
            SyncFailure::describe($refused->errorCode)['permanent'] ? SyncFailure::PERMANENT : SyncFailure::TRANSIENT,
            'a login page does not become a field map by being asked again',
        );
    }

    /**
     * The same redirect on a count, which is how the connection reported itself healthy.
     *
     * `is_numeric(null)` is false and the answer was `0`. Nought is a real answer and this was not
     * one: an integration user that can see no company cannot mirror anything, and "Connected. 0
     * company(ies) visible" is a sentence nobody would write on purpose.
     */
    #[Test]
    public function a_redirect_on_a_count_is_not_nought(): void
    {
        $this->fakeOdoo([
            'res.company/search_count' => fn (): mixed => Http::response('', 302, [
                'Location' => self::BASE.'/odoo',
            ]),
        ]);

        $this->expectException(OdooException::class);

        app(OdooProvider::class)->searchCount('res.company', []);
    }

    /** And on a read, where an empty page would be records this platform invented. */
    #[Test]
    public function a_redirect_on_a_read_is_not_an_empty_page(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn (): mixed => Http::response('', 307, [
                'Location' => self::BASE.'/web/login',
            ]),
        ]);

        $this->expectException(OdooException::class);

        app(OdooProvider::class)->searchRead('res.partner', [], ['id'], 0, 10);
    }

    /**
     * A 200 carrying a proxy's HTML is not a result either, and for the same reason.
     *
     * A load balancer or a maintenance page can answer 200 with a page. `$response->json()` is
     * null for that exactly as it is for a redirect, with the same consequence one layer down.
     */
    #[Test]
    public function a_two_hundred_that_is_not_json_is_not_an_answer(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): mixed => Http::response(
                '<html><body>Service temporarily unavailable</body></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);

        $refused = null;

        try {
            app(OdooProvider::class)->fieldsGet('account.move');
        } catch (OdooException $e) {
            $refused = $e;
        }

        self::assertNotNull($refused);
        self::assertStringContainsString('not JSON', $refused->getMessage());
        self::assertStringContainsString('proxy', $refused->getMessage());
    }

    /**
     * The provider's own refusals, which the client's 3xx branch now stands in front of.
     *
     * Both are defence in depth and both need a test of their own, because a guard whose only
     * witness is another guard is a guard nobody has watched work. Driven with a 200 carrying
     * valid JSON of the wrong shape, which the client passes through by design — Odoo's answer, in
     * a shape this platform does not recognise.
     */
    #[Test]
    public function a_field_map_that_is_not_a_map_is_refused_rather_than_emptied(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): mixed => Http::response('7', 200, ['Content-Type' => 'application/json']),
        ]);

        $refused = null;

        try {
            app(OdooProvider::class)->fieldsGet('account.move');
        } catch (OdooException $e) {
            $refused = $e;
        }

        self::assertNotNull($refused, 'an answer that is not a field map is not an empty field map');
        self::assertSame('not_a_field_map', $refused->errorCode);
    }

    #[Test]
    public function a_count_that_is_not_a_number_is_refused_rather_than_zeroed(): void
    {
        $this->fakeOdoo([
            'res.company/search_count' => fn (): mixed => Http::response('{"companies":[]}', 200, ['Content-Type' => 'application/json']),
        ]);

        $refused = null;

        try {
            app(OdooProvider::class)->searchCount('res.company', []);
        } catch (OdooException $e) {
            $refused = $e;
        }

        self::assertNotNull($refused, 'nought is a real answer and this is not one');
        self::assertSame('not_a_count', $refused->errorCode);
    }

    /**
     * An empty field map that Odoo really did send is still reported as Odoo's own answer.
     *
     * The correction must not turn every empty answer into a transport failure: a model that
     * genuinely exposes no field to this integration user is a different fact from a server that
     * never answered, and `CapabilityDiscovery` has its own sentence for it.
     */
    #[Test]
    public function an_empty_field_map_odoo_really_sent_is_still_odoos_own_answer(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): array => [],
        ]);

        self::assertSame([], app(OdooProvider::class)->fieldsGet('account.move'));
    }

    /**
     * The other protocol's envelope is diagnosed, not unwrapped and not emptied.
     *
     * This platform posts to `/json/2/`, whose body is the result. Odoo's older `/jsonrpc`
     * endpoint — and a gateway that translates one for the other — answers
     * `{"jsonrpc": …, "id": …, "result": …}` instead, which used to reach `searchRead` as an
     * associative array and fall out of its `default` arm as an empty page.
     *
     * The repository's own `HostApprovalTest` faked that envelope and passed, which is how long
     * a fabricated empty answer can hide a protocol disagreement. Diagnosed rather than
     * unwrapped: silently accepting it would hide which endpoint a deployment answers on.
     */
    #[Test]
    public function a_jsonrpc_envelope_is_refused_rather_than_read_as_a_page(): void
    {
        $this->fakeOdoo([
            'res.partner/search_read' => fn (): mixed => Http::response(
                ['jsonrpc' => '2.0', 'id' => 1, 'result' => []], 200,
            ),
        ]);

        $refused = null;

        try {
            app(OdooProvider::class)->searchRead('res.partner', [], ['id'], 0, 1);
        } catch (OdooException $e) {
            $refused = $e;
        }

        self::assertNotNull($refused, 'an envelope of the other protocol is not a page of records');
        self::assertSame('jsonrpc_envelope', $refused->errorCode);
        self::assertStringContainsString('/json/2/', $refused->getMessage());
    }

    /**
     * A model whose fields really are named like an envelope's keys is not mistaken for one.
     *
     * The guard above reads the body's keys, so it has to be strict enough that a real answer
     * carrying a field called `result` still arrives. `fields_get` returns every field of the
     * model, so a real one never has only those four keys — and the test says so rather than
     * leaving the next reader to reason it out.
     */
    #[Test]
    public function a_real_answer_that_happens_to_carry_a_result_field_still_arrives(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): array => [
                'result' => ['string' => 'Result', 'type' => 'char'],
                'name' => ['string' => 'Number', 'type' => 'char'],
            ],
        ]);

        self::assertArrayHasKey('result', app(OdooProvider::class)->fieldsGet('account.move'));
    }

    /**
     * A failed discovery leaves a row the owner can read, not a line on a log channel.
     *
     * `RefreshOdooCapabilities` answered a failed model with one `Log::channel('odoo')` line and
     * nothing else, so a run could report *33 of 33 failed* with the reason for every one of
     * them nowhere in the product. That is what the owner's second account did. `sync_errors` is
     * where every other failure in this module already goes, and both the Integration Center and
     * the diagnostics endpoint read it.
     */
    #[Test]
    public function a_discovery_that_fails_records_what_odoo_said_against_the_model(): void
    {
        $this->fakeOdoo([
            'account.move/fields_get' => fn (): mixed => Http::response('', 302, ['Location' => '/web/login']),
        ]);

        (new RefreshOdooCapabilities($this->connection->id))->handle(app(OdooProvider::class));

        $error = SyncError::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'account.move')
            ->first();

        self::assertNotNull($error, 'a model whose discovery failed must say so where the owner reads');
        self::assertSame('redirect_to_login', $error->error_code, 'and which redirect it was');
        self::assertSame('discovery', $error->context['stage'] ?? null);
        self::assertStringContainsString('redirect', $error->message);
    }

    private function runner(): SyncRunner
    {
        $this->app['auth']->forgetGuards();

        return new SyncRunner($this->connection->fresh(), app(OdooProvider::class));
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function capability(string $model, array $fields): OdooCapability
    {
        return OdooCapability::query()->updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => $model],
            ['available' => true, 'readable' => true, 'fields' => $fields, 'missing_fields' => [], 'probed_at' => now()],
        );
    }

    /**
     * Route every JSON-2 call to a handler, recording it. fields_get answers from the Odoo 19
     * fixture, search_count with 0 and search_read with an empty page, unless overridden.
     *
     * @param  array<string, \Closure>  $routes  "model/method" => fn (array $body) => array|Response
     */
    private function fakeOdoo(array $routes = []): void
    {
        Http::fake(function (HttpRequest $request) use ($routes) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            [, , , $model, $method] = explode('/', $path);
            $body = $request->data();

            $this->calls[] = ['model' => $model, 'method' => $method, 'body' => $body, 'headers' => $request->headers()];

            $handler = $routes["{$model}/{$method}"] ?? null;

            if ($handler !== null) {
                $answer = $handler($body);

                return is_array($answer) ? Http::response($answer) : $answer;
            }

            return match ($method) {
                'fields_get' => Http::response(self::$fieldsGet[$model] ?? []),
                'search_count' => Http::response('0'),
                default => Http::response([]),
            };
        });
    }

    /**
     * @return list<array{model: string, method: string, body: array<string, mixed>, headers: array<string, mixed>}>
     */
    private function callsTo(string $model, string $method): array
    {
        return array_values(array_filter($this->calls, fn (array $c) => $c['model'] === $model && $c['method'] === $method));
    }
}

/**
 * Compare two decimals without bcmath, which this suite does not require.
 */
function bccomp_safe(string $a, string $b): int
{
    return abs((float) $a - (float) $b) < 1e-9 ? 0 : ((float) $a <=> (float) $b);
}
