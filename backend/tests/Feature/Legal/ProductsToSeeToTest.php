<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Domain\Legal\Products\ProductRequirement;
use App\Domain\Legal\Products\ProductRequirements;
use App\Domain\Legal\Products\ProductsInDemand;
use App\Http\Middleware\CapabilityIsOn;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\Product;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Whose missing registration or licence comes first, and for whom that is said.
 *
 * The stock and the sales of the first product are those of `ReorderDecisionTest`: three hundred a month
 * for two years, a supplier who takes ten days and fifty on the shelf, read on 15 July 2026.
 */
final class ProductsToSeeToTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private User $buyer;

    private int $sequence = 7000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->startWithOneProduct();
        $this->buyer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW, Permissions::INVENTORY_VIEW], [(int) $this->company->id]);
    }

    #[Test]
    public function what_has_to_be_ordered_now_comes_first_and_then_what_sells_most_each_with_its_reason(): void
    {
        [$ordered, $best, $quiet, $settled, $unopened] = $this->shelves();

        $answer = $this->ask($this->buyer, 'GET', 'product-priorities')->assertOk();

        self::assertCount(1, $answer->json('data'));
        $account = $answer->json('data.0');
        self::assertSame([(int) $this->connection->id, 'Test', ['First Company']], [$account['id'], $account['name'], $account['companies']]);
        self::assertSame(['from' => '2025-07-16', 'to' => '2026-07-15', 'ranked' => 5, 'read_from' => null, 'withheld' => null], $account['sales']);
        self::assertSame(['withheld' => null], $account['purchases']);

        // The first sells least of the three that sell and is out in five days, so it cannot wait.
        self::assertSame(3, $account['on_file']['total'], 'and the one that is registered is not among them');
        self::assertSame([$ordered->id, $best->id, $quiet->id], array_column($account['on_file']['rows'], 'id'));

        [$one, $two, $three] = $account['on_file']['rows'];
        self::assertSame(5, $one['sales']['rank']);
        self::assertSame([
            'company_id' => (int) $this->company->id, 'company' => 'First Company', 'per_day' => '9.677', 'unit' => null,
            'order' => '46.774', 'order_by' => '2026-07-15', 'runs_out_on' => '2026-07-21',
        ], $one['outlook'][0], 'the figures of the reorder page, as it writes them');
        self::assertSame([1, null], [$two['sales']['rank'], $two['outlook'][0]['order'] ?? null]);
        self::assertSame([null, []], [$three['sales'], $three['outlook']]);

        // What is missing, market by market, in the words the file itself uses.
        self::assertSame([[
            ProductRequirement::REGISTRATION, ProductComplianceVocabulary::STATUS_INCOMPLETE, null, '2026-03-31', 'Kuwait', null,
        ]], array_map(static fn (array $lack): array => [
            $lack['what'], $lack['status'], $lack['state'], $lack['expires_on'], $lack['market']['name'], $lack['rule'],
        ], $two['lacks']));

        // Sold, and nobody has looked at it. It is not said to lack anything, and a service is not a product to register.
        self::assertSame(1, $account['without_a_file']['total']);
        self::assertSame([[$unopened->id, []]], array_map(static fn (array $row): array => [$row['id'], $row['lacks']], $account['without_a_file']['rows']));

        self::assertStringNotContainsString($settled->name, (string) $answer->getContent());
    }

    #[Test]
    public function a_reader_without_the_figures_is_told_so_and_can_tell_nothing_from_the_order(): void
    {
        [$ordered, $best, $quiet, , $unopened] = $this->shelves();

        $answer = $this->ask($this->reader, 'GET', 'product-priorities')->assertOk();
        $account = $answer->json('data.0');

        self::assertStringContainsString('View sales', $account['sales']['withheld']['en']);
        self::assertStringContainsString('عرض المبيعات', $account['sales']['withheld']['ar']);
        self::assertStringContainsString('View inventory', $account['purchases']['withheld']['en']);

        // By what is missing, and then by name.
        self::assertSame([$best->id, $ordered->id, $quiet->id], array_column($account['on_file']['rows'], 'id'));
        self::assertSame([[null, null, []]], array_values(array_unique(array_map(
            static fn (array $row): array => [$row['sales'], $row['running_low'], $row['outlook']],
            $account['on_file']['rows'],
        ), SORT_REGULAR)));
        self::assertNull($account['without_a_file']);
        self::assertStringNotContainsString($unopened->name, (string) $answer->getContent());

        DB::table('sales_order_items')->delete();
        DB::table('sales_orders')->delete();
        DB::table('inventory_balances')->delete();
        self::assertSame($account, $this->ask($this->reader, 'GET', 'product-priorities')->json('data.0'), 'it reads the same with no sale at all');
    }

    #[Test]
    public function with_the_sales_and_without_the_stock_the_order_is_by_what_sells(): void
    {
        [$ordered, $best, $quiet, , $unopened] = $this->shelves();
        $seller = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW], [(int) $this->company->id]);

        $account = $this->ask($seller, 'GET', 'product-priorities')->assertOk()->json('data.0');

        self::assertNull($account['sales']['withheld']);
        self::assertStringContainsString('View inventory', $account['purchases']['withheld']['en']);
        self::assertSame([$best->id, $ordered->id, $quiet->id], array_column($account['on_file']['rows'], 'id'));
        self::assertSame([null, []], [$account['on_file']['rows'][0]['running_low'], $account['on_file']['rows'][0]['outlook']]);
        self::assertSame([$unopened->id], array_column($account['without_a_file']['rows'], 'id'));
    }

    #[Test]
    public function books_nobody_has_read_are_not_books_in_which_every_product_has_its_file(): void
    {
        $account = fn (): array => $this->ask($this->buyer, 'GET', 'product-priorities')->assertOk()->json('data.0');

        ['sales' => $sales, 'purchases' => $purchases, 'without_a_file' => $unopened] = $account();
        self::assertStringContainsString('have not been read from Odoo yet', $sales['withheld']['en']);
        self::assertStringContainsString('has not been read from Odoo yet', $purchases['withheld']['en']);
        self::assertNull($unopened);

        // Once they were read, nothing sold and nothing on the shelf are an answer.
        foreach (['sales_orders', 'sales_order_lines', 'quants'] as $step) {
            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'step_key' => $step, 'model' => $step, 'last_success_at' => now(), 'backfill_complete' => true,
            ]);
        }

        ['sales' => $sales, 'purchases' => $purchases, 'without_a_file' => $unopened] = $account();
        self::assertSame([null, null, ['total' => 0, 'rows' => []]], [$sales['withheld'], $purchases['withheld'], $unopened]);
    }

    #[Test]
    public function two_accounts_are_two_answers_and_neither_is_ranked_among_the_other(): void
    {
        [, , , , $beta] = $this->seedTwoConnections();
        $beta->update(['currency_code' => 'KWD']);
        // The same number in another database, and another product.
        $theirs = $this->mirrored($beta, 501);
        $this->sold($this->product, '900', '300');
        $this->sold($theirs, '5000', '300', $beta);

        $owner = $this->userWithEverything([(int) $this->company->id, (int) $beta->id]);
        $accounts = collect($this->ask($owner, 'GET', $this->acrossCompanies('product-priorities'))->assertOk()->json('data'))->keyBy('id');

        self::assertEqualsCanonicalizing([(int) $this->connection->id, (int) $beta->odoo_connection_id], $accounts->keys()->all());

        foreach ([$this->product, $theirs] as $product) {
            self::assertSame([[$product->id, ['rank' => 1, 'share' => '100.0000']]], array_map(
                static fn (array $row): array => [$row['id'], $row['sales']],
                $accounts[$product->odoo_connection_id]['without_a_file']['rows'],
            ));
        }

        // Somebody who holds one of the two is told nothing of the other.
        self::assertSame([(int) $this->connection->id], array_column($this->ask($this->buyer, 'GET', 'product-priorities')->assertOk()->json('data'), 'id'));
    }

    #[Test]
    public function a_rule_that_asks_for_a_licence_is_named_and_a_market_nobody_looked_into_is_not_called_missing(): void
    {
        $this->productRule($this->here, ['subject' => ProductRequirement::LICENCE, 'requirement' => ProductRequirement::REQUIRED]);
        $this->fileOf($this->product, ['expires_on' => '2028-01-10']);
        $this->openFile($this->there);

        $lacks = $this->ask($this->reader, 'GET', 'product-priorities')->assertOk()->json('data.0.on_file.rows.0.lacks');

        self::assertSame([
            ['Kuwait', ProductRequirement::LICENCE, null, ProductRequirements::NOT_RECORDED],
            ['United Arab Emirates', ProductRequirement::REGISTRATION, ProductComplianceVocabulary::STATUS_NOT_RESEARCHED, null],
        ], array_map(static fn (array $lack): array => [$lack['market']['name'], $lack['what'], $lack['status'], $lack['state']], $lacks));
        self::assertStringContainsString('Fixture rule', $lacks[0]['rule']['title']);
        self::assertNull($lacks[1]['rule']);

        // One market asked about is one market answered.
        $here = $this->ask($this->reader, 'GET', 'product-priorities?jurisdiction_id='.$this->here->id)->json('data.0.on_file.rows.0.lacks');
        self::assertSame(['Kuwait'], array_column(array_column($here, 'market'), 'name'));
    }

    #[Test]
    public function the_books_of_an_entity_are_those_of_its_own_companies(): void
    {
        [, $best] = $this->shelves();
        $other = $this->entityFor($this->otherCompany, 'Another Synthetic Trading', $this->there);
        $both = $this->userWithEverything([(int) $this->company->id, (int) $this->otherCompany->id]);

        $its = $this->ask($both, 'GET', $this->acrossCompanies('product-priorities?limit=1&legal_entity_id='.$this->entity->id))->assertOk();
        self::assertSame(['First Company'], $its->json('data.0.companies'));
        self::assertSame([3, 1], [$its->json('data.0.on_file.total'), count($its->json('data.0.on_file.rows'))]);

        $others = $this->ask($both, 'GET', $this->acrossCompanies('product-priorities?legal_entity_id='.$other->id))->assertOk();
        self::assertSame([['Second Company'], 0], [$others->json('data.0.companies'), $others->json('data.0.on_file.total')]);
        self::assertStringNotContainsString($best->name, (string) $others->getContent());

        $this->ask($this->buyer, 'GET', 'product-priorities?legal_entity_id='.$other->id)->assertNotFound();
    }

    #[Test]
    public function a_company_products_are_turned_off_for_is_left_out_and_its_own_page_says_so(): void
    {
        $other = $this->entityFor($this->otherCompany, 'Another Synthetic Trading', $this->there);
        $theirs = $this->mirrored($this->otherCompany, 900);
        $this->sold($this->product, '900', '300');
        $this->sold($theirs, '5000', '300', $this->otherCompany);

        $both = $this->userWithEverything([(int) $this->company->id, (int) $this->otherCompany->id]);
        $sold = fn (): array => array_column($this->ask($both, 'GET', $this->acrossCompanies('product-priorities'))->assertOk()->json('data.0.without_a_file.rows'), 'id');
        self::assertSame([$theirs->id, $this->product->id], $sold(), 'the premise');

        app(CompanyContext::class)->resolve($both);
        app(LegalEntityContext::class)->resolve($both);
        self::assertSame([], app(CapabilitySwitches::class)->decide(CapabilityRegister::PRODUCTS, false, $both, (int) $other->id));

        self::assertSame([$this->product->id], $sold());
        $this->ask($both, 'GET', $this->acrossCompanies('product-priorities?legal_entity_id='.$other->id))
            ->assertForbidden()
            ->assertJsonPath('error', CapabilityIsOn::NOT_TURNED_ON);
    }

    /** The sales of a year are added up once, and again as soon as a record of the account has changed. */
    #[Test]
    public function the_order_by_what_sells_is_kept_until_a_record_changed(): void
    {
        [$ordered, $best, $quiet] = $this->shelves();
        $seller = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW], [(int) $this->company->id]);
        $order = fn (): array => array_column($this->ask($seller, 'GET', 'product-priorities')->assertOk()->json('data.0.on_file.rows'), 'id');

        self::assertSame([$best->id, $ordered->id, $quiet->id], $order());
        $this->sold($quiet, '9000', '10');
        self::assertSame([$best->id, $ordered->id, $quiet->id], $order());

        KpiCacheVersion::raise((int) $this->company->odoo_connection_id);

        self::assertSame([$quiet->id, $best->id, $ordered->id], $order());
    }

    /** What was kept for whoever may see the sales opens nothing for whoever may not. */
    #[Test]
    public function what_sells_is_not_told_from_what_was_kept_for_another(): void
    {
        $this->shelves();
        self::assertNull($this->ask($this->buyer, 'GET', 'product-priorities')->assertOk()->json('data.0.sales.withheld'));

        self::assertNotNull($this->ask($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]), 'GET', 'product-priorities')
            ->assertOk()->json('data.0.sales.withheld'));
    }

    #[Test]
    public function both_lists_fit_in_what_the_engine_answers_at_once(): void
    {
        self::assertLessThanOrEqual(ReorderEngine::MAX_PRODUCTS, ProductsInDemand::AT_ONCE);
    }

    /**
     * Five products and a service: one to order now, one that sells most, one that never sold, one that is
     * registered and one nobody opened a file for. The first three lack a registration here.
     *
     * @return array{0: Product, 1: Product, 2: Product, 3: Product, 4: Product}
     */
    private function shelves(): array
    {
        [$best, $quiet, $settled, $unopened, $service] = array_map(fn (int $number): Product => $this->mirrored($this->company, $number), [502, 503, 504, 505, 506]);
        $service->update(['product_type' => 'service']);

        $this->fileOf($this->product);
        $this->fileOf($best, ['effective_from' => '2025-04-01', 'expires_on' => '2026-03-31']);
        $this->fileOf($quiet);
        $this->fileOf($settled, ['expires_on' => '2028-01-10']);

        foreach ([[$this->product, '900', '300'], [$best, '5000', '10'], [$settled, '4000', '10'], [$unopened, '2000', '10'], [$service, '1000', '10']] as [$product, $value, $quantity]) {
            $this->sold($product, $value, $quantity);
        }

        $this->onTheShelf($this->product, '50');
        $this->boughtInTenDays($this->product);

        return [$this->product, $best, $quiet, $settled, $unopened];
    }

    /**
     * A file on a market somebody looked into, with an approved registration where one is given.
     *
     * @param  array<string, mixed>|null  $registration
     */
    private function fileOf(Product $product, ?array $registration = null, ?Jurisdiction $market = null): void
    {
        $market ??= $this->here;
        $file = $this->openFile($market, product: $product);
        $this->ask($this->clerk, 'PATCH', "product-files/{$file}", ['research_state' => 'researched'])->assertOk();

        if ($registration !== null) {
            $this->ask($this->clerk, 'POST', "product-files/{$file}/documents", [
                'kind' => 'market_registration', 'status' => 'approved', 'number' => 'SYN-REG-'.$product->odoo_id,
                'authority_id' => $this->regulator($market)->id, 'decided_on' => '2025-04-01', 'effective_from' => '2026-01-10', ...$registration,
            ])->assertCreated();
        }
    }

    /** The same order every month for two years, up to the month before the one being read. */
    private function sold(Product $product, string $value, string $quantity, ?Company $by = null): void
    {
        $by ??= $this->company;

        foreach (range(0, 23) as $monthsAgo) {
            $at = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait')->subMonthsNoOverflow($monthsAgo)->setTime(10, 0)->toDateTimeString();
            $number = ++$this->sequence;
            $shared = ['odoo_connection_id' => $by->odoo_connection_id, 'company_id' => $by->id, 'currency_code' => 'KWD', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];

            $order = DB::table('sales_orders')->insertGetId([
                ...$shared, 'odoo_id' => $number, 'name' => 'SO/'.$number, 'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500,
                'partner_name' => 'A clinic', 'date_order' => $at, 'state' => 'sale', 'invoice_status' => 'invoiced', 'delivery_status' => 'full',
                'company_currency_code' => 'KWD', 'amount_untaxed' => $value, 'amount_tax' => '0', 'amount_total' => $value,
            ]);

            DB::table('sales_order_items')->insert([
                ...$shared, 'odoo_id' => $number * 10, 'sales_order_id' => $order, 'order_odoo_id' => $number, 'product_id' => $product->id,
                'product_odoo_id' => $product->odoo_id, 'name' => 'Line', 'product_uom_qty' => $quantity, 'qty_delivered' => $quantity,
                'qty_invoiced' => $quantity, 'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => $value, 'price_total' => $value,
                'price_tax' => '0', 'sequence' => 10, 'order_date' => $at,
            ]);
        }
    }

    private function onTheShelf(Product $product, string $quantity): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $product->odoo_connection_id, 'odoo_id' => ++$this->sequence, 'company_id' => $this->company->id,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function boughtInTenDays(Product $product): void
    {
        $shared = ['odoo_connection_id' => $product->odoo_connection_id, 'company_id' => $this->company->id, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $supplier = DB::table('partners')->insertGetId([
            ...$shared, 'company_id' => null, 'odoo_id' => 700, 'name' => 'A wholesaler', 'is_company' => true, 'is_supplier' => true, 'supplier_rank' => 2, 'active' => true,
        ]);

        $order = DB::table('purchase_orders')->insertGetId([
            ...$shared, 'odoo_id' => 4001, 'name' => 'PO/4001', 'partner_id' => $supplier, 'partner_odoo_id' => 700, 'partner_name' => 'A wholesaler',
            'date_order' => '2026-05-01 10:00:00', 'state' => 'purchase', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
        ]);

        DB::table('purchase_order_items')->insert([
            ...$shared, 'odoo_id' => 40010, 'purchase_order_id' => $order, 'order_odoo_id' => 4001, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'name' => 'Line', 'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0', 'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => '2026-05-01 10:00:00',
        ]);

        DB::table('shipments')->insert([
            ...$shared, 'odoo_id' => 9001, 'name' => 'WH/IN/4001', 'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => '2026-05-01 10:00:00', 'date_done' => '2026-05-11 10:00:00', 'purchase_order_odoo_id' => 4001,
        ]);
    }
}
