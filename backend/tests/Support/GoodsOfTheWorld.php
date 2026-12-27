<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;

/** Goods of the companies of {@see EnterpriseWorld}: orders to suppliers, consignments, counts, parcels and what came back. */
trait GoodsOfTheWorld
{
    use EnterpriseWorld;

    /**
     * What the page of supply tells, its blocks by their keys.
     *
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>
     */
    private function page(string $key, array $question = [], ?User $by = null): array
    {
        // Each question is a request of its own: a route keeps its controller, and that what it was given.
        $this->app->forgetScopedInstances();
        array_map(static fn (Route $one) => $one->flushController(), app('router')->getRoutes()->getRoutes());
        $failed = [];
        Event::listen(static function (MessageLogged $said) use (&$failed): void {
            $said->message === 'A block of a view failed.' && $failed[] = $said->context;
        });
        $question += ['companies' => (string) $this->ours->id, 'start' => '2026-05-01', 'end' => '2026-05-31', 'currency' => 'KWD'];
        $told = $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/supply.{$key}?".http_build_query($question))->assertOk()->json('data');
        $this->assertSame([], $failed, 'A block that breaks is left out of the answer, and is no answer.');

        return ['blocks' => array_column($told['blocks'], null, 'key')] + $told;
    }

    /** @param  array<string, mixed>  $block  @return array<string, mixed> the cells of the row whose first words these are */
    private static function cells(array $block, string $name, string $column = 'name'): array
    {
        return array_find($block['rows'], static fn (array $row): bool => self::words($row['cells'][$column]) === $name)['cells'] ?? [];
    }

    /** @param  array<string, mixed>|string|null  $said */
    private static function words(array|string|null $said): ?string
    {
        return is_array($said) ? $said['text'] ?? self::words($said['said'] ?? null) : $said;
    }

    /** @param  array<string, mixed>|null  $block  @return list<string> */
    private static function sentencesOf(?array $block): array
    {
        return array_map(static fn (array $one): string => (string) self::words($one['said']), $block['sentences'] ?? []);
    }

    /**
     * A consignment by sea of 1,000 light and 500 heavy pieces, with one bill of freight.
     *
     * @param  array<string, mixed>  $as
     * @param  list<array<string, mixed>>  $costs
     */
    private function shipped(ConnectSource $source, string $key = 'SEA-1', array $as = [], array $costs = [['key' => 'f', 'kind' => 'freight', 'amount' => '68.880', 'currency' => 'KWD', 'by' => 'weight', 'is_in_stock_value' => false]], array $lines = []): void
    {
        $this->takeIn($source, 'freights', [['key' => $key, 'mode' => 'sea', 'state' => 'received', 'booked_on' => '2026-05-02', 'left_on' => '2026-05-05', 'expected_in' => '2026-05-15', 'arrived_on' => '2026-05-16', 'cleared_on' => '2026-05-18', 'received_on' => '2026-05-19', ...$as,
            'children' => ['freight_costs' => $costs, 'freight_lines' => $lines ?: [
                ['key' => 'light', 'sku' => 'LIGHT', 'quantity' => 1000, 'received' => 1000, 'unit_price' => '1.000', 'currency' => 'KWD', 'weight_kg' => '10'],
                ['key' => 'heavy', 'sku' => 'HEAVY', 'quantity' => 500, 'received' => 500, 'unit_price' => '2.000', 'currency' => 'KWD', 'weight_kg' => '400'],
            ]]]]);
    }

    /** @param  array<string, mixed>  $as */
    private function counted(ConnectSource $source, string $day, string $sku, string|int $pieces, array $as = []): void
    {
        $this->takeIn($source, 'stock', [['key' => implode('/', [$day, $sku, $as['place_key'] ?? 'main', $as['lot'] ?? '-']), 'on_day' => $day, 'place_key' => 'main', 'place_name' => 'Invented store', 'place_kind' => 'own', 'sku' => $sku, 'product_key' => $sku, 'on_hand' => $pieces, 'free' => $pieces, 'currency' => 'KWD', ...$as]]);
    }

    /** @param  array<string, mixed>  $as  @param  list<array<string, mixed>>  $lines */
    private function ordered(ConnectSource $source, string $number, string $on, ?string $for, array $as = [], array $lines = [['key' => 'a', 'sku' => 'ABC', 'quantity' => 100, 'received' => 0, 'unit_price' => '1.000']]): void
    {
        $this->takeIn($source, 'supplies', [['key' => $number, 'number' => $number, 'supplier_key' => 's-1', 'supplier_name' => 'Invented mill', 'state' => 'ordered', 'ordered_on' => $on, 'promised_on' => $for, 'currency' => 'KWD', ...$as, 'children' => ['supply_lines' => $lines]]]);
    }

    /** One order a day over these days. */
    private function wentOut(ConnectSource $source, string $sku, string $from, string $to, int $pieces): void
    {
        $rows = [];

        for ($day = CarbonImmutable::parse($from, 'Asia/Kuwait'); $day->toDateString() <= $to; $day = $day->addDay()) {
            $at = $day->setTime(12, 0)->utc()->toIso8601ZuluString();
            $rows[] = ['key' => $sku.$day->toDateString(), 'seen_at' => $at, 'number' => $sku.$day->toDateString(), 'placed_at' => $at, 'state' => 'completed', 'currency' => 'KWD', 'goods' => '10', 'total' => '10', 'country' => 'KW',
                'children' => ['order_lines' => [['key' => 'a', 'sku' => $sku, 'product_key' => $sku, 'quantity' => $pieces, 'unit_price' => '5', 'total' => (string) ($pieces * 5)]]]];
        }

        $this->takeIn($source, 'orders', $rows);
    }

    /** Which articles, suppliers and orders are one and the same, as every night. */
    private function linked(LegalEntity ...$companies): void
    {
        foreach ($companies ?: [$this->ours] as $one) {
            LookForWhatIsOne::dispatchSync((int) $one->id);
        }
    }
}
