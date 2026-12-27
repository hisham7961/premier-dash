<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use App\Models\FabricReturn;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/**
 * A shop goes on selling while its list is read page by page. What changes then moves to another place in the list, and
 * everything that stood behind it moves with it. Each shop here sorts, counts and cuts its pages as it says it does.
 */
final class WhileThePagesAreTurnedTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> what stands in the shop, by its number */
    private array $shop = [];

    /** @var array<int, Closure(): void> what happens after so many questions */
    private array $after = [];

    private int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings();
        $this->openTheWire(clockGoesOn: true);
    }

    #[Test]
    public function every_order_comes_in_while_another_one_changes(): void
    {
        $stream = $this->aStoreWith(120, static fn (int $n): CarbonImmutable => CarbonImmutable::parse('2026-12-20 08:00:00')->addMinutes($n));
        $this->after[1] = fn () => $this->changed(7);
        $this->after[2] = fn () => $this->changed(60);

        $run = $this->carry($this->asks($stream));
        self::assertSame('whole', $run->state);
        self::assertSame(range(1, 120), $this->orders());
    }

    /** Each slice is taken up by another worker from what was written down. */
    #[Test]
    public function every_order_comes_in_where_the_reading_was_put_down_after_each_page(): void
    {
        config(['premier.connect.slice_pages' => 1]);
        $stream = $this->aStoreWith(120, static fn (int $n): CarbonImmutable => CarbonImmutable::parse('2026-12-20 08:00:00')->addMinutes($n));
        $this->after[1] = fn () => $this->changed(7);

        $run = $this->asks($stream);

        for ($slice = 0; $slice < 9 && ! in_array($run->state, ['whole', 'partial', 'failed'], true); $slice++) {
            $run = $this->carry($run);
        }

        self::assertSame('whole', $run->state);
        self::assertGreaterThan(2, $run->slices);
        self::assertSame(range(1, 120), $this->orders());
    }

    #[Test]
    public function more_orders_than_a_page_holds_may_have_changed_in_the_same_second(): void
    {
        $stream = $this->aStoreWith(130, static fn (int $n): CarbonImmutable => CarbonImmutable::parse($n <= 10 ? '2026-12-20 08:00:00' : '2026-12-20 09:00:00'));
        self::assertSame('whole', $this->carry($this->asks($stream))->state);
        self::assertSame(range(1, 130), $this->orders());
    }

    #[Test]
    public function a_comparison_takes_no_order_for_gone_because_another_one_changed(): void
    {
        $stream = $this->aStoreWith(120, static fn (int $n): CarbonImmutable => CarbonImmutable::parse('2026-12-20 08:00:00')->addMinutes($n));
        $this->carry($this->asks($stream));
        $this->travel(2)->hours();
        unset($this->shop[90]);
        $this->asked = 0;
        $this->after[1] = fn () => $this->changed(8);

        $run = $this->carry($this->asks($this->now($stream), Taking::RECONCILE));
        self::assertSame(['whole', 1], [$run->state, $run->rows_gone], 'only what the store has no more');
        self::assertSame(array_values(array_diff(range(1, 120), [90])), $this->orders());
    }

    /** Trendyol is asked up to a moment. What changes after it stands behind the end of every page. */
    #[Test]
    public function a_comparison_that_has_an_end_also_asks_for_what_changed_since(): void
    {
        $told = $this->fixture('trendyol', 'orders-1')['content'][0];

        foreach (range(1, 250) as $n) {
            $this->shop[$n] = ['shipmentPackageId' => $n, 'lastModifiedDate' => CarbonImmutable::parse('2026-12-20 08:00:00')->addMinutes($n)->getTimestampMs()] + $told;
        }

        $stream = $this->reads('trendyol', '123456', 'TRY', 'orders', fn (Request $request): array => $this->ofTrendyol($request, 'lastModifiedDate'));
        self::assertSame('whole', $this->carry($this->asks($stream))->state);
        self::assertSame(range(1, 250), $this->orders());

        $this->travel(2)->hours();
        $this->asked = 0;
        $this->after[1] = function (): void {
            $this->travel(1)->minutes();
            $this->shop[240]['lastModifiedDate'] = now()->getTimestampMs();
        };
        $run = $this->carry($this->asks($this->now($stream), Taking::RECONCILE, new Span(CarbonImmutable::parse('2026-12-18', 'UTC'), CarbonImmutable::parse('2026-12-23', 'UTC'))));
        self::assertSame(['whole', 0], [$run->state, $run->rows_gone]);
        self::assertSame(range(1, 250), $this->orders());
    }

    /** Nobody says in which order the returns of Trendyol stand. That there are fewer of them than before is told. */
    #[Test]
    public function a_list_that_became_shorter_while_it_was_read_is_read_again(): void
    {
        $told = $this->fixture('trendyol', 'returns-1')['content'][0];

        foreach (range(1, 250) as $n) {
            $this->shop[$n] = ['claimId' => "c-{$n}", 'lastModifiedDate' => CarbonImmutable::parse('2026-12-20 08:00:00')->addMinutes($n)->getTimestampMs()] + $told;
        }

        $this->after[1] = function (): void {
            $this->travel(1)->minutes();
            $this->shop[5]['lastModifiedDate'] = now()->getTimestampMs();
        };
        $stream = $this->reads('trendyol', '123456', 'TRY', 'returns', fn (Request $request): array => $this->ofTrendyol($request, 'claimId'));
        self::assertSame('whole', $this->carry($this->asks($stream))->state);
        self::assertSame(250, FabricReturn::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_manifest_says_how_it_is_seen_that_a_list_moves(): void
    {
        $told = require resource_path('connect/woocommerce.php');
        unset($told['datasets']['orders']['pages']['sorted_by']);
        self::assertSame([['at' => 'datasets.orders.pages.sorted_by', 'why' => 'moves_unseen']], ManifestCheck::problems($told));

        $told['datasets']['orders']['pages']['sorted_by'] = ['date_modified_gmt', 'money'];
        self::assertSame(['datasets.orders.pages.sorted_by'], array_column(ManifestCheck::problems($told), 'at'));
    }

    /** @param  Closure(int): CarbonImmutable  $changed */
    private function aStoreWith(int $orders, Closure $changed): ConnectStream
    {
        $told = $this->fixture('woocommerce', 'orders-1')[1];

        foreach (range(1, $orders) as $n) {
            $this->shop[$n] = ['id' => $n, 'number' => (string) $n, 'date_modified_gmt' => $changed($n)->format('Y-m-d\TH:i:s'), 'line_items' => array_map(static fn (array $line): array => ['id' => $n * 100] + $line, $told['line_items'])] + $told;
        }

        return $this->reads('woocommerce', 'store-1', 'EGP', 'orders', function (Request $request): array {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $rows = array_filter($this->shop, static fn (array $one): bool => $one['date_modified_gmt'] > $q['modified_after']);
            usort($rows, static fn (array $a, array $b): int => [$a['date_modified_gmt'], $a['id']] <=> [$b['date_modified_gmt'], $b['id']]);

            return array_slice($rows, ((int) $q['page'] - 1) * (int) $q['per_page'], (int) $q['per_page']);
        });
    }

    /** @return array<string, mixed> */
    private function ofTrendyol(Request $request, string $order): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
        $rows = array_filter($this->shop, static fn (array $one): bool => $one['lastModifiedDate'] >= (int) $q['startDate'] && $one['lastModifiedDate'] <= (int) $q['endDate']);
        usort($rows, static fn (array $a, array $b): int => strnatcmp((string) $a[$order], (string) $b[$order]));

        return ['totalElements' => count($rows), 'totalPages' => (int) ceil(count($rows) / (int) $q['size']), 'page' => (int) $q['page'], 'size' => (int) $q['size'], 'content' => array_slice($rows, (int) $q['page'] * (int) $q['size'], (int) $q['size'])];
    }

    /** @param  Closure(Request): array<array-key, mixed>  $answers */
    private function reads(string $provider, string $key, string $currency, string $dataset, Closure $answers): ConnectStream
    {
        $manifest = Manifest::of(require resource_path("connect/{$provider}.php"));
        /** @var ConnectSource $source */
        $source = $this->connected($manifest, $this->ours, key: $key, currency: $currency)[1];
        $this->provider($manifest, [$dataset => [function (Request $request) use ($answers) {
            $answer = $answers($request);
            ($this->after[++$this->asked] ?? static fn () => null)();

            return Http::response($answer);
        }]]);
        $this->reading = $dataset;

        return ConnectStream::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subDays(5), 'next_at' => now()->addHour()])->refresh();
    }

    private function asks(ConnectStream $stream, string $mode = Taking::INCREMENTAL, ?Span $days = null): ConnectRun
    {
        $days ??= $mode === Taking::RECONCILE ? new Span(CarbonImmutable::parse('2026-11-20', 'UTC'), CarbonImmutable::parse('2026-12-23', 'UTC')) : null;

        return app(RunDesk::class)->ask($stream, $mode, $days, $mode === Taking::INCREMENTAL ? null : $this->insider);
    }

    private function changed(int $order): void
    {
        $this->shop[$order]['date_modified_gmt'] = now()->format('Y-m-d\TH:i:s');
    }

    /** @return list<int> */
    private function orders(): array
    {
        return FabricOrder::query()->withoutLegalEntityScope()->whereNull('gone_at')->pluck('key')->map(static fn (string $key): int => (int) $key)->sort()->values()->all();
    }

    /** @return array<array-key, mixed> */
    private function fixture(string $provider, string $file): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/connect/{$provider}/{$file}.json")), true);
    }
}
