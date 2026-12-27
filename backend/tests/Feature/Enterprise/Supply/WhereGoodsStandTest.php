<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** Goods on their way, what they cost once here, and the lots that lie in store: told by files alone. */
final class WhereGoodsStandTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW]);
    }

    #[Test]
    public function a_consignment_costs_what_was_paid_for_it_and_its_way_and_each_article_bears_its_weight(): void
    {
        $this->shipped($this->sources($this->ours)['table']);
        $told = $this->page('landed')['blocks'];
        $tiles = array_column($told['whole']['tiles'], null, 'key');

        $this->assertSame(['2000.000', '68.880', '2068.880', '68.880'], array_map(static fn (string $key): string => $tiles[$key]['value']['value'], ['goods', 'added', 'landed', 'outside']));
        [$light, $heavy] = [self::cells($told['articles'], 'LIGHT'), self::cells($told['articles'], 'HEAVY')];
        // 68.880 over 410 kg: 1.680 for the light ones and 67.200 for the heavy ones.
        $this->assertSame('1.002', $light['landed_each']['value']);
        $this->assertSame('2.134', $heavy['landed_each']['value']);
    }

    #[Test]
    public function a_late_bill_of_the_forwarder_changes_the_cost_and_says_since_when(): void
    {
        $table = $this->sources($this->ours)['table'];
        $this->shipped($table);
        $this->travelTo(CarbonImmutable::parse('2026-06-09 09:00', 'Asia/Kuwait'));
        $this->shipped($table, costs: [['key' => 'f', 'kind' => 'freight', 'amount' => '68.880', 'currency' => 'KWD', 'by' => 'weight', 'is_in_stock_value' => false], ['key' => 'c', 'kind' => 'clearance', 'amount' => '31.120', 'currency' => 'KWD', 'by' => 'value', 'is_in_stock_value' => false]]);

        $told = $this->page('landed')['blocks'];
        $this->assertContains('Consignment SEA-1 cost 2068.880 KWD and costs 2100.000 KWD since 9 June 2026.', self::sentencesOf($told['look']));
    }

    #[Test]
    public function what_the_books_hold_is_not_added_again_and_tax_that_comes_back_is_no_cost(): void
    {
        $this->shipped($this->sources($this->ours)['table'], costs: [
            ['key' => 'f', 'kind' => 'freight', 'amount' => '68.880', 'currency' => 'KWD', 'by' => 'weight', 'is_in_stock_value' => true],
            ['key' => 't', 'kind' => 'tax', 'amount' => '103.444', 'currency' => 'KWD', 'is_recoverable' => true],
            ['key' => 'd', 'kind' => 'duty', 'amount' => '100', 'currency' => 'USD', 'by' => 'value', 'is_in_stock_value' => false],
        ], as: ['incoterm' => 'DDP']);
        $told = $this->page('landed')['blocks'];
        $tiles = array_column($told['whole']['tiles'], null, 'key');

        $this->assertSame('103.444', $tiles['back']['value']['value']);
        $this->assertSame('68.880', $tiles['added']['value']['value'], 'A duty in dollars without a rate of its day is not turned over by a guess.');
        $said = self::sentencesOf($told['look']);
        $this->assertContains('Consignment SEA-1 has bills that are not known in full: duty.', $said);
        $this->assertContains('Consignment SEA-1 was bought DDP, where the seller bears freight, duty. It was billed all the same.', $said);
    }

    #[Test]
    public function a_lot_that_will_not_be_sold_in_time_says_how_many_pieces_are_left(): void
    {
        $at = $this->sources($this->ours);
        $this->wentOut($at['store'], 'ABC', '2026-04-01', '2026-05-31', 5);
        $this->counted($at['table'], '2026-06-01', 'ABC', 397, ['lot' => 'OLD', 'expires_on' => '2026-06-25', 'unit_value' => '2.000']);
        $this->counted($at['table'], '2026-06-01', 'ABC', 50, ['lot' => 'NEW', 'expires_on' => '2027-06-25']);
        $this->counted($at['table'], '2026-06-01', 'ABC', 10, ['lot' => 'NO-DAY']);
        $this->counted($at['table'], '2026-06-01', 'ABC', 3, ['lot' => 'OVER', 'expires_on' => '2026-05-25']);
        $this->linked();

        $told = $this->page('lots')['blocks'];
        $lot = static fn (string $name): array => self::cells($told['lots'], $name, 'lot');
        $this->assertSame(['Not sold in time', 'No last day told', 'Over its last day'], array_map(static fn (string $one): ?string => self::words($lot($one)['state']), ['OLD', 'NO-DAY', 'OVER']));
        $this->assertSame('24', $lot('OLD')['days_left']['value']);
        $this->assertSame('277', $lot('OLD')['left_over']['value']);
        $this->assertSame(1, $lot('OLD')['turn']['value']);
        $this->assertNull($lot('OVER')['turn'], 'What is over its day has no turn.');
        $this->assertNotSame('ok', $lot('NO-DAY')['days_left']['state']);

        $went = self::sentencesOf($this->page('lots', ['search' => 'OLD'])['blocks']['went']);
        $this->assertStringContainsString('counted from 1 June 2026 to 1 June 2026', $went[0]);
    }

    #[Test]
    public function the_way_of_goods_says_what_is_late_and_what_is_gone_before_the_next_ones_come(): void
    {
        $at = $this->sources($this->ours);
        $this->wentOut($at['store'], 'ABC', '2026-04-01', '2026-05-31', 5);
        $this->counted($at['table'], '2026-06-01', 'ABC', 30);
        $this->ordered($at['table'], 'P-1', '2026-04-20', '2026-05-20', ['state' => 'partly_received'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 60, 'unit_price' => '1.000'], ['key' => 'b', 'sku' => 'XYZ', 'quantity' => 10, 'received' => 0, 'unit_price' => '1.000']]);
        $this->ordered($at['table'], 'P-2', '2026-05-20', '2026-06-20');
        $this->shipped($at['table'], 'SEA-2', ['state' => 'arrived', 'cleared_on' => null, 'received_on' => null, 'arrived_on' => '2026-05-22']);
        $this->linked();

        $told = $this->page('overview')['blocks'];
        $tiles = array_map(static fn (array $one): int => (int) $one['value']['value'], array_column($told['glance']['tiles'], null, 'key'));
        $this->assertSame(['ordered' => 2, 'late' => 1, 'on_the_way' => 0, 'in_customs' => 1, 'runs_out' => 1, 'left_over' => 0], $tiles);
        $said = self::sentencesOf($told['look']);
        $this->assertContains('ABC is gone on 7 June 2026, before the next delivery on 20 June 2026.', $said);
        $this->assertContains('Order P-1 of Invented mill was promised for 20 May 2026 and is 12 days late.', $said);
        $this->assertContains('Consignment SEA-2 has been in customs for 10 days.', $said);
        $this->assertSame(1, $told['late']['all'], 'Two articles of one order are late once.');
    }

    #[Test]
    public function nobody_who_tells_anything_is_said_so_and_no_nought_is_shown(): void
    {
        foreach (['overview', 'landed', 'lots'] as $view) {
            $told = $this->page($view, ['companies' => (string) $this->ownBooks->id]);
            $this->assertSame(['unavailable', ['ways']], [$told['state'], array_keys($told['blocks'])], $view);
        }
    }
}
