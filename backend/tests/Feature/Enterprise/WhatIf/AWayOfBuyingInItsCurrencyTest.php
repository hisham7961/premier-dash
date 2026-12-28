<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\WhatIf;

use App\Domain\Access\Permissions as P;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GoodsOfTheWorld;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/** An order in the company's own currency bears no risk of exchange, and one in another currency is not taken at one for one. */
final class AWayOfBuyingInItsCurrencyTest extends TestCase
{
    use GoodsOfTheWorld;
    use RefreshDatabase;

    #[Test]
    public function a_rate_stands_only_where_there_is_one(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_SIMULATE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::SALES_VIEW]);
        $of = $this->sources($this->ours);
        $this->counted($of['store'], '2026-05-31', 'ABC', 500);
        $this->wentOut($of['store'], 'ABC', '2026-05-01', '2026-05-31', 10);
        $line = static fn (string $price): array => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 100, 'unit_price' => $price]];
        $this->ordered($of['table'], 'P-1', '2026-05-01', '2026-05-20', [], $line('1.500'));
        $this->ordered($of['table'], 'P-2', '2026-05-02', '2026-05-20', ['supplier_key' => 's-2', 'supplier_name' => 'Far mill', 'currency' => 'CHF'], $line('7'));
        $this->linked();

        $url = '/api/v1/enterprise/views/what-if/models/supply';
        $ways = array_column($this->actingAs($this->owner, 'sanctum')->getJson($url.'?companies='.$this->ours->id)->assertOk()->json('data.parts'), null, 'name');
        $this->assertArrayNotHasKey('rate', $ways['Invented mill']['values']);
        $this->assertSame('1.5', $ways['Invented mill']['values']['piece_price']['value']);
        // Nobody knows a rate for the other: seven of its money are not told as seven of ours.
        $this->assertSame([null, 'not_known'], [$ways['Far mill']['values']['piece_price']['value'], $ways['Far mill']['values']['piece_price']['state']]);

        $only = ['parts' => [['key' => $ways['Invented mill']['key'], 'values' => ['shipping' => '0', 'days' => '5']]], 'whole' => ['price' => '5']];
        $rows = array_column(array_column($this->postJson($url.'/run?companies='.$this->ours->id, $only)->assertOk()->json('data.blocks'), null, 'key')['assumed']['rows'], 'cells', 'key');
        $rate = array_values(array_filter($rows, static fn (string $key): bool => str_ends_with($key, '-rate'), ARRAY_FILTER_USE_KEY));
        $this->assertSame([false], array_map(static fn (array $one): bool => isset($one['careful']) || isset($one['hopeful']), $rate));
    }

    /** At 291,000 to one, a piece of 1,455,000 costs 5 and a thousand of them 5,000. The rate has as many digits as that takes. */
    #[Test]
    public function the_rate_of_a_weak_currency_is_offered_and_taken_with_the_digits_that_count(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_SIMULATE, P::INVENTORY_VIEW, P::INVENTORY_VIEW_VALUATION, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::SALES_VIEW]);
        (new MirroredBooks($this->books['ours'], 70000))->rate('LBP', '2026-05-31', '291000');
        $of = $this->sources($this->ours);
        $this->counted($of['store'], '2026-05-31', 'ABC', 500);
        $this->wentOut($of['store'], 'ABC', '2026-05-01', '2026-05-31', 10);
        $this->ordered($of['table'], 'P-1', '2026-05-02', '2026-05-20', ['currency' => 'LBP'], [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1000, 'received' => 1000, 'unit_price' => '1455000']]);
        $this->linked();

        $url = '/api/v1/enterprise/views/what-if/models/supply';
        $way = $this->actingAs($this->owner, 'sanctum')->getJson($url.'?companies='.$this->ours->id)->assertOk()->json('data.parts.0');
        $this->assertSame(['1455000', '0.00000343643'], [$way['values']['piece_price']['value'], $way['values']['rate']['value']]);

        $asked = ['parts' => [['key' => $way['key'], 'values' => ['rate' => '0.00000343643', 'shipping' => '0', 'days' => '5']]], 'whole' => ['price' => '9']];
        $this->postJson($url.'/run?companies='.$this->ours->id, $asked)->assertOk();
    }
}
