<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Supply;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\TestCase;

/** What a count proves and what it does not: of which store, of which day, in which unit, and what may be sold of it. */
final class WhatACountSaysTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_KEEP_TERMS, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING]);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function a_store_stands_with_its_own_last_count_and_the_page_names_the_one_not_counted_on_the_last_day(): void
    {
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 10, ['place_key' => 'main', 'place_name' => 'Main']);
        $this->counted($this->of['table'], '2026-05-30', 'ABC', 500, ['place_key' => 'east', 'place_name' => 'East', 'lot' => 'EE', 'expires_on' => '2026-05-20']);

        $told = $this->page('stores');
        $this->assertSame(['2', '510', '10'], array_map(fn (string $key): string => $this->tile($told, $key), ['stores', 'on_hand', 'free']));
        $this->assertStringContainsString('East', implode(' ', array_map(self::words(...), $told['gaps'])));
        $this->assertSame('partial', array_column($told['coverage'], null, 'dataset')['stock']['state']);
        $this->assertStringContainsString('EE', implode(' ', self::sentencesOf($this->page('lots')['blocks']['look'])));
    }

    #[Test]
    public function the_orders_a_lot_can_have_gone_to_reach_to_today_as_long_as_no_count_is_without_it(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-05-20', '2026-05-31', 5);

        foreach (['2026-05-21' => 100, '2026-05-28' => 60] as $day => $pieces) {
            $this->counted($this->of['table'], $day, 'ABC', $pieces, ['lot' => 'L-9', 'expires_on' => '2028-01-01']);
        }

        $this->faulty('L-9');
        $this->linked();
        $went = $this->page('lots', ['search' => 'L-9'])['blocks']['went'];
        $said = implode(' ', self::sentencesOf($went));

        // One order a day from the 21st to the 31st, and one of the 20th that may have waited.
        $this->assertStringContainsString('11 orders of the article were placed or sent in these days, with 55 pieces.', $said);
        $this->assertStringContainsString('from 21 May 2026 to today', $said);
        $this->assertStringContainsString('1 more orders of the 30 days before 21 May 2026', $said);
        $this->assertStringNotContainsString('no others', (string) self::words($went['says']));
    }

    #[Test]
    public function goods_under_doubt_or_over_their_day_are_never_moved_and_never_free_to_sell(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-04-01', '2026-05-31', 5);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 500, ['lot' => 'BAD-1', 'expires_on' => '2028-01-01']);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 300, ['lot' => 'OVER', 'expires_on' => '2026-05-01']);
        $this->faulty('BAD-1');
        $this->linked();

        $told = $this->page('stores');
        $this->assertSame(['800', '0'], [$this->tile($told, 'on_hand'), $this->tile($told, 'free')]);
        $this->assertSame('0', (string) self::cells($told['blocks']['articles'], 'ABC')['free']['value']);
        $this->assertSame([], self::sentencesOf($told['blocks']['moves'] ?? null));
        $this->assertContains('ABC: nothing is left to sell, and nothing of it is ordered.', self::sentencesOf($this->page('overview')['blocks']['look']));
    }

    #[Test]
    public function the_room_of_a_store_is_given_once_and_to_the_article_that_is_gone_there_first(): void
    {
        foreach (['ABC' => 20, 'DEF' => 5] as $sku => $left) {
            foreach (['2026-05-01' => 150, '2026-05-31' => $left] as $day => $pieces) {
                $this->counted($this->of['table'], $day, $sku, $pieces, ['place_name' => 'Main']);
                $this->counted($this->of['table'], $day, $sku, 1000, ['place_key' => 'east', 'place_name' => 'East']);
            }
        }

        $this->rule('main', ['least_days' => 30, 'most_days' => 60, 'pieces' => 100]);
        $this->rule('east', ['least_days' => 1, 'most_days' => 10]);

        // 25 pieces lie in Main, which holds 100: room for 75, and all of it goes to the one with fewer days left.
        $moves = self::sentencesOf($this->page('stores')['blocks']['moves']);
        $this->assertCount(1, $moves);
        $this->assertStringContainsString('Move 75 pieces of DEF from East to Main', $moves[0]);
    }

    #[Test]
    public function what_a_count_does_not_say_is_not_told_as_nought_and_nothing_agrees_where_nothing_was_compared(): void
    {
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 80, ['free' => null]);
        $told = $this->page('stores');
        $store = self::cells($told['blocks']['stores'], 'Invented store');

        foreach ([$store['free'], $store['reserved'], $store['damaged'], self::cells($told['blocks']['articles'], 'ABC')['coming']] as $value) {
            $this->assertSame(['unavailable', null], [$value['state'], $value['value']]);
        }

        $this->assertStringStartsWith('Nothing could be compared', self::sentencesOf($told['blocks']['differences'])[0]);
        $this->getJson('/api/v1/enterprise/companies/'.$this->ours->id.'/stock-differences')->assertOk()->assertJsonPath('meta.compared', 0);
    }

    #[Test]
    public function an_article_that_the_last_count_no_longer_has_is_told_as_gone(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-04-01', '2026-05-31', 5);
        $this->counted($this->of['table'], '2026-05-24', 'ABC', 35);
        $this->counted($this->of['table'], '2026-05-31', 'OTHER', 35);
        $this->linked();

        $told = $this->page('overview');
        $this->assertSame('1', $this->tile($told, 'runs_out'));
        $this->assertSame(['ABC (not in the last count of 31 May 2026): nothing is left to sell, and nothing of it is ordered.'], self::sentencesOf($told['blocks']['look']));
    }

    #[Test]
    public function an_old_count_is_named_with_its_day_and_never_called_good(): void
    {
        $this->wentOut($this->of['store'], 'ABC', '2026-04-01', '2026-05-31', 5);
        $this->counted($this->of['table'], '2026-04-03', 'ABC', 60);
        $this->linked();

        $told = $this->page('overview');
        $this->assertStringContainsString('3 April 2026', implode(' ', array_map(self::words(...), $told['gaps'])));
        $this->assertSame('stale', array_column($told['coverage'], null, 'dataset')['stock']['state']);
        $this->assertSame([], $told['blocks']['out']['rows'] ?? []);
        $this->assertNotContains('Nothing is late, runs out or ends soon.', self::sentencesOf($told['blocks']['look']));
        $this->assertNotSame('good', $told['blocks']['look']['sentences'][0]['tone'] ?? null);
    }

    #[Test]
    public function cartons_of_a_size_nobody_told_stand_apart_and_are_in_no_number_of_pieces(): void
    {
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 240, ['unit' => 'piece', 'lot' => 'B']);
        $this->counted($this->of['table'], '2026-05-31', 'ABC', 10, ['unit' => 'carton', 'lot' => 'A']);

        $told = $this->page('stores');
        $this->assertSame('240', $this->tile($told, 'on_hand'));
        $this->assertStringContainsString('ABC (carton)', implode(' ', array_map(self::words(...), $told['gaps'])));
        $this->assertSame('10', (string) self::cells($told['blocks']['articles'], 'ABC (carton)')['on_hand']['value']);
    }

    /** @param  array<string, mixed>  $told */
    private function tile(array $told, string $key): string
    {
        return (string) array_column($told['blocks']['glance']['tiles'], null, 'key')[$key]['value']['value'];
    }

    private function faulty(string $lot): void
    {
        $this->takeIn($this->of['table'], 'defects', [['key' => 'd1', 'kind' => 'faulty', 'on_day' => '2026-05-29', 'sku' => 'ABC', 'lot' => $lot, 'stage' => 'customer', 'quantity' => 3, 'currency' => 'KWD']]);
    }

    /** @param  array<string, int>  $says */
    private function rule(string $store, array $says): void
    {
        DB::table('enterprise_supply_rules')->insert(['legal_entity_id' => $this->ours->id, 'kind' => 'store', 'about' => 'source:'.$this->of['table']->id.'/'.$store, 'version' => 1, 'says' => json_encode($says), 'why' => 'Invented', 'state' => 'holds',
            'proposed_by' => $this->owner->id, 'proposed_at' => now(), 'decided_by' => $this->insider->id, 'decided_at' => now()]);
    }
}
