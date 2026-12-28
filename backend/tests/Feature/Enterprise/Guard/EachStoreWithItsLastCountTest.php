<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** Stores are not counted on one day: what lies in each is what was counted there last. */
final class EachStoreWithItsLastCountTest extends TestCase
{
    use MoneyOnItsWay;
    use RefreshDatabase;
    use WatchedByGuardians;

    protected function setUp(): void
    {
        parent::setUp();
        $this->watchFrom();
        $this->everyDay('2026-05-01', '2026-06-14', fn (string $day) => $this->sells($day, 2));
        $this->spends('2026-05-01', '2026-06-14', '20');
    }

    private function counted(string $in, string $day, string $place, string $sku, string $left): void
    {
        $this->takeIn($this->of[$in], 'stock', [['key' => "{$day}-{$place}-{$sku}", 'on_day' => $day, 'place_key' => $place, 'place_kind' => 'own', 'product_key' => strtolower($sku), 'sku' => $sku, 'on_hand' => $left, 'free' => $left]]);
    }

    #[Test]
    public function what_lies_in_one_store_is_there_after_another_was_counted_empty(): void
    {
        $this->counted('store', '2026-06-10', 'warehouse', 'SKU-1', '4000');
        $this->counted('storeTwo', '2026-06-12', 'front', 'SKU-1', '0');

        self::assertSame([], $this->ask('ads_run_without_stock'));
    }

    #[Test]
    public function what_is_gone_stays_gone_after_another_store_was_counted(): void
    {
        $this->counted('store', '2026-06-10', 'warehouse', 'SKU-1', '0');
        self::assertCount(1, $this->ask('ads_run_without_stock'));

        $this->counted('storeTwo', '2026-06-12', 'front', 'SKU-9', '5');
        self::assertCount(1, $this->ask('ads_run_without_stock'));
    }
}
