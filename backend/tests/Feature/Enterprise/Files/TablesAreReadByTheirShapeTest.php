<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Files;

use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Files\FileSources;
use App\Domain\Connect\Files\ImportRefused;
use App\Domain\Connect\Files\Imports;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Fabric\Contracts\HoldsFacts;
use App\Models\ConnectImport;
use App\Models\ConnectImportRow;
use App\Models\ConnectMapping;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\TestCase;

final class TablesAreReadByTheirShapeTest extends TestCase
{
    use FilesWorld;
    use RefreshDatabase;

    private const BANK = "Invented Bank\nAccount statement\n\nالتاريخ,البيان,مدين,دائن,الرصيد,رقم البطاقة\n٣١/٠١/٢٠٢٦,إيداع من متجر,,١٢٥٫٥٠٠,١١٢٥٫٥٠٠,\n2/2/2026,رسوم,2.250,,1123.250,\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheEnterprise();
    }

    #[Test]
    public function a_table_with_arabic_headings_and_two_columns_for_the_amount_is_understood_and_confirmed(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'كشف.csv', self::BANK);

        self::assertSame([ConnectImport::LOOKED, 'bank', ['shape_needed']], [$import->state, $import->kind, self::codes($import)]);
        self::assertSame(['رقم البطاقة'], $import->found['left_out']);
        self::assertSame(['in' => 'دائن', 'out' => 'مدين'], $import->found['proposal']['columns']['amount']);
        self::assertSame('dmy', $import->found['proposal']['days'], 'one day beyond the twelfth settles it for the column');
        self::assertNull($import->looked_digest);

        $import = $this->readAsProposed($source, $import);
        self::assertSame(['cards_left_out'], self::codes($import));
        $this->takeFile($source, $import);
        $rows = $this->standing($source, 'movements');
        self::assertSame([['2026-01-31', '125.500000', '1125.500000'], ['2026-02-02', '-2.250000', '1123.250000']], array_map(static fn (object $one): array => [$one->booked_on, $one->amount, $one->balance_after], $rows));
        self::assertSame('إيداع من متجر', Crypt::decryptString($rows[0]->about));

        // The next file with these columns needs nobody.
        $next = $this->bring($source, 'next.csv', "التاريخ,البيان,مدين,دائن,الرصيد,رقم البطاقة\n15/2/2026,تحويل,,10.000,1133.250,\n");
        self::assertSame(['cards_left_out'], self::codes($next));
        self::assertNotNull($next->looked_digest);
    }

    #[Test]
    public function days_that_can_be_read_two_ways_are_asked_and_never_guessed(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'bank.csv', "Date,Description,Amount\n03/04/2026,Invented,1.500\n05/06/2026,Invented,2.500\n");

        self::assertNull($import->found['proposal']['days']);
        self::assertContains('days_not_settled', $import->found['open']);
        $this->assertRefused('shape.days_not_settled', fn () => $this->readAsProposed($source, $import, ['amounts' => 'point']));
        $this->takeFile($source, $this->readAsProposed($source, $import, ['days' => 'dmy', 'amounts' => 'point']));
        self::assertSame(['2026-04-03', '2026-06-05'], array_column($this->standing($source, 'movements'), 'booked_on'));
    }

    #[Test]
    public function three_currencies_stay_three_and_a_line_without_one_is_told(): void
    {
        $source = $this->fileSource($this->ours, 'table', 'Invented supplier', null);
        $import = $this->bring($source, 'prices.csv', "SKU,Product name,Price,Currency\nA-1,Lamp,12.40,USD\nA-2,Desk,88.00,AED\nA-3,Chair,9.750,KWD\nA-4,Shelf,7.00,\nA-1,Lamp again,13.00,USD\n");
        self::assertSame('supplier_prices', $import->kind);
        $import = $this->readAsProposed($source, $import);

        self::assertSame(['AED' => 1, 'KWD' => 1, 'USD' => 1], $import->found['seen']['currencies']);
        self::assertEquals([['line' => 5, 'why' => 'currency_unknown', 'field' => 'currency'], ['line' => 6, 'why' => 'twice_in_the_file', 'field' => 'key']], $import->found['seen']['lines']);
        self::assertEqualsCanonicalizing(['lines_refused', 'several_currencies'], self::codes($import));
        $import = $this->takeFile($source, $import);
        self::assertSame([5, 3, 2], [$import->rows_read, $import->rows_fresh, $import->rows_refused]);
        self::assertSame([['A-1', '12.400000', 'USD'], ['A-2', '88.000000', 'AED'], ['A-3', '9.750000', 'KWD']], array_map(static fn (object $one): array => [$one->product_key, $one->price, $one->currency], $this->standing($source, 'listings')));
        self::assertSame(2, $this->inCompany($this->ours, $this->owner, static fn (): int => ConnectImportRow::query()->where('was', 'refused')->count()));
    }

    #[Test]
    public function a_table_whose_columns_changed_is_not_read_by_the_old_shape(): void
    {
        $source = $this->fileSource($this->ours, 'table', 'Invented supplier', 'USD');
        $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'prices.csv', "SKU,Name,Price\nA-1,Lamp,12.40\n"), name: 'Prices of an invented supplier'));
        $next = $this->bring($source, 'prices2.csv', "SKU,Name,Unit cost USD\nA-1,Lamp,12.60\n");

        self::assertSame(['headings_changed'], self::codes($next));
        self::assertEquals(['missing' => ['Price'], 'new' => ['Unit cost USD'], 'shape' => 'Prices of an invented supplier'], $next->found['findings'][0]['with']);
        $this->assertRefused('something_stops_it', fn () => $this->takeFile($source, $next));

        $columns = [...$next->found['proposal']['columns'], 'price' => ['from' => ['Unit cost USD']]];
        $old = $this->inCompany($this->ours, $this->owner, static fn (): ConnectMapping => ConnectMapping::query()->firstOrFail());
        $read = $this->carried($source, fn (): ConnectImport => app(Imports::class)->readBy($next, $this->owner, 'Prices of an invented supplier', 'supplier_prices', Shape::of([...$next->found['proposal'], 'columns' => $columns, 'amounts' => 'point']), [], $old));
        $this->takeFile($source, $read);

        self::assertSame(['12.600000'], array_column($this->standing($source, 'listings'), 'price'));
        self::assertSame([[1, false], [2, true]], $this->inCompany($this->ours, $this->owner, static fn (): array => ConnectMapping::query()->orderBy('version')->get()->map(static fn (ConnectMapping $one): array => [$one->version, $one->ended_at === null])->all()));
    }

    #[Test]
    public function the_costs_of_a_shipment_become_one_shipment_with_its_lines_and_costs(): void
    {
        $source = $this->fileSource($this->ours, 'table', 'Invented shipments', 'USD');
        $contents = "Shipment,SKU,Quantity,Unit price,Freight,Customs duty,Clearance\nSH-9,A-1,300,12.40,640,186,\nSH-9,A-2,100,8.00,,20,15\nSH-10,A-1,50,12.00,90,,\n";
        $import = $this->bring($source, 'landed.csv', $contents, ['kind' => 'landed_costs']);
        $import = $this->readAsProposed($source, $import, told: ['given' => ['booked_on' => '2026-01-10']]);

        self::assertSame([], self::codes($import));
        $import = $this->takeFile($source, $import);
        self::assertSame(2, $import->rows_fresh);
        $costs = DB::table('fabric_freight_costs')->where('legal_entity_id', $this->ours->id)->orderBy('id')->get(['kind', 'amount'])->map(static fn (object $one): string => $one->kind.' '.$one->amount)->sort()->values()->all();
        self::assertSame(['clearance 15.000000', 'duty 186.000000', 'duty 20.000000', 'freight 640.000000', 'freight 90.000000'], $costs, 'a cost the sheet leaves empty is none and not a nought');
        self::assertSame(3, DB::table('fabric_freight_lines')->where('legal_entity_id', $this->ours->id)->count());
    }

    #[Test]
    public function what_a_carrier_paid_out_is_one_payout_whose_amount_is_the_sum_of_its_lines(): void
    {
        $source = $this->fileSource($this->ours, 'carrier', 'Invented carrier');
        $import = $this->bring($source, 'cod.csv', "رقم البوليصة,مبلغ التحصيل,رسوم التوصيل,الصافي,تاريخ التسليم\nAWB-1,18.500,1.250,17.250,2026-01-28\nAWB-2,10.000,1.250,8.750,2026-01-29\n");
        self::assertSame('cod_statement', $import->kind);
        $asked = $this->readAsProposed($source, $import, ['amounts' => 'point']);
        self::assertSame(['told_missing'], self::codes($asked));
        self::assertSame(['key', 'made_on'], $asked->found['findings'][0]['with']['fields']);
        $import = $this->carried($source, fn (): ConnectImport => app(Imports::class)->lookAgain($asked, $this->owner, ['given' => ['key' => 'T-77', 'made_on' => '2026-01-31']]));
        $this->takeFile($source, $import);

        [$payout] = $this->standing($source, 'payouts');
        self::assertSame(['T-77', '26.000000', 'KWD', '2026-01-31'], [$payout->key, $payout->amount, $payout->currency, substr($payout->made_on, 0, 10)]);
        self::assertSame(['AWB-1', 'AWB-2'], DB::table('fabric_payout_items')->where('legal_entity_id', $this->ours->id)->where('kind', 'cod')->orderBy('for_key')->pluck('for_key')->all());
    }

    #[Test]
    public function the_shipments_a_carrier_exports_become_parcels_and_a_state_nobody_knows_is_asked_about(): void
    {
        $source = $this->fileSource($this->ours, 'carrier', 'Invented carrier');
        $import = $this->bring($source, 'parcels.csv', "رقم البوليصة,رقم الطلب,تاريخ الشحنة,الحالة,تاريخ التسليم,الدولة,المدينة,مبلغ التحصيل,عملة التحصيل,العميل\nAWB-1,1001,2026-01-28 09:00,تم التسليم,2026-01-29 19:30,KW,السالمية,18.500,KWD,Invented Buyer\nAWB-2,1002,2026-01-28 10:00,مرتجع,,SA,الرياض,120.00,SAR,Invented Buyer\nAWB-3,1003,2026-01-29 10:00,في البلوتو,,KW,حولي,,,Invented Buyer\n");
        self::assertSame('carrier_parcels', $import->kind);
        $import = $this->readAsProposed($source, $import, ['amounts' => 'point']);
        self::assertSame(['lines_refused', 'columns_not_read'], self::codes($import));
        self::assertSame(['word_not_known' => 1], $import->found['seen']['reasons']);
        $this->takeFile($source, $import);
        $parcels = $this->standing($source, 'parcels');

        self::assertSame([['AWB-1', '1001', 'delivered', '18.500000', 'KWD'], ['AWB-2', '1002', 'returned', '120.000000', 'SAR']], array_map(static fn (object $one): array => [$one->key, $one->order_number, $one->state, $one->cod_amount, $one->cod_currency], $parcels));
        self::assertStringStartsWith('2026-01-29 16:30', (string) $parcels[0]->delivered_at, 'the hour of a table is that of its source');
        self::assertStringNotContainsString('Invented Buyer', (string) json_encode($parcels));
    }

    #[Test]
    public function a_count_of_the_store_is_asked_for_its_day_and_an_order_to_a_supplier_keeps_its_lines_together(): void
    {
        $store = $this->fileSource($this->ours, 'warehouse', 'Invented warehouse');
        $count = $this->bring($store, 'stock.csv', "SKU,Warehouse,Batch,Expiry date,On hand,Available,Damaged\nA-1,Main,L-9,2027-06-30,40,34,2\nA-1,Main,L-10,,12,12,0\n", ['kind' => 'stock_count']);
        $asked = $this->readAsProposed($store, $count);
        self::assertSame(['told_missing'], self::codes($asked));
        self::assertSame(['on_day'], $asked->found['findings'][0]['with']['fields']);
        $this->takeFile($store, $this->carried($store, fn (): ConnectImport => app(Imports::class)->lookAgain($asked, $this->owner, ['given' => ['on_day' => '2026-01-31']])));
        self::assertSame([['L-10', null, '12.0000'], ['L-9', '2027-06-30', '40.0000']], collect($this->standing($store, 'stock'))->map(static fn (object $one): array => [$one->lot, $one->expires_on === null ? null : substr($one->expires_on, 0, 10), $one->on_hand])->sort()->values()->all());

        $portal = $this->fileSource($this->ours, 'table', 'Invented supplier', 'USD');
        $orders = $this->bring($portal, 'orders.csv', "PO number,PO date,Vendor,Status,Item code,Qty,Received,Unit price,Line total\nPO-7,2026-01-05,Invented maker,Partially received,A-1,300,290,3.40,1020.00\nPO-7,2026-01-05,Invented maker,Partially received,A-2,100,,2.00,200.00\n", ['kind' => 'purchase_orders']);
        $this->takeFile($portal, $this->readAsProposed($portal, $orders));
        [$order] = $this->standing($portal, 'supplies');
        self::assertSame(['PO-7', 'partly_received', 'Invented maker', '1220.000000', 'USD'], [$order->key, $order->state, $order->supplier_name, $order->total, $order->currency]);
        self::assertSame([['A-1', '290.0000'], ['A-2', null]], DB::table('fabric_supply_lines')->where('legal_entity_id', $this->ours->id)->orderBy('sku')->get()->map(static fn (object $one): array => [$one->sku, $one->received])->all());
    }

    #[Test]
    public function orders_of_a_shop_keep_their_lines_and_the_customer_only_as_a_sign(): void
    {
        $store = $this->fileSource($this->ours, 'store', 'Invented shop');
        $orders = $this->bring($store, 'orders.csv', "Order number,Order date,Status,Customer,Currency,Total,Item code,Qty,Unit price\n1001,2026-01-28 09:00,delivered,member-7,KWD,30.500,ABC-1,2,10.000\n1001,2026-01-28 09:00,delivered,member-7,KWD,30.500,ABC-2,1,10.500\n1002,2026-01-29 10:00,cancelled,member-8,KWD,5.000,ABC-1,1,5.000\n", ['kind' => 'shop_orders']);
        $this->takeFile($store, $this->readAsProposed($store, $orders));
        $kept = collect($this->standing($store, 'orders'))->sortBy('key')->values();
        self::assertSame([['1001', 'delivered', '30.500000'], ['1002', 'cancelled', '5.000000']], $kept->map(static fn (object $one): array => [$one->key, $one->state, $one->total])->all());
        self::assertSame(['ABC-1', 'ABC-1', 'ABC-2'], DB::table('fabric_order_lines')->where('legal_entity_id', $this->ours->id)->orderBy('sku')->pluck('sku')->all());
        self::assertStringNotContainsString('member-7', (string) json_encode($kept));
    }

    /** The report of Tabby as its documentation shows it, with invented orders. */
    private const SETTLEMENT = ",,,,\n,Settlement Report,,,\n,Statement #,Invented1,,\n\n,Order Number,Payment ID,Sale/Refund Date,Store,Product Type,Type,Currency,Order Amount,Total Fee,VAT Amount,Total Deduction,Transferred amount,Transfer Date\n"
        .",PS-1,pay-1,30/01/2026 10:00,Invented store,Installments: 3 Months,sale,SAR,\"1,000.00\",36.00,1.80,37.80,962.20,31/01/2026\n,PS-0,pay-0,29/01/2026 10:00,Invented store,Pay later,partial refund,SAR,-200.00,-5.00,-0.25,-5.25,-194.75,31/01/2026\n"
        .",,,,,Payout fee,,,,10.00,0.50,,-10.50,\n";

    #[Test]
    public function what_a_payment_provider_paid_out_holds_its_payments_its_refunds_and_its_own_fee_and_the_total_is_no_line_of_it(): void
    {
        $source = $this->fileSource($this->ours, 'payment_account', 'Invented payments', 'SAR');
        $import = $this->bring($source, 'report.csv', self::SETTLEMENT.",,,,,,,,800.00,41.00,2.05,32.55,756.95,\n");
        self::assertSame('gateway_settlement', $import->kind);
        $asked = $this->readAsProposed($source, $import, ['amounts' => 'point']);
        $import = $this->carried($source, fn (): ConnectImport => app(Imports::class)->lookAgain($asked, $this->owner, ['given' => ['key' => 'Invented1', 'made_on' => '2026-01-31']]));
        $this->takeFile($source, $import);

        [$payout] = $this->standing($source, 'payouts');
        self::assertSame(['Invented1', '756.950000', 'SAR', '2026-01-31'], [$payout->key, $payout->amount, $payout->currency, substr($payout->made_on, 0, 10)]);
        self::assertEquals([['charge', 'pay-1', '1000.000000', '37.800000', '962.200000'], ['fee', null, '-10.500000', null, '-10.500000'], ['refund', 'pay-0', '-200.000000', '-5.250000', '-194.750000']],
            DB::table('fabric_payout_items')->where('legal_entity_id', $this->ours->id)->orderBy('kind')->get(['kind', 'for_key', 'amount', 'fee', 'net'])->map(static fn (object $one): array => array_values((array) $one))->all());
    }

    /** Two shops of one merchant both have an order PS-1, and what is paid to the merchant directly has a number of noughts. */
    #[Test]
    public function a_line_of_a_settlement_names_its_payment_and_keeps_the_number_of_the_order_beside_it(): void
    {
        $head = strstr(self::SETTLEMENT, ',PS-1,', true);
        $lines = ",PS-1,pay-1,30/01/2026 10:00,Invented store,Pay later,sale,SAR,100.00,3.00,0.15,3.15,96.85,31/01/2026\n,PS-1,pay-2,30/01/2026 10:00,Other store,Pay later,sale,SAR,50.00,1.50,0.08,1.58,48.42,31/01/2026\n"
            .",,00000000-0000-0000-0000-000000000000,30/01/2026 10:00,Invented store,Direct transfer,,SAR,10.00,,,,10.00,31/01/2026\n";
        $this->settled($head.$lines);
        self::assertSame([['charge', 'charge', 'pay-1', 'PS-1'], ['charge', 'charge', 'pay-2', 'PS-1'], ['other', null, null, null]], $this->partsOfPayouts(['kind', 'for_kind', 'for_key', 'order_number']));
    }

    #[Test]
    public function a_settlement_without_numbers_of_payments_names_its_orders(): void
    {
        $this->settled("Order Number,Type,Sale/Refund Date,Currency,Order Amount,Total Deduction,Transferred amount\nPS-1,sale,30/01/2026,SAR,100.00,3.15,96.85\n");
        self::assertSame([['charge', 'order', 'PS-1', null]], $this->partsOfPayouts(['kind', 'for_kind', 'for_key', 'order_number']));
    }

    #[Test]
    public function what_is_kept_back_of_a_payment_is_a_line_of_its_own_and_the_payment_comes_to_what_it_brought(): void
    {
        $head = str_replace('Total Deduction,', 'Total Deduction,Reserved amount,', (string) strstr(self::SETTLEMENT, ',PS-1,', true));
        $import = $this->settled($head.",PS-1,pay-1,30/01/2026 10:00,Invented store,Installments: 3 Months,sale,SAR,1000.00,36.00,1.80,37.80,96.22,865.98,31/01/2026\n,PS-2,pay-2,30/01/2026 10:00,Invented store,Pay later,sale,SAR,100.00,3.00,0.15,3.15,9.69,87.16,31/01/2026\n,,,,,,,,1100.00,39.00,1.95,40.95,105.91,953.14,\n");
        self::assertSame(['953.140000', '105.910000'], (array) array_values((array) DB::table('fabric_payouts')->first(['amount', 'held_back'])));
        self::assertSame([['charge', 'pay-1', '37.800000', '962.200000'], ['charge', 'pay-2', '3.150000', '96.850000'], ['reserve', 'pay-1', null, '-96.220000'], ['reserve', 'pay-2', null, '-9.690000']], $this->partsOfPayouts(['kind', 'for_key', 'fee', 'net']));
        self::assertNotContains('lines_do_not_add_up', array_column($import->found['findings'], 'code'));
    }

    #[Test]
    public function a_line_that_brings_another_amount_than_was_paid_less_its_fee_is_said_before_it_is_taken(): void
    {
        $head = str_replace('Total Deduction,', 'Total Deduction,Kept by an invented rule,', (string) strstr(self::SETTLEMENT, ',PS-1,', true));
        $import = $this->settled($head.",PS-1,pay-1,30/01/2026 10:00,Invented store,Pay later,sale,SAR,100.00,3.00,0.15,3.15,10.00,86.85,31/01/2026\n,PS-2,pay-2,30/01/2026 10:00,Invented store,Pay later,sale,SAR,100.00,3.00,0.15,3.15,0,96.85,31/01/2026\n");
        self::assertSame([['lines' => 1]], array_column(array_filter($import->found['findings'], static fn (array $one): bool => $one['code'] === 'lines_do_not_add_up'), 'with'));
        self::assertSame([null], DB::table('fabric_payouts')->pluck('held_back')->all());
    }

    private function settled(string $csv): ConnectImport
    {
        $source = $this->fileSource($this->ours, 'payment_account', 'Invented payments', 'SAR');
        $asked = $this->readAsProposed($source, $this->bring($source, 'report.csv', $csv), ['amounts' => 'point']);
        $import = $this->carried($source, fn (): ConnectImport => app(Imports::class)->lookAgain($asked, $this->owner, ['given' => ['key' => 'Invented1', 'made_on' => '2026-01-31']]));
        $this->takeFile($source, $import);

        return $import;
    }

    /**
     * @param  list<string>  $fields
     * @return list<list<?string>>
     */
    private function partsOfPayouts(array $fields): array
    {
        return DB::table('fabric_payout_items')->orderBy('kind')->orderBy('for_key')->get($fields)->map(static fn (object $one): array => array_values((array) $one))->all();
    }

    #[Test]
    public function a_settlement_whose_total_does_not_fit_its_lines_is_not_taken(): void
    {
        $source = $this->fileSource($this->ours, 'payment_account', 'Invented payments', 'SAR');
        $import = $this->bring($source, 'report.csv', self::SETTLEMENT.",,,,,,,,900.00,41.00,2.05,32.55,856.95,\n");
        $asked = $this->readAsProposed($source, $import, ['amounts' => 'point'], ['key' => 'Invented1', 'made_on' => '2026-01-31']);
        $read = $this->carried($source, fn (): ConnectImport => app(Imports::class)->lookAgain($asked, $this->owner, ['given' => ['key' => 'Invented1', 'made_on' => '2026-01-31']]));

        self::assertStringContainsString('total_does_not_fit', (string) json_encode($read->found));
        self::assertSame([], $this->standing($source, 'payouts'));
    }

    #[Test]
    public function the_settlement_of_a_marketplace_is_taken_apart_into_what_each_order_brought_and_cost(): void
    {
        $source = $this->fileSource($this->ours, 'marketplace', 'Invented marketplace', 'AED');
        $import = $this->bring($source, 'settlement.csv', "Settlement ID,Payout Date,Order ID,Sales,Refunds,Commission,Shipping Fee,VAT on Fees,Storage Fee,Currency\n"
            ."S-9,2026-01-31,M-1,200.00,,-30.00,-8.00,-1.90,,AED\nS-9,2026-01-31,M-2,,-50.00,7.50,,,,AED\nS-9,2026-01-31,,,,,,,-4.25,AED\nS-10,2026-02-07,M-3,10.00,,-1.50,,,,AED\n");
        self::assertSame('marketplace_settlement', $import->kind);
        $this->takeFile($source, $this->readAsProposed($source, $import, ['amounts' => 'point']));

        self::assertSame([['S-10', '8.500000', '2026-02-07'], ['S-9', '113.350000', '2026-01-31']], array_map(static fn (object $one): array => [$one->key, $one->amount, substr($one->made_on, 0, 10)], collect($this->standing($source, 'payouts'))->sortBy('key', SORT_STRING)->values()->all()));
        self::assertEquals(['charge' => ['M-1', 'M-3'], 'commission' => ['M-1', 'M-2', 'M-3'], 'refund' => ['M-2'], 'shipping' => ['M-1'], 'storage' => [null], 'tax' => ['M-1']],
            DB::table('fabric_payout_items')->where('legal_entity_id', $this->ours->id)->orderBy('kind')->orderBy('for_key')->get(['kind', 'for_key'])->groupBy('kind')->map->pluck('for_key')->toArray());
    }

    #[Test]
    public function the_books_of_another_program_come_in_as_balances_and_entries(): void
    {
        $source = $this->fileSource($this->ours, 'system', 'Invented books');
        $balance = $this->bring($source, 'trial.csv', "Account code,Account name,Debit,Credit\n1000,Cash,500.000,\n4000,Sales,,500.000\n", ['kind' => 'trial_balance']);
        $this->takeFile($source, $this->readAsProposed($source, $balance, ['amounts' => 'point'], told: ['given' => ['on_day' => '2026-01-31']]));
        self::assertSame([['1000', '500.000000', null], ['4000', null, '500.000000']], array_map(static fn (object $one): array => [$one->account_code, $one->debit, $one->credit], $this->standing($source, 'ledger_balances')));

        $journal = $this->bring($source, 'journal.csv', "Entry number,Date,Account code,Debit,Credit\nJV-1,2026-01-31,1000,20.000,\nJV-1,2026-01-31,4000,,20.000\nJV-2,2026-01-31,1000,abc,\nJV-2,2026-01-31,4000,,5.000\n", ['kind' => 'postings']);
        $journal = $this->takeFile($source, $this->readAsProposed($source, $journal, ['amounts' => 'point']));
        self::assertSame(['JV-1'], array_column($this->standing($source, 'ledger_entries'), 'key'), 'half of an entry is no entry');
        self::assertSame([1, 2], [$journal->rows_fresh, $journal->rows_refused]);
    }

    #[Test]
    public function a_balance_beside_each_line_shows_that_a_line_is_missing(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->readAsProposed($source, $this->bring($source, 'bank.csv', "Date,Description,Amount,Balance\n2026-01-13,One,10.00,110.00\n2026-01-14,Two,5.00,115.00\n2026-01-16,Four,1.00,136.00\n"));

        self::assertSame(['balances_break'], self::codes($import));
        self::assertEquals(['lines' => 1, 'at' => 4], $import->found['findings'][0]['with']);
    }

    #[Test]
    public function a_file_that_something_rests_on_is_not_taken_back_by_halves(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'bank.csv', "Date,Description,Amount\n2026-01-13,One,10.00\n2026-01-14,Two,5.00\n")));
        $kept = $this->standing($source, 'movements')[1]->key;
        $this->app->bind('tests.holds', static fn (): HoldsFacts => new class($kept) implements HoldsFacts
        {
            public function __construct(private string $kept) {}

            public function why(): string
            {
                return 'a_decision';
            }

            public function among(int $company, string $dataset, array $facts): array
            {
                return array_column(array_filter($facts, fn (array $one): bool => $one['key'] === $this->kept), 'id');
            }
        });
        $this->app->tag(['tests.holds'], 'fabric.holds');

        $this->assertRefused('something_rests_on_it', fn () => $this->undoFile($source, $import));
        self::assertCount(2, $this->standing($source, 'movements'));
        self::assertSame(ConnectImport::TAKEN, $import->fresh()?->state ?? $this->inCompany($this->ours, $this->owner, static fn (): string => $import->refresh()->state));
    }

    #[Test]
    public function what_broke_off_is_gone_on_with_and_nothing_comes_in_twice(): void
    {
        $source = $this->fileSource($this->ours);
        $lines = implode('', array_map(static fn (int $at): string => sprintf("2026-01-%02d,Line %d,%d.00\n", 13 + $at % 10, $at, $at), range(1, 1200)));
        $import = $this->readAsProposed($source, $this->bring($source, 'bank.csv', "Date,Description,Amount\n".$lines));
        $stop = 2;
        $this->app->bind(SaysWhetherToRead::class, static function () use (&$stop) {
            return new class($stop) implements SaysWhetherToRead
            {
                public function __construct(private int &$left) {}

                public function whyNot(int $company): ?string
                {
                    return --$this->left < -1 ? 'stopped' : null;
                }
            };
        });
        $import = $this->takeFile($source, $import);
        self::assertSame([ConnectImport::STOPPED, 'center_stopped'], [$import->state, $import->state_why]);
        self::assertGreaterThan(0, $import->rows_fresh);
        self::assertLessThan(1200, $import->rows_fresh);

        $stop = 1000;
        $import = $this->takeFile($source, $import);
        self::assertSame([ConnectImport::TAKEN, 1200, 1200, 0], [$import->state, $import->rows_read, $import->rows_fresh, $import->rows_same]);
        self::assertCount(1200, $this->standing($source, 'movements'));
    }

    #[Test]
    public function a_file_nobody_takes_is_gone_after_an_hour(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->bring($source, 'bank.csv', "Date,Description,Amount\n2026-01-13,One,10.00\n");
        self::assertCount(1, Storage::disk(config('premier.exports.disk', 'local'))->allFiles());
        self::assertStringNotContainsString('One', (string) Storage::disk(config('premier.exports.disk', 'local'))->get($import->file_path), 'it lies there sealed');

        $this->travel(61)->minutes();
        $this->artisan('premier:connect-files-clear')->assertSuccessful();
        self::assertSame([ConnectImport::LET_GO, 'not_taken_in_time', null], $this->inCompany($this->ours, $this->owner, static fn (): array => array_values($import->refresh()->only(['state', 'state_why', 'file_path']))));
        self::assertSame([], Storage::disk(config('premier.exports.disk', 'local'))->allFiles());
    }

    #[Test]
    public function nothing_is_brought_to_a_source_that_is_read_by_itself(): void
    {
        $given = $this->sources($this->ours);

        self::assertNull($this->inCompany($this->ours, $this->owner, fn (): ?ConnectSource => app(FileSources::class)->find((int) $this->ours->id, (int) $given[array_key_first($given)]->id)));
    }

    private function assertRefused(string $why, callable $ask): void
    {
        try {
            $ask();
            self::fail('it was not refused');
        } catch (ImportRefused $refused) {
            self::assertSame([$why], $refused->problems);
        }
    }
}
