<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\SourceScope;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Providers\Enterprise\FactsProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** A poll and a message that bring the same orders at the same moment, each on a connection of its own. */
final class TwoAtOnceTakeTheSameInOnceTest extends TestCase
{
    use FabricWorld;
    use WorkersOfTheirOwn;

    #[Test]
    public function two_workers_with_the_same_orders_and_one_newer_state_leave_one_fact_and_one_state_of_each(): void
    {
        $this->openTheFabric();
        $scope = [(string) $this->ours->id, (string) $this->shop->id];
        $came = $this->atOnce(self::class, [[...$scope, Taking::INCREMENTAL, 'placed', '2026-03-02T10:00:00Z', 'up'], [...$scope, Taking::MESSAGE, 'placed', '2026-03-02T10:00:00Z', 'down'], [...$scope, Taking::MESSAGE, 'shipped', '2026-03-03T10:00:00Z', 'down']]);

        self::assertSame(120, array_sum(array_column($came, 'fresh')));
        self::assertSame([[], [], []], array_column($came, 'refused'));
        self::assertSame(360, array_sum(array_map(static fn (array $one): int => $one['fresh'] + $one['changed'] + $one['same'] + $one['older'], $came)));
        $in = static fn (string $table) => DB::table($table);
        self::assertSame([120, 240, 120], [$in('fabric_orders')->count(), $in('fabric_records')->count(), $in('fabric_order_lines')->count()]);
        self::assertSame(120, $in('fabric_records')->where('is_last', true)->count());
        self::assertSame(['shipped'], $in('fabric_orders')->distinct()->pluck('state')->all());
        self::assertSame('1500.000000', $in('fabric_orders')->sum('total'));
    }

    /** @return array<string, mixed> */
    public static function work(string $company, string $source, string $mode, string $state, string $seen, string $way): array
    {
        app()->register(FactsProvider::class);
        $rows = array_map(static fn (int $nth): Row => new Row((string) $nth, CarbonImmutable::parse($seen), ['placed_at' => '2026-03-02T09:00:00Z', 'state' => $state, 'currency' => 'KWD', 'total' => '12.5'],
            ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 1]]]), range(1, 120));
        $taken = ['fresh' => 0, 'changed' => 0, 'same' => 0, 'older' => 0, 'refused' => []];

        foreach (array_chunk($way === 'up' ? $rows : array_reverse($rows), 20) as $page) {
            $one = app(TakesFactsIn::class)->take(new SourceScope((int) $company, (int) $source, 1, 'invented', 'KWD'), 'orders', $page, new Taking($mode, 'invented', 1));

            foreach (['fresh', 'changed', 'same', 'older'] as $what) {
                $taken[$what] += $one->{$what};
            }

            $taken['refused'] = [...$taken['refused'], ...$one->refused];
        }

        return $taken;
    }
}
