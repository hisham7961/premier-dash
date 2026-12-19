<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Sync\SyncRunner;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * The release gate of V3 §49, for the proofs the rest of the suite does not already make.
 *
 * §49 lists twenty properties and calls the suite that proves them a release gate. Most were
 * already pinned somewhere — `CompanyIsolationTest` for a company's records, `GlobalSearchTest`
 * for search, `ExportRevocationTest` for files, `NotificationRevocationTest` for alerts,
 * `AiConversationTest` for history, `ScopeSelectionTest` for combining and
 * `ConnectionIsolationTest` for colliding ids. Re-asserting those here would mean two tests
 * owning one property, and the second one rots.
 *
 * What is here is what nothing else asserted: that one account's import cannot touch another's
 * rows or checkpoints, that a failure in one leaves the other alone, and that a cached figure
 * cannot be handed to a scope it was not computed for. `docs/v3/ISOLATION_TEST_MATRIX.md` maps
 * all twenty to the test that proves each.
 */
final class IsolationGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    /** §49.1 — importing connection B cannot overwrite connection A. */
    #[Test]
    public function importing_one_account_does_not_overwrite_the_others_rows(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        // Alpha's customer 500, already mirrored.
        Partner::query()->create([
            'odoo_connection_id' => $alpha->id,
            'odoo_id' => 500,
            'company_id' => $alphaFirst->id,
            'name' => 'Alpha Customer',
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'synced_at' => now(),
        ]);

        // Beta syncs its own customer 500 — a different business with the same number.
        $provider = new RecordingProvider(pages: [[[
            'id' => 500,
            'name' => 'Beta Customer',
            'is_company' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
            'write_date' => '2026-06-01 10:00:00',
        ]]]);

        (new SyncRunner($beta, $provider))->run('partners', 'initial');

        $rows = Partner::query()
            ->withoutCompanyScope()
            ->where('odoo_id', 500)
            ->orderBy('odoo_connection_id')
            ->pluck('name', 'odoo_connection_id')
            ->all();

        self::assertCount(2, $rows, "Beta's import collapsed onto Alpha's row.");
        self::assertSame('Alpha Customer', $rows[$alpha->id], "Alpha's customer was renamed by Beta's import.");
        self::assertSame('Beta Customer', $rows[$beta->id]);
    }

    /** §49.14 — synchronising one connection cannot alter another connection. */
    #[Test]
    public function synchronising_one_account_leaves_the_others_checkpoint_alone(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $alphaCursor = CarbonImmutable::parse('2026-01-01 00:00:00');

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $alpha->id,
            'model' => 'res.partner',
            'step_key' => 'partners',
            'company_id' => null,
            'cursor_write_date' => $alphaCursor,
            'last_success_at' => $alphaCursor,
        ]);

        (new SyncRunner($beta, new RecordingProvider(pages: [[]])))->run('partners', 'incremental');

        $alphaAfter = SyncCheckpoint::query()
            ->where('odoo_connection_id', $alpha->id)
            ->where('step_key', 'partners')
            ->firstOrFail();

        self::assertSame(
            $alphaCursor->toDateTimeString(),
            CarbonImmutable::parse($alphaAfter->cursor_write_date)->toDateTimeString(),
            "Beta's run moved Alpha's cursor, which would silently skip everything Alpha wrote in between.",
        );

        self::assertSame(
            2,
            SyncCheckpoint::query()->where('step_key', 'partners')->count(),
            'The two accounts share one checkpoint row rather than holding one each.',
        );
    }

    /** §49.18 — a failed synchronisation cannot corrupt another account's checkpoint. */
    #[Test]
    public function a_failure_in_one_account_does_not_touch_the_others_checkpoint(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $alphaCursor = CarbonImmutable::parse('2026-03-05 08:00:00');

        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $alpha->id,
            'model' => 'res.partner',
            'step_key' => 'partners',
            'company_id' => null,
            'cursor_write_date' => $alphaCursor,
            'last_success_at' => $alphaCursor,
            'consecutive_failures' => 0,
        ]);

        $runner = new SyncRunner($beta, new RecordingProvider(throw: new RuntimeException('Odoo fell over')));

        try {
            $runner->run('partners', 'incremental');
        } catch (\Throwable) {
            // The failure is the point; what it left behind is the subject.
        }

        $alphaAfter = SyncCheckpoint::query()
            ->where('odoo_connection_id', $alpha->id)
            ->where('step_key', 'partners')
            ->firstOrFail();

        self::assertSame(
            $alphaCursor->toDateTimeString(),
            CarbonImmutable::parse($alphaAfter->cursor_write_date)->toDateTimeString(),
        );
        self::assertSame(0, (int) $alphaAfter->consecutive_failures, "Beta's failure was counted against Alpha.");

        // And the failure was recorded against the account that had it.
        $errors = SyncError::query()->pluck('odoo_connection_id')->unique()->values()->all();

        if ($errors !== []) {
            self::assertSame([$beta->id], array_map(intval(...), $errors));
        }
    }

    /** §49.9 — a cached figure cannot be served to a scope it was not computed for. */
    #[Test]
    public function a_cache_key_separates_two_scopes_that_name_the_same_company_numbers(): void
    {
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        $alphaUser = $this->userWith([Permissions::DASHBOARD_VIEW], [$alphaFirst->id]);
        $betaUser = $this->userWith([Permissions::DASHBOARD_VIEW], [$betaFirst->id]);

        $alphaPrint = app(CompanyContext::class)->resolve($alphaUser, [$alphaFirst->id])->cacheFingerprint();
        $betaPrint = app(CompanyContext::class)->resolve($betaUser, [$betaFirst->id])->cacheFingerprint();

        self::assertNotSame($alphaPrint, $betaPrint);
    }

    /** §49.9, the other half — the same user, two scopes, two keys. */
    #[Test]
    public function one_reader_looking_at_two_companies_does_not_share_one_cache_key(): void
    {
        [, $first, $second] = $this->seedCompanies();

        $user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$first->id, $second->id],
        );

        $context = app(CompanyContext::class);

        $one = $context->resolve($user, [$first->id])->cacheFingerprint();
        $other = $context->resolve($user, [$second->id])->cacheFingerprint();
        $both = $context->resolve($user, [$first->id, $second->id])->cacheFingerprint();

        self::assertNotSame($one, $other);
        self::assertNotSame($one, $both);
        self::assertNotSame($other, $both);
    }

    /** §49.2 and §49.15 — a drilldown cannot leave the scope it started in. */
    #[Test]
    public function a_record_in_another_account_is_not_found_by_its_own_id(): void
    {
        [, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 9001,
            'company_id' => $betaFirst->id,
            'name' => 'BETA-ORDER',
            'partner_name' => 'Beta Customer',
            'date_order' => CarbonImmutable::now()->subDay(),
            'state' => 'sale',
            'currency_code' => 'USD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'USD',
            'amount_untaxed_company' => '100',
            'amount_total_company' => '100',
        ]);

        $user = $this->userWith([Permissions::SALES_VIEW], [$alphaFirst->id]);

        // 404 rather than 403: a 403 would confirm the record exists in an account this
        // person has no part in, which is itself information.
        $this->actingAs($user)->getJson("/api/v1/orders/{$order->id}")->assertNotFound();
    }

    /** §49.19 — withdrawing a company closes every path to it, not only the list. */
    #[Test]
    public function withdrawing_a_company_closes_the_detail_route_too(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9100,
            'company_id' => $second->id,
            'name' => 'SECOND-ORDER',
            'partner_name' => 'A Customer',
            'date_order' => CarbonImmutable::now()->subDay(),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => '100',
            'amount_tax' => '0',
            'amount_total' => '100',
            'company_currency_code' => 'KWD',
            'amount_untaxed_company' => '100',
            'amount_total_company' => '100',
        ]);

        $user = $this->userWith([Permissions::SALES_VIEW], [$first->id, $second->id]);

        $this->actingAs($user)
            ->getJson("/api/v1/orders/{$order->id}?companies={$second->id}")
            ->assertOk();

        $user->companies()->sync([$first->id]);

        $this->actingAs($user->fresh(['companies']))
            ->getJson("/api/v1/orders/{$order->id}?companies={$second->id}")
            ->assertNotFound();
    }
}
