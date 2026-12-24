<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Odoo\ReleaseDifferences;
use App\Domain\Odoo\ReleaseNames;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\OdooConnection;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Ledger;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * What each release of Odoo calls a thing, followed from the reading to the figure.
 *
 * The stand-in has the models and the fields of the release it is given, as Odoo's published source lists
 * them, and refuses any other, as Odoo would. No server of any release was asked, so nothing here says
 * that one answered.
 */
final class OlderReleasesTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $this->company] = $this->seedCompanies();
        $this->connection = $this->readyToSynchronise($connection);
        $this->user = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->user);
    }

    /** @return array<string, array{0: string}> */
    public static function releases(): array
    {
        return array_combine(ReleaseNames::RELEASES, array_map(static fn (string $release): array => [$release], ReleaseNames::RELEASES));
    }

    #[Test]
    #[DataProvider('releases')]
    public function a_release_is_asked_only_for_what_it_has_and_its_first_reading_ends(string $release): void
    {
        $odoo = new TableOdooProvider(release: $release);
        $unread = [];

        foreach (MapperRegistry::keys() as $step) {
            $job = (new SyncRunner($this->connection, $odoo))->run($step, 'initial');

            if ($job->status !== 'succeeded') {
                $unread[$step] = $job->error_summary;
            }
        }

        // The subscriptions are no part of Odoo's published source, so every release is without them here.
        self::assertSame(['subscription_plans' => 'Model sale.subscription.plan is not installed on this Odoo database.'], $unread);
        self::assertNotNull($this->connection->fresh()->initial_sync_completed_at);
    }

    #[Test]
    public function the_kinds_of_account_of_odoo_15_are_those_the_statements_are_made_of(): void
    {
        $this->read('15.0', 'accounts', 'account.account', [
            $this->accountOf15(1, 'Receivable', 'receivable', 'asset'),
            $this->accountOf15(2, 'Bank and Cash', 'liquidity', 'asset'),
            $this->accountOf15(3, 'Cost of Revenue', 'other', 'expense'),
            // A type the business made itself: the group is known, the kind is not.
            $this->accountOf15(4, 'Premises', 'other', 'expense'),
            // One whose name was changed to a word Odoo has for something else.
            $this->accountOf15(5, 'Current Assets', 'other', 'liability'),
        ]);

        self::assertSame([
            1 => ['asset_receivable', 'asset'],
            2 => ['asset_cash', 'asset'],
            3 => ['expense_direct_cost', 'expense'],
            4 => [null, 'expense'],
            5 => [null, 'liability'],
        ], DB::table('accounting_accounts')->orderBy('odoo_id')->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->odoo_id => [$row->account_type, $row->internal_group]])
            ->all());
    }

    #[Test]
    public function an_expense_without_a_kind_is_taken_off_once_and_stands_beside_the_operating_expenses(): void
    {
        $this->posting(1, 'income', 'income', credit: '5000.000');
        $this->posting(2, 'expense_direct_cost', 'expense', debit: '2000.000');
        $this->posting(3, 'expense', 'expense', debit: '700.000');
        $finance = app(FinanceMetrics::class);

        self::assertSame(['3000.000', Metric::OK], $this->said($finance->grossProfit($this->june())));

        $this->posting(4, null, 'expense', debit: '300.000');

        self::assertSame(['3000.000', Metric::ESTIMATED], $this->said($finance->grossProfit($this->june())));
        self::assertSame(['700.000', Metric::ESTIMATED], $this->said($finance->operatingExpenses($this->june())));
        self::assertSame(['300.000', Metric::OK], $this->said($finance->unclassifiedExpenses($this->june())));
        self::assertSame(['2300.000', Metric::ESTIMATED], $this->said($finance->operatingProfit($this->june())));
        self::assertSame(1, $finance->costOfSales($this->june())->meta[ExpenseBasis::UNKNOWN]);
        // It is taken off once whichever of the two it is.
        self::assertSame(['2000.000', Metric::OK], $this->said($finance->netProfit($this->june())));
    }

    #[Test]
    public function without_one_known_cost_of_sales_no_gross_profit_is_shown(): void
    {
        $this->posting(1, 'income', 'income', credit: '5000.000');
        $this->posting(2, null, 'expense', debit: '2000.000');

        $gross = app(FinanceMetrics::class)->grossProfit($this->june());

        self::assertFalse($gross->isAvailable());
        self::assertSame('accounts_not_classified', $gross->reason);
    }

    #[Test]
    public function lots_are_read_under_the_name_odoo_15_has_for_them(): void
    {
        $odoo = $this->read('15.0', 'lots', 'stock.production.lot', [[
            'id' => 9, 'name' => 'LOT-9', 'product_id' => [50, 'Widget'], 'company_id' => [1, 'First Company'],
            'expiration_date' => '2027-03-31 00:00:00', 'removal_date' => false, 'product_qty' => 12.0,
            'write_date' => '2026-06-01 08:00:00',
        ]]);

        self::assertSame('LOT-9', DB::table('inventory_lots')->value('name'));
        self::assertSame(['stock.production.lot'], array_values(array_unique(array_column($odoo->reads, 'model'))));
    }

    #[Test]
    public function a_tax_group_without_a_company_serves_all_and_one_of_a_foreign_company_is_left_out(): void
    {
        $this->read('16.0', 'tax_groups', 'account.tax.group', [
            ['id' => 1, 'name' => 'VAT', 'sequence' => 10, 'country_id' => [118, 'Kuwait'], 'write_date' => '2026-06-01 08:00:00'],
        ]);
        self::assertSame([['VAT', null]], $this->rows('tax_groups', 'name', 'company_id'));

        DB::table('tax_groups')->delete();
        $this->askAgain();
        $this->read('17.0', 'tax_groups', 'account.tax.group', [
            ['id' => 1, 'name' => 'VAT', 'sequence' => 10, 'company_id' => [1, 'First Company'], 'write_date' => '2026-06-01 08:00:00'],
            ['id' => 2, 'name' => 'Theirs', 'sequence' => 10, 'company_id' => [77, 'Somebody else'], 'write_date' => '2026-06-01 08:00:00'],
        ]);
        self::assertSame([['VAT', $this->company->id]], $this->rows('tax_groups', 'name', 'company_id'));
    }

    /** Up to Odoo 18 it is written the way the document reads, and from Odoo 19 on it is signed as the line is. */
    #[Test]
    #[DataProvider('releases')]
    public function what_a_sale_was_taxed_on_reads_the_same_from_every_release(string $release): void
    {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 700, 'company_id' => $this->company->id, 'name' => 'INV/700',
            'move_type' => 'out_invoice', 'state' => 'posted', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'invoice_date' => '2026-06-10', 'date' => '2026-06-10', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $since19 = version_compare($release, '19.0', '>=');

        $odoo = $this->read($release, 'invoice_taxes', 'account.move.line', [[
            'id' => 1, 'move_id' => [700, 'INV/700'], 'move_id.move_type' => 'out_invoice', 'company_id' => [1, 'First Company'],
            'tax_line_id' => [5, 'VAT 5%'], 'tax_repartition_line_id' => [9, 'part'], 'balance' => -50.0, 'amount_currency' => -50.0,
            'tax_base_amount' => $since19 ? -1000.0 : 1000.0, 'write_date' => '2026-06-10 09:00:00',
            ...(in_array($release, ['14.0', '15.0'], true) ? ['exclude_from_invoice_tab' => true] : []),
            ...($since19 || $release === '14.0' ? [] : ['tax_tag_invert' => true]),
        ]]);

        self::assertContains('tax_repartition_line_id', $odoo->reads[0]['fields']);
        self::assertSame([['1000.000000', '50.000000', 9]], $this->rows('invoice_taxes', 'base_amount_company', 'tax_amount_company', 'tax_part_odoo_id'));
    }

    #[Test]
    public function the_moved_quantity_and_its_unit_are_read_under_the_name_each_release_has(): void
    {
        $this->units();
        $move = [
            'id' => 1, 'product_id' => [50, 'Widget'], 'company_id' => [1, 'First Company'], 'state' => 'done',
            'date' => '2026-06-10 09:00:00', 'reference' => 'WH/OUT/1', 'product_uom_qty' => 5.0,
            'location_id' => [8, 'WH/Stock'], 'location_dest_id' => [5, 'Customers'], 'write_date' => '2026-06-10 09:00:00',
        ];

        $this->read('15.0', 'stock_moves', 'stock.move', [[...$move, 'quantity_done' => 4.0, 'product_uom' => [1, 'Units']]]);
        self::assertSame([['4.000000', 1]], $this->rows('inventory_movements', 'quantity', 'uom_odoo_id'));

        $this->askAgain();
        $this->read('20.1', 'stock_moves', 'stock.move', [[...$move, 'quantity' => 3.0, 'uom_id' => [2, 'Dozens']]]);
        self::assertSame([['3.000000', 2]], $this->rows('inventory_movements', 'quantity', 'uom_odoo_id'));

        // Neither was sent: that is not nought.
        $this->askAgain();
        $this->read('20.1', 'stock_moves', 'stock.move', [$move]);
        self::assertSame([[null, null]], $this->rows('inventory_movements', 'quantity', 'uom_odoo_id'));
    }

    #[Test]
    public function returned_goods_of_unknown_quantity_are_no_nought(): void
    {
        $this->returned(1, null);

        $only = $this->ask('returned_goods_qty');
        self::assertFalse($only->isAvailable());
        self::assertSame(1, $only->meta['moves_without_a_quantity']);

        $this->returned(2, '4');

        $both = $this->ask('returned_goods_qty');
        self::assertSame(Metric::ESTIMATED, $both->state);
        self::assertSame(4.0, (float) (string) $both->value);
    }

    #[Test]
    public function a_purchase_line_keeps_the_unit_odoo_20_names_and_the_discount_odoo_16_has_not(): void
    {
        $this->units();
        $order = [
            'id' => 3, 'name' => 'P00003', 'partner_id' => [60, 'A supplier'], 'company_id' => [1, 'First Company'],
            'currency_id' => [1, 'KWD'], 'date_order' => '2026-06-01 08:00:00', 'state' => 'purchase', 'amount_untaxed' => 90.0,
            'amount_tax' => 0.0, 'amount_total' => 90.0, 'write_date' => '2026-06-01 08:00:00',
        ];
        $line = [
            'id' => 31, 'order_id' => [3, 'P00003'], 'product_id' => [50, 'Widget'], 'name' => 'Widget', 'product_qty' => 10.0,
            'price_unit' => 10.0, 'price_subtotal' => 90.0, 'price_total' => 90.0, 'currency_id' => [1, 'KWD'],
            'write_date' => '2026-06-01 08:00:00',
        ];

        $this->read('20.1', 'purchase_orders', 'purchase.order', [$order]);
        $this->read('20.1', 'purchase_order_lines', 'purchase.order.line', [[...$line, 'uom_id' => [2, 'Dozens'], 'discount' => 10.0]]);
        self::assertSame([[2, 10.0]], $this->purchased());

        $this->askAgain();
        $this->read('16.0', 'purchase_order_lines', 'purchase.order.line', [[...$line, 'product_uom' => [1, 'Units']]]);
        self::assertSame([[1, null]], $this->purchased());
    }

    #[Test]
    public function a_rate_of_odoo_14_is_set_against_the_companys_own_currency(): void
    {
        // Odoo 14 quotes every rate against the currency whose own rate is one, here the euro.
        $rate = static fn (int $id, string $code, float $rate): array => [
            'id' => $id, 'currency_id' => [$id, $code], 'name' => '2026-06-01', 'rate' => $rate, 'company_id' => [1, 'First Company'],
            'write_date' => '2026-06-01 08:00:00',
        ];

        $this->read('14.0', 'currency_rates', 'res.currency.rate', [$rate(1, 'USD', 1.1), $rate(2, 'KWD', 0.35)]);
        (new PostSyncPasses($this->connection))->quoteAgainstTheOwnCurrency();

        // 1.1 / 0.35, which is how many dollars one dinar buys.
        self::assertSame([['USD', 'KWD', '3.142857142857']], array_values(array_filter(
            $this->rows('currency_rates', 'currency_code', 'base_currency_code', 'rate'),
            static fn (array $row): bool => $row[0] === 'USD',
        )));

        // Read once more it stays so, and a server of 15.0 says it outright.
        self::assertSame(0, (new PostSyncPasses($this->connection))->quoteAgainstTheOwnCurrency());
        $this->askAgain();
        $this->read('15.0', 'currency_rates', 'res.currency.rate', [[...$rate(1, 'USD', 1.1), 'company_rate' => 3.2]]);
        self::assertSame(0, (new PostSyncPasses($this->connection))->quoteAgainstTheOwnCurrency());
        self::assertSame('3.200000000000', (string) DB::table('currency_rates')->where('currency_code', 'USD')->value('rate'));
    }

    #[Test]
    public function what_a_sale_cost_is_no_line_of_the_invoice_in_odoo_15(): void
    {
        $this->read('15.0', 'invoices', 'account.move', [[
            'id' => 70, 'name' => 'INV/70', 'move_type' => 'out_invoice', 'state' => 'posted', 'company_id' => [1, 'First Company'],
            'currency_id' => [1, 'KWD'], 'invoice_date' => '2026-06-05', 'date' => '2026-06-05', 'amount_untaxed' => 100.0,
            'amount_tax' => 0.0, 'amount_total' => 100.0, 'amount_residual' => 100.0, 'write_date' => '2026-06-05 08:00:00',
        ]]);

        $line = static fn (int $id, bool $hidden, float $subtotal): array => [
            'id' => $id, 'move_id' => [70, 'INV/70'], 'move_id.move_type' => 'out_invoice', 'company_id' => [1, 'First Company'],
            'product_id' => [50, 'Widget'], 'display_type' => false, 'exclude_from_invoice_tab' => $hidden, 'name' => 'Widget',
            'quantity' => 5.0, 'price_unit' => 20.0, 'price_subtotal' => $subtotal, 'price_total' => $subtotal,
            'currency_id' => [1, 'KWD'], 'write_date' => '2026-06-05 08:00:00',
        ];

        // Odoo posts the cost as a pair beside the sale, with the same product and the same quantity.
        $this->read('15.0', 'invoice_items', 'account.move.line', [$line(701, false, 100.0), $line(702, true, -60.0), $line(703, true, 60.0)]);

        self::assertSame([[701, 'product']], $this->rows('invoice_items', 'odoo_id', 'display_type'));
    }

    #[Test]
    public function money_received_counts_in_the_word_of_every_release(): void
    {
        $payment = static fn (int $id, string $state): array => [
            'id' => $id, 'name' => 'PAY/'.$id, 'payment_type' => 'inbound', 'partner_type' => 'customer', 'company_id' => [1, 'First Company'],
            'currency_id' => [1, 'KWD'], 'date' => '2026-06-07', 'amount' => 10.0, 'state' => $state, 'write_date' => '2026-06-07 08:00:00',
        ];

        foreach ([
            // Received: posted up to 17.0, then on its way and paid, and matched with the bank in 20.0.
            '17.0' => ['posted' => 1, 'draft' => 0, 'cancel' => 0],
            '19.0' => ['in_process' => 1, 'paid' => 1, 'draft' => 0, 'canceled' => 0, 'rejected' => 0],
            '20.0' => ['paid' => 1, 'reconciled' => 1, 'draft' => 0, 'canceled' => 0, 'rejected' => 0],
        ] as $release => $states) {
            DB::table('payments')->delete();
            $this->askAgain();
            $this->read((string) $release, 'payments', 'account.payment', array_map(
                static fn (int $id, string $state): array => [...$payment($id + 1, $state), 'is_internal_transfer' => false, 'paired_internal_transfer_payment_id' => false],
                array_keys(array_keys($states)),
                array_keys($states),
            ));

            self::assertSame(
                array_keys(array_filter($states)),
                Payment::query()->withoutCompanyScope()->settled()->orderBy('odoo_id')->pluck('state')->all(),
                "what counts as received in {$release}",
            );
            self::assertContains(DB::table('payments')->where('odoo_id', count($states))->value('state'), ['cancel', 'rejected']);
        }
    }

    #[Test]
    public function the_page_names_what_this_accounts_release_does_not_have(): void
    {
        $this->connection->forceFill(['server_series' => '15.0'])->save();
        $this->read('15.0', 'accounts', 'account.account', []);
        $this->read('15.0', 'tax_groups', 'account.tax.group', []);
        $this->read('15.0', 'lots', 'stock.production.lot', []);

        $said = ReleaseDifferences::for($this->connection->fresh());

        self::assertSame(['15.0', 'server'], [$said['series'], $said['named_by']]);
        self::assertContains('tax_group_company', array_column($said['unknown'], 'key'));
        self::assertContains('bank_order', array_column($said['unknown'], 'key'));
        $names = array_column($said['otherwise'], 'names', 'key');
        self::assertSame(['stock.production.lot'], $names['lots']);
        self::assertContains('user_type_id', $names['account_kind']);
    }

    // ── What Odoo has ────────────────────────────────────────────────────────────────────

    /** @param  list<array<string, mixed>>  $records */
    private function read(string $release, string $step, string $model, array $records): TableOdooProvider
    {
        $odoo = new TableOdooProvider(tables: [$model => $records], release: $release);
        $job = (new SyncRunner($this->connection, $odoo))->run($step, 'initial');

        self::assertSame('succeeded', $job->status, (string) $job->error_summary);

        return $odoo;
    }

    /** The account is asked what it has at its next reading, as after a change of server. */
    private function askAgain(): void
    {
        DB::table('odoo_capabilities')->update(['probed_at' => null]);
    }

    /** @return array<string, mixed> */
    private function accountOf15(int $id, string $type, string $purpose, string $group): array
    {
        return [
            'id' => $id, 'code' => (string) (1000 + $id), 'name' => 'Account '.$id, 'company_id' => [1, 'First Company'],
            'user_type_id' => [$id, $type], 'internal_type' => $purpose, 'internal_group' => $group, 'reconcile' => false,
            'deprecated' => false, 'currency_id' => false, 'write_date' => '2026-06-01 08:00:00',
        ];
    }

    private function units(): void
    {
        foreach ([1 => 'Units', 2 => 'Dozens'] as $id => $name) {
            DB::table('units_of_measure')->insert([
                'odoo_connection_id' => $this->connection->id, 'odoo_id' => $id, 'name' => $name, 'active' => true,
                'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
            ]);
        }
    }

    // ── What this platform holds ─────────────────────────────────────────────────────────

    private function posting(int $id, ?string $kind, string $group, string $debit = '0', string $credit = '0'): void
    {
        AccountingEntryLine::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => $id, 'company_id' => $this->company->id,
            'move_odoo_id' => $id, 'move_name' => 'JE/'.$id, 'move_type' => 'entry', 'move_state' => 'posted',
            'account_code' => (string) (6000 + $id), 'account_type' => $kind, 'internal_group' => $group,
            'journal_type' => 'general', 'date' => '2026-06-10', 'name' => 'Posting '.$id, 'debit' => $debit, 'credit' => $credit,
            'balance' => Ledger::balance($debit, $credit), 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_residual' => '0', 'reconciled' => false, 'synced_at' => now(),
        ]);
    }

    private function returned(int $id, ?string $quantity): void
    {
        $widget = Product::query()->withoutGlobalScopes()->firstOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'odoo_id' => 50],
            ['name' => 'Widget', 'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units', 'active' => true, 'synced_at' => now()],
        );

        InventoryMovement::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => $id, 'company_id' => $this->company->id,
            'reference' => 'WH/IN/'.$id, 'product_id' => $widget->id, 'product_odoo_id' => 50, 'date' => '2026-06-10 09:00:00',
            'state' => 'done', 'quantity' => $quantity, 'product_uom_qty' => '5', 'location_usage' => 'customer',
            'location_dest_usage' => 'internal', 'is_return' => true, 'synced_at' => now(),
        ]);
    }

    /** @return list<list<mixed>> */
    private function rows(string $table, string ...$columns): array
    {
        return DB::table($table)->orderBy('odoo_id')->get($columns)
            ->map(static fn (object $row): array => array_values((array) $row))
            ->all();
    }

    /** @return list<array{0: ?int, 1: ?float}> */
    private function purchased(): array
    {
        return array_map(
            static fn (array $row): array => [$row[0], $row[1] === null ? null : (float) $row[1]],
            $this->rows('purchase_order_items', 'uom_odoo_id', 'discount'),
        );
    }

    private function june(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->company->id]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    private function ask(string $metric): Metric
    {
        $query = AnalyticsQuery::fromArray(
            ['metrics' => [$metric], 'dimensions' => [], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING],
            $this->user,
            DateRange::of('2026-06-01', '2026-06-30'),
        );

        return app(QueryEngine::class)->run($query, $this->june())->totals[$metric];
    }

    /** @return array{0: ?string, 1: string} */
    private function said(Metric $metric): array
    {
        return [$metric->money()?->toResponseString(), $metric->state];
    }
}
