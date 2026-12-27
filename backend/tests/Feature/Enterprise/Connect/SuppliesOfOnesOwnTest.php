<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** Delivery, warehouse and supplier systems of one's own: the page that is handed to whoever looks after them is what is read. */
final class SuppliesOfOnesOwnTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private const SHOWN = ['own_logistics' => ['probe', 'parcels-1', 'payouts-1'], 'own_warehouse' => ['probe', 'stock-1', 'freights-1'], 'supplier_portal' => ['probe', 'supplies-1']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-23 12:00:00'));
        $this->openTheEnterprise();
        $this->openTheWire();
    }

    #[Test]
    public function the_page_shows_the_answers_that_are_read_and_no_others(): void
    {
        preg_match_all('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('../docs/v7/data/OWN_SUPPLY.md')), $shown);
        $files = [];

        foreach (self::SHOWN as $key => $names) {
            foreach ($names as $name) {
                $files[] = trim((string) file_get_contents(base_path("tests/Fixtures/connect/{$key}/{$name}.json")));
            }
        }

        self::assertSame($files, $shown[1]);
    }

    /** What the builder writes is stored as JSON. The examples lose nothing on that way. */
    #[Test]
    public function each_example_is_data_and_nothing_but_data(): void
    {
        foreach (array_keys(self::SHOWN) as $key) {
            $told = require resource_path("connect/{$key}.php");
            $written = json_decode((string) json_encode($told), true);
            self::assertSame($told, $written, $key);
            self::assertSame([], ManifestCheck::problems($written), $key);
        }
    }

    #[Test]
    public function what_lay_in_store_yesterday_stays_beside_what_lies_there_today(): void
    {
        $manifest = Manifest::of(require resource_path('connect/own_warehouse.php'));
        [, $source] = $this->connected($manifest, $this->ours, key: 'main');
        $lines = static fn (string $onHand): array => ['stock' => [['id' => '71', 'place' => 'A', 'place_kind' => 'own', 'sku' => 'ABC', 'on_hand' => $onHand]], 'more' => false];

        foreach (['40', '31'] as $onHand) {
            $this->provider($manifest, ['stock' => [Http::response($lines($onHand))]]);
            $read = $this->readOut($source, 'stock');
            self::assertNull($read['refused']);
            self::assertSame([], $this->takeIn($source, 'stock', $read['pages'][0]->rows)->refused);
            $this->travel(1)->days();
        }

        self::assertSame([['2026-12-23', '40.0000'], ['2026-12-24', '31.0000']], DB::table('fabric_stock')->where('connect_source_id', $source->id)->orderBy('on_day')->get()->map(static fn (object $one): array => [substr($one->on_day, 0, 10), $one->on_hand])->all());
    }

    /** Collected, handed over and less than collected are three things: each keeps its own place. */
    #[Test]
    public function the_cash_of_a_parcel_and_the_settlement_it_came_in_meet_by_their_numbers(): void
    {
        $manifest = Manifest::of(require resource_path('connect/own_logistics.php'));
        [, $source] = $this->connected($manifest, $this->ours, key: 'own-drivers');

        foreach (['parcels', 'payouts'] as $dataset) {
            $this->provider($manifest);

            foreach ($this->readOut($source, $dataset)['pages'] as $page) {
                self::assertSame([], $this->takeIn($source, $dataset, $page->rows)->refused);
            }
        }

        $parcel = DB::table('fabric_parcels')->where('legal_entity_id', $this->ours->id)->where('key', 'P-1001')->first();
        $line = DB::table('fabric_payout_items')->where('legal_entity_id', $this->ours->id)->where('for_key', 'P-1001')->first();
        self::assertSame(['12.250000', 'KWD', 'S-77'], [$parcel->cod_amount, $parcel->cod_currency, $parcel->cod_payout_key]);
        self::assertSame(['12.250000', '0.250000', '12.000000', 'KWD'], [$line->amount, $line->fee, $line->net, $line->currency]);
        // The parcel to Riyadh is paid for in one currency and collected in the same, and neither is that of the source.
        self::assertSame(['SAR', 'SAR', null], array_values((array) DB::table('fabric_parcels')->where('key', 'P-1003')->first(['currency', 'cod_currency', 'cod_collected_at'])));
        self::assertSame(0, DB::table('fabric_parcels')->where('legal_entity_id', $this->ownBooks->id)->count());
    }
}
