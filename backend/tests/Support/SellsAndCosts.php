<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Orders of invented stores with what they cost, and the views of selling asked over the wire. */
trait SellsAndCosts
{
    /** @var array<string, ConnectSource> */
    private array $of;

    private function openTheShops(string $now = '2026-06-15 09:00:00'): void
    {
        $this->travelTo($now);
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS, P::INVENTORY_VIEW]);
        $this->of = $this->sources($this->ours);
    }

    /**
     * @param  array<string, mixed>  $as
     * @param  list<array<string, mixed>>  $lines  each with a cost for one piece, or without one
     */
    private function sold(string $key, string $total, array $as = [], array $lines = [], string|ConnectSource $in = 'store'): void
    {
        $lines = array_map(static fn (array $one, int $at): array => ['key' => 'l'.$at, 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 1, ...$one], $lines, array_keys($lines));
        $this->takeIn($in instanceof ConnectSource ? $in : $this->of[$in], 'orders', [[
            'key' => $key, 'number' => $key, 'placed_at' => '2026-05-10T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => true, ...$as, 'children' => ['order_lines' => $lines],
        ]]);
    }

    private function feeOf(string $charge, string $order, string $amount, string $fee, string $day = '2026-05-10'): void
    {
        $this->takeIn($this->of['gateway'], 'charges', [['key' => $charge, 'state' => 'captured', 'amount' => $amount, 'captured' => $amount, 'fee' => $fee, 'currency' => 'KWD', 'made_at' => $day.'T09:05:00Z', 'order_key' => $order, 'order_number' => $order]]);
    }

    private function idOf(string $order): int
    {
        return (int) DB::table('fabric_orders')->where('legal_entity_id', $this->ours->id)->where('key', $order)->value('id');
    }

    /** @param  array<string, mixed>  $question */
    private function opens(string $view, array $question = [], ?User $by = null, ?LegalEntity $of = null): array
    {
        return $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/{$view}?".http_build_query(['companies' => ($of ?? $this->ours)->id, 'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31', ...$question]))->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $told */
    private function block(array $told, string $key): ?array
    {
        return collect($told['blocks'])->firstWhere('key', $key);
    }

    /**
     * The figures of a page in short, by the key of the tile.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, string>
     */
    private function tiles(array $told, string $block = 'at_a_glance'): array
    {
        return array_map(self::short(...), array_column($this->block($told, $block)['tiles'] ?? [], 'value', 'key'));
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, array<string, string|null>> by the key of the row, each figure and word in short
     */
    private function rows(array $told, string $block): array
    {
        return array_map(static fn (array $row): array => array_map(self::short(...), $row), array_column($this->block($told, $block)['rows'] ?? [], 'cells', 'key'));
    }

    private static function short(mixed $one): ?string
    {
        return match (true) {
            ! is_array($one) => $one === null ? null : (string) $one,
            isset($one['text']) => $one['text'],
            isset($one['said']) => self::short($one['said']),
            isset($one['words']) => self::short($one['words']),
            ($one['value'] ?? null) === null => 'none: '.($one['reason'] ?? $one['reason_code'] ?? '?'),
            default => ($one['state'] === 'estimated' ? '~' : '').$one['value'],
        };
    }
}
