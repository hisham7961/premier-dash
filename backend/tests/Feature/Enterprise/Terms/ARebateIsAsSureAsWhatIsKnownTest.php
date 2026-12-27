<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Terms;

use App\Domain\Access\Permissions as P;
use App\Models\EnterpriseTerm;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreementsOfTheWorld;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/** 5% from 100,000 on, by year. What was bought, taken back and credited is counted once, before tax, and what nobody tells is not told as sure. */
final class ARebateIsAsSureAsWhatIsKnownTest extends TestCase
{
    use AgreementsOfTheWorld;
    use RefreshDatabase;

    private const array YEAR = ['from' => '2025-01-01', 'to' => '2025-12-31'];

    private MirroredBooks $mirror;

    private int $mill;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheAgreements();
        $this->mirror = new MirroredBooks($this->books['ours'], 7000);
        $this->mill = $this->mirror->partner('Invented works');
    }

    /** 5% of 100,001.000 is 5,000.050. A note of 4,500.000 and 675.000 tax leaves 500.050 of it. */
    #[Test]
    public function a_credit_note_is_set_against_a_rebate_before_tax_with_its_amount_before_tax(): void
    {
        $this->bill('BILL-1', '2025-03-10', '100001.000', '15000.150');
        $this->note('RB-1', '2026-02-01', '4500.000', ['tax' => '675.000']);
        $net = $this->rebate(['counts' => 'invoiced']);
        $note = $this->on('GET', "terms/{$net->id}")->json('data.credit_notes.0');
        $this->assertSame('4500.000', $note['amount']);
        $its = $this->on('POST', "terms/{$net->id}/credits", ['for' => '2025-12-31', 'origin' => $note['origin'], 'key' => $note['key']])->assertOk()->json('data');
        $this->assertSame(['5000.050', '4500.000', '500.050', null], $this->year($its, 'worked_out', 'credited', 'open', 'beyond'));
        $this->assertSame([['not_credited', '500.050']], array_map(static fn (array $one): array => [$one['kind']['value'], $one['worth']['value']], $its['beside']));
        $this->assertSame('net', $its['credits'][0]['tax']['value']);

        // One that is only typed is asked the same.
        $typed = ['for' => '2025-12-31', 'on' => '2026-03-01', 'amount' => '100', 'currency' => 'KWD', 'number' => 'CN-9'];
        $this->on('POST', "terms/{$net->id}/credits", $typed)->assertStatus(422)->assertJsonPath('problems.0', 'says_no_tax');
        $this->on('POST', "terms/{$net->id}/credits", $typed + ['tax' => 'gross'])->assertStatus(422)->assertJsonPath('problems.0', 'credit_with_another_tax');
        $this->on('POST', "terms/{$net->id}/credits", $typed + ['tax' => 'net'])->assertOk();
    }

    #[Test]
    public function a_rebate_with_tax_takes_the_whole_of_the_note(): void
    {
        $this->bill('BILL-1', '2025-03-10', '100000.000', '15000.000');
        $this->note('RB-1', '2026-02-01', '4500.000', ['tax' => '675.000']);
        DB::table('invoice_items')->where('invoice_id', DB::table('invoices')->where('name', 'BILL-1')->value('id'))->update(['price_total' => '115000']);
        $gross = $this->rebate(['counts' => 'invoiced', 'tax' => 'gross']);
        // 5% of 115,000 is 5,750.
        $its = $this->on('POST', "terms/{$gross->id}/credits", ['for' => '2025-12-31', 'origin' => 'odoo:'.$this->account(), 'key' => $this->keyOf('RB-1')])->assertOk()->json('data');
        $this->assertSame(['5750.000', '5175.000', '575.000'], $this->year($its, 'worked_out', 'credited', 'open'));
    }

    /** 120,000 ordered and 60,000 of it back is 60,000, and that earns nothing. */
    #[Test]
    public function what_a_note_in_the_books_takes_back_comes_off_what_was_ordered(): void
    {
        $order = $this->order('P-1', '2025-02-10', '120000.000');
        $this->bill('BILL-1', '2025-02-20', '120000.000', with: ['invoice_origin' => 'P-1']);
        $this->note('RB-1', '2025-03-01', '60000.000', ['reversed_entry_odoo_id' => (int) $this->keyOf('BILL-1')]);
        $term = $this->rebate();
        $its = $this->told($term);
        $this->assertSame(['60000.000', '0.000', '0.000'], $this->year($its, 'amount', 'worked_out', 'open'));
        $this->assertSame([[], []], [$this->reasons($its), $its['beside']], 'It names its bill, and the bill its order.');
        $this->assertSame($order, DB::table('purchase_orders')->value('id'));

        // One that names no bill may be for something else: it comes off, and the result says so.
        DB::table('invoices')->where('name', 'RB-1')->update(['reversed_entry_odoo_id' => null, 'amount_untaxed' => '10000']);
        DB::table('invoice_items')->where('invoice_id', DB::table('invoices')->where('name', 'RB-1')->value('id'))->update(['price_subtotal' => '10000']);
        $its = $this->told($term);
        $this->assertSame(['110000.000', '5500.000'], $this->year($its, 'amount', 'worked_out'));
        $this->assertSame(['note_without_order'], $this->reasons($its));
        $this->assertSame('estimated', $its['beside'][0]['worth']['state']);

        // Who may not see bills is told that they are not in it, and not whether there are any.
        $buyer = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]);
        $its = $this->told($term, $buyer);
        $this->assertSame([['notes_not_shown'], false], [$this->reasons($its), str_contains((string) json_encode($its), 'RB-1')]);
    }

    #[Test]
    public function what_was_received_is_not_sure_while_notes_of_the_supplier_stand_beside_it(): void
    {
        $this->order('P-1', '2025-02-10', '120000.000', ['moved' => '1000'], ['receipt_status' => 'full']);
        DB::table('shipments')->insert(['odoo_connection_id' => $this->account(), 'odoo_id' => 5001, 'company_id' => $this->mirror->company->id, 'name' => 'IN-1', 'picking_type_code' => 'incoming', 'state' => 'done', 'date_done' => '2025-02-20 10:00:00',
            'purchase_order_odoo_id' => DB::table('purchase_orders')->value('odoo_id'), 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $term = $this->rebate(['counts' => 'received']);
        $this->assertSame([['120000.000'], []], [$this->year($this->told($term), 'amount'), $this->reasons($this->told($term))]);
        $this->note('RB-1', '2025-03-01', '60000.000');
        $this->assertSame(['notes_beside'], $this->reasons($this->told($term)));
    }

    /** 5% of each bill: of 2,000 that all went back nothing, and of 3,000 of which 1,000 went back 100. */
    #[Test]
    public function where_each_bill_counts_alone_a_note_comes_off_the_bill_it_takes_back(): void
    {
        $this->bill('BILL-1', '2025-02-10', '2000.000');
        $this->bill('BILL-2', '2025-12-20', '3000.000');
        $this->note('RB-1', '2025-03-01', '2000.000', ['reversed_entry_odoo_id' => (int) $this->keyOf('BILL-1')]);
        // This one came after the last day of the term, and is still of a bill inside it.
        $this->note('RB-2', '2026-01-10', '1000.000', ['reversed_entry_odoo_id' => (int) $this->keyOf('BILL-2')]);
        $term = $this->rebate(['counts' => 'invoiced', 'by' => 'order', 'steps' => [['from' => '0', 'percent' => '5']]]);
        $its = $this->told($term);
        $this->assertSame([['2000.000', '100.000'], []], [$this->year($its, 'amount', 'worked_out'), $this->reasons($its)]);

        $this->note('RB-3', '2025-12-28', '500.000');
        $its = $this->told($term);
        $this->assertSame([['100.000'], ['some_unknown'], ['return_of_no_order']], [$this->year($its, 'worked_out'), $this->reasons($its), array_map(static fn (array $one): string => $one['why']['value'], $its['reckoning']['periods'][0]['out'])]);
    }

    /** 90,000 in a unit nobody can convert are 90,000 all the same: with 120,000 more they bring 10,500. */
    #[Test]
    public function an_order_whose_pieces_nobody_can_tell_counts_by_its_amount_and_is_named_where_pieces_count(): void
    {
        $this->order('P-1', '2025-02-10', '120000.000');
        $this->order('P-2', '2025-04-10', '90000.000', ['product' => 900002, 'uom' => 77]);
        $its = $this->told($this->rebate());
        $this->assertSame([['210000.000', '10500.000'], ['P-2', 'P-1']], [$this->year($its, 'amount', 'worked_out'), array_column($its['reckoning']['periods'][0]['rests'], 'number')]);

        $least = $this->agreed('6. The Buyer purchases not less than 1,500 pieces in each year.', 'least_quantity', self::YEAR + ['supplier' => $this->works(), 'owes' => 'we', 'body' => ['least' => '1500', 'measure' => 'pieces', 'by' => 'year', 'counts' => 'ordered']]);
        $its = $this->told($least);
        $this->assertSame([['pieces_unknown'], ['some_unknown']], [array_map(static fn (array $one): string => $one['why']['value'], $its['reckoning']['periods'][0]['out']), $this->reasons($its)]);
        $this->assertStringContainsString('not sure', $its['beside'][0]['said']['text']);
    }

    #[Test]
    public function an_order_told_without_its_lines_is_named_and_makes_a_result_unsure(): void
    {
        $this->bought('PO-1', '2025-02-10', 120_000);
        $this->ordered($this->of['table'], 'PO-2', '2025-04-10', null, [], []);
        $this->linked();
        $its = $this->told($this->agreed(self::REBATE, 'rebate', self::YEAR + ['supplier' => $this->supplier(), 'body' => self::body()]));
        $this->assertSame([['6000.000'], ['some_unknown'], ['PO-2']], [$this->year($its, 'worked_out'), $this->reasons($its), array_column($its['reckoning']['periods'][0]['out'][0]['lines'], 'number')]);
    }

    #[Test]
    public function less_than_the_least_is_said_only_of_days_somebody_told_of(): void
    {
        $this->bought('PO-9', '2026-01-10', 700);
        $this->linked();
        $least = $this->agreed('6. The Buyer purchases not less than 1,000 pieces in each quarter.', 'least_quantity', ['supplier' => $this->supplier(), 'owes' => 'we', 'from' => '2025-07-01', 'body' => ['least' => '1000', 'measure' => 'pieces', 'by' => 'quarter', 'counts' => 'ordered']]);
        $its = $this->told($least);
        $this->assertSame([['2026-03-31'], ['enterprise_terms.gaps.days_not_told']], [array_column($its['beside'], 'on'), array_column($its['gaps'], 'key')]);
        $this->assertStringContainsString('For 2 of its periods', $its['gaps'][0]['text']);
    }

    #[Test]
    public function books_that_are_read_back_to_june_do_not_tell_a_whole_year(): void
    {
        $this->bill('BILL-1', '2025-09-10', '120000.000');
        $term = $this->rebate(['counts' => 'invoiced']);
        $this->assertSame([], $this->reasons($this->told($term)));
        DB::table('sync_checkpoints')->insert(['odoo_connection_id' => $this->account(), 'model' => 'account.move', 'step_key' => 'invoices', 'backfill_complete' => false, 'backfill_oldest_date' => '2025-06-01', 'last_success_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['not_told'], $this->reasons($this->told($term)));
        DB::table('sync_checkpoints')->update(['backfill_complete' => true, 'last_success_at' => '2025-11-01 09:00:00']);
        $this->assertSame(['not_told'], $this->reasons($this->told($term)), 'They were last read in November.');
    }

    /** 200,000 bring 10,000 of rebate and 2,000 of bonus. The note of 4,000 pays one of them once, and is no return. */
    #[Test]
    public function one_credit_note_is_one_credit_whether_it_was_typed_or_chosen(): void
    {
        $this->bill('BILL-1', '2025-03-10', '200000.000');
        $this->note('RB-1', '2025-12-20', '4000.000', ['ref' => 'CN-77']);
        $a = $this->rebate(['counts' => 'invoiced']);
        $b = $this->agreed('9. A bonus of 1% is granted on all purchases in each year.', 'bonus', self::YEAR + ['supplier' => $this->works(), 'body' => ['steps' => [['from' => '0', 'percent' => '1']]] + self::body(['counts' => 'invoiced'])]);
        // The number the supplier gave it is typed, with an amount that is not the one in the books.
        $typed = ['for' => '2025-12-31', 'on' => '2025-12-21', 'amount' => '4500', 'tax' => 'net', 'currency' => 'KWD', 'number' => 'cn-77'];
        $its = $this->on('POST', "terms/{$a->id}/credits", $typed)->assertOk()->json('data');
        $this->assertSame([['200000.000', '10000.000', '4000.000'], true], [$this->year($its, 'amount', 'worked_out', 'credited'), $its['credits'][0]['is_of_the_books']]);
        $this->on('POST', "terms/{$b->id}/credits", ['for' => '2025-12-31', 'origin' => 'odoo:'.$this->account(), 'key' => $this->keyOf('RB-1')])->assertStatus(422)->assertJsonPath('problems.0', 'credited_already');
        $this->on('POST', "terms/{$b->id}/credits", $typed)->assertStatus(422)->assertJsonPath('problems.0', 'credited_already');
        $this->assertSame([['2000.000', '0.000'], []], [$this->year($this->told($b), 'worked_out', 'credited'), $this->told($b)['credit_notes']]);

        // One that comes into the books after its number was typed is that one.
        $this->on('POST', "terms/{$b->id}/credits", ['number' => 'CN-78', 'amount' => '500'] + $typed)->assertOk();
        $this->on('POST', "terms/{$a->id}/credits", ['number' => 'CN-78', 'amount' => '500'] + $typed)->assertStatus(422)->assertJsonPath('problems.0', 'credited_already');
        $this->note('RB-2', '2025-12-22', '500.000', ['ref' => 'CN-78']);
        $this->assertSame([['200000.000'], []], [$this->year($this->told($a), 'amount'), $this->told($a)['credit_notes']]);

        // Who may not see bills writes down no paper that is one.
        $this->note('RB-3', '2025-12-23', '300.000');
        $keeper = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_KEEP_TERMS, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]);
        $this->on('POST', "terms/{$b->id}/credits", ['number' => 'RB-3'] + $typed, $keeper)->assertStatus(422)->assertJsonPath('problems.0', 'stands_in_the_books');
    }

    #[Test]
    public function a_rebate_nobody_could_work_out_is_not_told_as_nothing_open(): void
    {
        $this->agreed(self::REBATE, 'rebate', self::YEAR + ['partner' => 'Only a name', 'body' => self::body()]);
        $tiles = fn (): array => array_column($this->page('agreements', ['start' => '2025-01-01', 'end' => '2026-06-01'])['blocks']['glance']['tiles'], 'value', 'key');
        $this->assertSame(['unavailable', 'unavailable'], [$tiles()['worked_out']['state'], $tiles()['open']['state']]);

        $this->bill('BILL-1', '2025-03-10', '120000.000');
        $this->rebate(['counts' => 'invoiced']);
        $this->assertSame([['estimated', '6000.000'], ['estimated', '6000.000']], [[$tiles()['worked_out']['state'], $tiles()['worked_out']['value']], [$tiles()['open']['state'], $tiles()['open']['value']]]);
    }

    private function bill(string $name, string $on, string $untaxed, string $tax = '0', array $with = []): void
    {
        $this->mirror->bill($name, $on, $with + ['partner' => $this->mill, 'untaxed' => $untaxed, 'tax' => $tax]);
    }

    private function note(string $name, string $on, string $untaxed, array $with = []): void
    {
        $this->mirror->document('in_refund', $name, $on, $with + ['partner' => $this->mill, 'untaxed' => $untaxed, 'tax' => '0']);
    }

    /** An order of 1,000 pieces in the books. */
    private function order(string $name, string $on, string $worth, array $line = [], array $as = []): int
    {
        $of = ['odoo_connection_id' => $this->account(), 'created_at' => now(), 'updated_at' => now(), 'synced_at' => now()];

        if (DB::table('units_of_measure')->where('odoo_connection_id', $this->account())->doesntExist()) {
            DB::table('units_of_measure')->insert([...$of, 'odoo_id' => 1, 'name' => 'Units', 'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units', 'factor' => '1', 'factor_inv' => '1']);
            $this->mirror->product('Invented article', odooId: 900001);
            $this->mirror->product('Another article', odooId: 900002);
        }

        $unit = DB::table('units_of_measure')->where('odoo_connection_id', $this->account())->value('id');
        DB::table('products')->where('odoo_connection_id', $this->account())->update(['uom_id' => $unit, 'uom_name' => 'Units']);
        $order = $this->mirror->purchase($name, $on, [$line + ['subtotal' => $worth, 'ordered' => '1000', 'product' => 900001]], $as + ['partner' => $this->mill, 'partner_name' => 'Invented works']);
        DB::statement('update purchase_order_items as f set product_id = p.id, uom_id = u.id from products as p left join units_of_measure as u on true where p.odoo_connection_id = f.odoo_connection_id and p.odoo_id = f.product_odoo_id and u.odoo_id = f.uom_odoo_id and u.odoo_connection_id = f.odoo_connection_id');
        DB::statement('update purchase_order_items as f set product_id = p.id from products as p where p.odoo_connection_id = f.odoo_connection_id and p.odoo_id = f.product_odoo_id and f.product_id is null');

        return (int) $order->id;
    }

    /** @param  array<string, mixed>  $as */
    private function bought(string $number, string $on, int $pieces, array $as = []): void
    {
        $this->ordered($this->of['table'], $number, $on, null, $as, [['key' => 'a', 'sku' => 'ABC', 'quantity' => $pieces, 'received' => 0, 'unit_price' => '1.000']]);
    }

    private function account(): int
    {
        return (int) $this->books['ours']->odoo_connection_id;
    }

    private function works(): string
    {
        return "odoo:{$this->account()}:{$this->mill}";
    }

    private function keyOf(string $paper): string
    {
        return (string) DB::table('invoices')->where('name', $paper)->value('odoo_id');
    }

    /** @return array<string, mixed> */
    private static function body(array $as = []): array
    {
        return $as + ['steps' => [['from' => '100000', 'percent' => '5', 'is_over' => true]], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true];
    }

    private function rebate(array $as = []): EnterpriseTerm
    {
        return $this->agreed(self::REBATE, 'rebate', self::YEAR + ['supplier' => $this->works(), 'body' => self::body($as)]);
    }

    /** @return array<string, mixed> */
    private function told(EnterpriseTerm $term, ?User $by = null): array
    {
        return $this->on('GET', "terms/{$term->id}", by: $by)->assertOk()->json('data');
    }

    /** @return list<?string> */
    private function year(array $its, string ...$what): array
    {
        return array_map(static fn (string $one): ?string => $its['reckoning']['periods'][0][$one]['value'] ?? null, $what);
    }

    /** @return list<string> */
    private function reasons(array $its): array
    {
        return array_map(static fn (array $one): string => substr($one['key'], strlen('enterprise_terms.because.')), $its['reckoning']['periods'][0]['because']);
    }
}
