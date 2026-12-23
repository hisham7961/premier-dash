<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Reconciliation\InvoiceLineRefresh;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RunOdooSyncCycle;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\SyncJob;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * The way from invoice lines copied before their kind was kept to quantities that can be trusted.
 *
 * Every invoice here sold ten units and was posted with its cost, so it holds three lines that each say
 * ten. The way ends at ten a document because two lines are known to be the cost, never because thirty
 * was divided.
 */
final class InvoiceLineRefreshTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENTS = 4;

    private OdooConnection $account;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        config(['odoo.max_removal_floor' => 2, 'odoo.max_removal_share' => 0.25]);

        [$this->account, $this->company] = $this->seedCompanies();
        $this->account->forceFill(['provider' => 'json2', 'server_series' => '19.0', 'server_major' => 19])->save();
        $this->linesOfAnOlderRelease();
    }

    #[Test]
    public function the_way_from_an_unknown_kind_to_the_units_that_were_sold(): void
    {
        $this->assertUnitsAreWithheld();
        self::assertSame(InvoiceLineRefresh::READ_AGAIN, $this->now()['state']);
        self::assertNull($this->now()['would_go'], 'before a pass the sales are among these lines too');

        $first = $this->reconcile($this->odoo());

        self::assertSame(8, $first->records_removal_refused, 'two of every three lines are the cost');
        self::assertSame(0, $first->records_removed);
        $this->assertUnitsAreWithheld();

        $now = $this->now();
        self::assertSame(InvoiceLineRefresh::ALLOW, $now['state']);
        self::assertSame([4, 8], [$now['of_a_known_kind'], $now['of_no_known_kind']]);
        self::assertSame(['lines' => 8, 'documents' => 4, 'documents_whose_money_would_change' => 0], array_diff_key($now['would_go'], ['quantity' => 0]));

        $money = $this->sum('price_subtotal');
        $second = $this->reconcile($this->odoo(), upTo: $first->records_removal_refused);

        self::assertSame(8, $second->records_removed);
        self::assertSame(InvoiceLineRefresh::DONE, $this->now()['state']);
        self::assertSame(Metric::OK, $this->units()->state);
        self::assertTrue(BigDecimal::of(40)->isEqualTo($this->units()->value), 'ten on each of four documents');
        self::assertTrue($money->isEqualTo($this->sum('price_subtotal')), 'no amount moved');
        self::assertSame(12, DB::table('invoice_items')->count(), 'nothing was deleted');
    }

    #[Test]
    public function allowing_eight_does_not_allow_what_went_missing_since(): void
    {
        $this->reconcile($this->odoo());

        // An hour later one invoice is still read. The others are there in Odoo, and may no longer be read.
        $this->travel(1)->hours();
        $pass = $this->reconcile($this->odoo(only: [1]), upTo: 8);

        self::assertSame([0, 11], [$pass->records_removed, $pass->records_removal_refused]);
        self::assertSame(12, $this->now()['held']);
        self::assertSame(3, $this->now()['would_go']['documents_whose_money_would_change'], 'three sales are among them');
    }

    #[Test]
    public function a_document_that_would_lose_money_is_said(): void
    {
        // Three of four are read again. The lines of the fourth, its sale among them, are not returned.
        $this->reconcile($this->odoo(only: [1, 2, 3]));

        self::assertSame(1, $this->now()['would_go']['documents_whose_money_would_change']);
    }

    /** No version says that. Only a pass that read lines and was told no kind of any does. */
    #[Test]
    public function an_odoo_that_does_not_say_what_a_line_is_leaves_the_units_unavailable(): void
    {
        $this->account->forceFill(['server_series' => null, 'server_major' => null])->save();
        self::assertSame(InvoiceLineRefresh::READ_AGAIN, $this->now()['state']);

        $this->reconcile($this->odoo(kind: false));
        self::assertSame(InvoiceLineRefresh::NOT_SAID, $this->now()['state']);
        $this->assertUnitsAreWithheld();
    }

    /** Up to 15.0 the kind is in a field of its own. The same way leads there, and ends at an estimate. */
    #[Test]
    public function an_odoo_15_says_which_lines_are_the_cost_in_its_own_words(): void
    {
        $this->account->forceFill(['server_series' => '15.0', 'server_major' => 15])->save();
        self::assertSame(InvoiceLineRefresh::READ_AGAIN, $this->now()['state']);

        $first = $this->reconcile($this->odoo(kind: false, release: '15.0'));
        self::assertSame([InvoiceLineRefresh::ALLOW, 4, 8], [$this->now()['state'], $this->now()['of_a_known_kind'], $first->records_removal_refused]);

        $this->reconcile($this->odoo(kind: false, release: '15.0'), upTo: 8);

        // That release does not say which lines are a down payment.
        self::assertSame([InvoiceLineRefresh::DOWN_PAYMENTS_NOT_SAID, Metric::ESTIMATED], [$this->now()['state'], $this->units()->state]);
        self::assertTrue(BigDecimal::of(40)->isEqualTo($this->units()->value));
    }

    /** A line of a known kind may still be a down payment, and only Odoo can say that it is none. */
    #[Test]
    public function lines_of_a_known_kind_wait_for_the_word_on_down_payments(): void
    {
        $this->aCopyThatKnowsEveryKind();

        self::assertSame([InvoiceLineRefresh::DOWN_PAYMENTS_NOT_READ, 4], [$this->now()['state'], $this->now()['no_down_payment_answer']]);
        self::assertSame(Metric::ESTIMATED, $this->units()->state);
        self::assertTrue(BigDecimal::of(40)->isEqualTo($this->units()->value), 'counted, and said to be unverified');

        $this->reconcile($this->odoo());

        self::assertSame([InvoiceLineRefresh::DONE, 0], [$this->now()['state'], $this->now()['no_down_payment_answer']]);
        self::assertSame(Metric::OK, $this->units()->state);
    }

    #[Test]
    public function an_odoo_without_the_field_is_not_asked_again_and_the_units_stay_an_estimate(): void
    {
        $this->aCopyThatKnowsEveryKind();
        OdooCapability::query()->create([
            'odoo_connection_id' => $this->account->id, 'model' => 'account.move.line', 'available' => true, 'readable' => true,
            'fields' => ['id' => ['type' => 'integer'], 'display_type' => ['type' => 'selection']],
        ]);

        self::assertSame(InvoiceLineRefresh::DOWN_PAYMENTS_NOT_SAID, $this->now()['state']);
        self::assertSame(Metric::ESTIMATED, $this->units()->state);
    }

    #[Test]
    public function the_lines_of_an_archived_company_are_counted_as_not_asked_for(): void
    {
        self::assertSame(0, $this->now()['not_asked_for']);
        $this->company->forceFill(['is_active' => false])->save();
        self::assertSame(12, $this->now()['not_asked_for']);
    }

    #[Test]
    public function the_page_is_told_the_state_and_no_company(): void
    {
        $this->actingAs($this->aReader())
            ->getJson("/api/v1/admin/sync/invoice-lines?connection_id={$this->account->id}")
            ->assertOk()
            ->assertJsonPath('data.state', InvoiceLineRefresh::READ_AGAIN)
            ->assertJsonPath('data.held', 12)
            ->assertJsonMissingPath('data.companies')
            ->assertDontSee($this->company->name);
    }

    #[Test]
    public function the_number_a_person_allowed_travels_with_the_run(): void
    {
        $ask = ['connection_id' => $this->account->id, 'steps' => ['invoice_items'], 'mode' => 'reconcile', 'confirm' => true, 'at_most' => 8];
        $this->account->forceFill(['provider' => 'mock'])->save();
        Queue::fake();
        $this->actingAs($this->aReader());

        // A number without the word that allows it says nothing.
        $this->postJson('/api/v1/admin/sync/run', $ask)->assertStatus(422);
        Queue::assertNothingPushed();

        $this->postJson('/api/v1/admin/sync/run', [...$ask, 'allow_large_removal' => true])->assertAccepted();
        Queue::assertPushed(RunOdooSyncCycle::class, static fn (RunOdooSyncCycle $cycle): bool => $cycle->largeRemovalAuthorised && $cycle->largeRemovalUpTo === 8);
    }

    // ── the invented account ───────────────────────────────────────────────────────

    /** Three lines a document, as a release that kept no kind left them. */
    private function linesOfAnOlderRelease(): void
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 905, 'name' => 'Synthetic product',
            'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units', 'currency_code' => 'KWD', 'synced_at' => now(),
        ]);

        foreach (range(1, self::DOCUMENTS) as $document) {
            $invoice = DB::table('invoices')->insertGetId([
                'odoo_connection_id' => $this->account->id, 'odoo_id' => $document, 'company_id' => $this->company->id,
                'name' => "INV/{$document}", 'move_type' => 'out_invoice', 'state' => 'posted',
                'invoice_date' => '2026-06-01', 'date' => '2026-06-01', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => 50, 'amount_total' => 50, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (['5.000' => '50.000', '1.500' => '15.000', '-1.500' => '-15.000'] as $unit => $subtotal) {
                DB::table('invoice_items')->insert([
                    'odoo_connection_id' => $this->account->id, 'odoo_id' => $document * 10 + DB::table('invoice_items')->where('invoice_id', $invoice)->count(),
                    'invoice_id' => $invoice, 'move_odoo_id' => $document, 'company_id' => $this->company->id,
                    'product_id' => $product->id, 'product_odoo_id' => 905, 'name' => 'Synthetic product', 'quantity' => 10,
                    'price_unit' => $unit, 'price_subtotal' => $subtotal, 'price_total' => $subtotal, 'currency_code' => 'KWD',
                    'move_type' => 'out_invoice', 'move_state' => 'posted', 'invoice_date' => '2026-06-01', 'sign' => 1,
                    'synced_at' => now()->subMonth(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** The four sales, copied when their kind was asked for and down payments were not. */
    private function aCopyThatKnowsEveryKind(): void
    {
        DB::table('invoice_items')->where('price_unit', '<>', 5)->delete();
        DB::table('invoice_items')->update(['display_type' => 'product']);
    }

    /**
     * What Odoo returns to the question that is asked today: the line of each document, without its cost.
     *
     * @param  list<int>|null  $only  the documents this user may still read
     * @param  string|null  $release  whose fields it has. Up to 15.0 one of them marks the cost
     */
    private function odoo(?array $only = null, string|false $kind = 'product', ?string $release = null): TableOdooProvider
    {
        return new TableOdooProvider(['account.move.line' => array_map(static fn (int $document): array => [
            'id' => $document * 10, 'move_id' => [$document, "INV/{$document}"], 'move_id.move_type' => 'out_invoice',
            'company_id' => [1, 'First Company'], 'product_id' => [905, 'Synthetic product'], 'name' => 'Synthetic product',
            'quantity' => 10.0, 'price_unit' => 5.0, 'price_subtotal' => 50.0, 'price_total' => 50.0, 'discount' => 0.0,
            'currency_id' => [1, 'KWD'], 'display_type' => $kind, 'write_date' => '2026-06-01 10:00:00',
            ...($release === null ? ['is_downpayment' => false] : ['exclude_from_invoice_tab' => false]),
        ], $only ?? range(1, self::DOCUMENTS))], release: $release);
    }

    private function reconcile(TableOdooProvider $odoo, ?int $upTo = null): SyncJob
    {
        $runner = new SyncRunner($this->account, $odoo);

        return ($upTo === null ? $runner : $runner->allowLargeRemoval($upTo))->run(InvoiceLineRefresh::STEP, 'reconcile');
    }

    /** @return array<string, mixed> */
    private function now(): array
    {
        return InvoiceLineRefresh::of($this->account);
    }

    private function sum(string $column): BigDecimal
    {
        return BigDecimal::of((string) DB::table('invoice_items')->whereNull('removed_at')->sum($column));
    }

    /** The units as every screen gets them: the sum, and what the lines behind it say about it. */
    private function units(): Metric
    {
        $basis = DB::table('invoice_items as f')->whereNull('f.removed_at')
            ->selectRaw(implode(', ', array_map(static fn (string $as, string $sql): string => "{$sql} as {$as}", array_keys(CommercialBasis::columns()), CommercialBasis::columns())))
            ->first();

        return CommercialBasis::decide(Metric::ok($this->sum('quantity')), (array) $basis);
    }

    private function assertUnitsAreWithheld(): void
    {
        self::assertSame([Metric::UNAVAILABLE, Unavailable::LINES_NOT_CLASSIFIED], [$this->units()->state, $this->units()->reason]);
        self::assertNull($this->units()->value, 'neither the sum of all lines nor a part of it');
    }

    private function aReader(): User
    {
        $this->seedPermissions();
        $owner = $this->userWith([Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH], [], isOwner: true);
        $owner->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $owner;
    }
}
