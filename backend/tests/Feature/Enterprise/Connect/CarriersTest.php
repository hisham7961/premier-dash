<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Adapters\Shapes\Parcels;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Contracts\WhichNumbers;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Reading\NumbersOfParcels;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** Carriers tell of a parcel only to whoever names it: which numbers they are asked about, and what is made of each one's words. */
final class CarriersTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheReadings();
        // Who waits for a turn has waited: DHL allows a question every five seconds.
        Sleep::fake(syncWithCarbon: true);
    }

    #[Test]
    public function a_carrier_is_asked_only_about_his_own_parcels_that_are_open_or_only_just_over(): void
    {
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);
        $theirs = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks, key: 'store-9');
        $carrier = $this->giveSource($this->accountOf($this->ours, 'invented_carrier'), $this->ours, 'carrier', 'carrier-1');
        $this->parcel($shop, 'A1000001', carrier: 'FastOnes');
        $this->parcel($shop, 'A1000002', carrier: 'slowones');
        $this->parcel($shop, 'A1000003', carrier: 'fastones', state: 'delivered', delivered: '2026-12-21T09:00:00Z');
        $this->parcel($shop, 'A1000004', carrier: 'fastones', state: 'delivered', delivered: '2026-12-19T09:00:00Z');
        $this->parcel($shop, 'A1000005', carrier: 'fastones', made: '2026-08-01T09:00:00Z');
        $this->parcel($shop, 'A1000006');
        $this->parcel($shop, '96500000000', carrier: 'fastones');
        $this->parcel($carrier, 'A1000007', carrier: 'whoever');
        // The shop knows that it left, the carrier that it came: a week ago.
        $this->parcel($shop, 'A1000008', carrier: 'fastones');
        $this->parcel($carrier, 'A1000008', carrier: 'fastones', state: 'delivered', delivered: '2026-12-16T09:00:00Z');
        $this->parcel($theirs, 'A2000001', carrier: 'fastones');
        $ask = fn (WhichNumbers $which, ?string $after = null, int $most = 50): array => app(NumbersOfParcels::class)->toAsk($carrier, $which, $after, $most);

        $named = new WhichNumbers(['fastones'], '^A[0-9]{7}$', false, 90);
        self::assertSame(['A1000001', 'A1000003', 'A1000007'], $ask($named));
        self::assertSame(['A1000001', 'A1000003'], $ask($named, null, 2));
        self::assertSame(['A1000007'], $ask($named, 'A1000003'));
        // Numbers of this form are given out by nobody else, so one without a name is his. One with another name is not.
        self::assertSame(['A1000001', 'A1000003', 'A1000006', 'A1000007'], $ask(new WhichNumbers(['fastones'], '^A[0-9]{7}$', true, 90)));
        self::assertSame(['96500000000'], $ask(new WhichNumbers(['fastones'], null, false, 90), null, 1));
        self::assertTrue(app(NumbersOfParcels::class)->hasAny($carrier, $named));
        self::assertFalse(app(NumbersOfParcels::class)->hasAny($shop, new WhichNumbers(['nobody'], '^B$', false, 90)));
    }

    #[Test]
    public function the_number_an_order_names_is_taken_only_where_its_form_says_whose_it_is(): void
    {
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);
        $order = static fn (string $key, ?string $parcel): array => ['key' => $key, 'number' => $key, 'placed_at' => '2026-12-20T09:00:00Z', 'state' => 'shipped', 'payment_state' => 'paid', 'currency' => 'KWD', 'total' => '10.500', 'refs' => array_filter(['parcel' => $parcel])];
        self::assertSame([], $this->takeIn($shop, 'orders', [$order('1', 'A3000001'), $order('2', '000111222333'), $order('3', null)])->refused);
        $carrier = $this->giveSource($this->accountOf($this->ours, 'invented_carrier'), $this->ours, 'carrier', 'carrier-1');

        self::assertSame(['A3000001'], app(NumbersOfParcels::class)->toAsk($carrier, new WhichNumbers(['fastones'], '^A[0-9]{7}$', true, 90), null, 9));
        self::assertSame([], app(NumbersOfParcels::class)->toAsk($carrier, new WhichNumbers(['fastones'], '^A[0-9]{7}$', false, 90), null, 9));
    }

    #[Test]
    public function without_a_number_nobody_is_asked_and_the_reading_says_why(): void
    {
        $manifest = self::manifest('fedex');
        [, $source] = $this->connected($manifest, $this->ours);
        $this->provider($manifest);
        $run = $this->readNow($source);

        self::assertSame([], $this->sent);
        self::assertStringContainsString('answers only about a parcel somebody names', InWords::why($run->why, $run->detail)['en'] ?? '');
        self::assertSame([ConnectRun::FAILED, Refused::NOT_ASKED, 'no_numbers_yet', 0], [$run->state, $run->why, $run->detail, $run->rows_seen]);
    }

    #[Test]
    public function many_go_into_one_question_and_what_is_not_there_is_counted_and_told(): void
    {
        $manifest = self::manifest('fedex');
        [, $source] = $this->connected($manifest, $this->ours);
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);

        foreach (range(101, 132) as $nth) {
            $this->parcel($shop, "000000000{$nth}", carrier: 'FedEx');
        }

        $this->provider($manifest);
        $run = $this->readNow($source);
        $asked = array_map(static fn ($request): array => array_map(static fn (array $one): string => $one['trackingNumberInfo']['trackingNumber'], $request->data()['trackingInfo']), array_values(array_filter($this->sent, static fn ($request): bool => str_contains($request->url(), '/track/'))));

        self::assertSame([30, 2], array_map(count(...), $asked));
        self::assertSame(['000000000101', '000000000131'], [$asked[0][0], $asked[1][0]]);
        // Two of the first answer are taken. The second answer tells only of parcels nobody asked about there.
        self::assertSame([ConnectRun::WHOLE, 'numbers_not_there', 30], [$run->state, $run->why ?? $run->detail, $run->told['not_there'] ?? null]);
        self::assertSame(2, \DB::table('fabric_parcels')->where('connect_source_id', $source->id)->count());
        self::assertSame(2, $run->rows_refused);
    }

    #[Test]
    public function an_answer_about_another_parcel_or_about_two_is_laid_aside(): void
    {
        $manifest = self::manifest('dhl');
        [, $source] = $this->connected($manifest, $this->ours);
        $this->theseNumbers([['0000000101'], ['0000000102'], ['0000000103']]);
        $told = (array) json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/dhl/parcels-1.json')), true);
        $twice = ['shipments' => [['id' => '0000000102'] + $told['shipments'][0], ['id' => '0000000102', 'service' => 'freight'] + $told['shipments'][0]]];
        $this->provider($manifest, ['parcels' => [Http::response(['shipments' => [['id' => '9999999999'] + $told['shipments'][0]]]), Http::response($twice), Http::response(['title' => 'No result found'], 404)]]);
        $read = $this->readOut($source, 'parcels');

        self::assertNull($read['refused']);
        self::assertSame([[], [], []], array_map(static fn ($page): array => $page->rows, $read['pages']));
        self::assertSame(['another_number', 'number_twice'], array_column(array_merge(...array_map(static fn ($page): array => $page->refused, $read['pages'])), 'why'));
        self::assertSame([1, 0, 1], array_map(static fn ($page): int => $page->notThere, $read['pages']));
    }

    #[Test]
    public function a_reading_that_stopped_goes_on_after_the_last_number_it_asked_about(): void
    {
        $manifest = self::manifest('ups');
        [, $source] = $this->connected($manifest, $this->ours);
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);

        foreach (['101', '102', '103'] as $nth) {
            $this->parcel($shop, "1Z0000000000000{$nth}");
        }

        $this->provider($manifest);
        $read = $this->readOut($source, 'parcels', new Wanted('incremental', since: now()->subDay()->toImmutable(), mostRows: 1));
        self::assertSame(['number' => '1Z0000000000000101'], array_last($read['pages'])->cursor);
        $this->provider($manifest);
        $this->readOut($source, 'parcels', new Wanted('incremental', since: now()->subDay()->toImmutable(), cursor: ['number' => '1Z0000000000000101']));
        self::assertSame(['/api/track/v1/details/1Z0000000000000102', '/api/track/v1/details/1Z0000000000000103'], array_values(array_filter(array_map(static fn ($request): string => (string) parse_url($request->url(), PHP_URL_PATH), $this->sent), static fn (string $path): bool => str_contains($path, '/track/'))));
        self::assertNotSame($this->sent[0]->header('transId'), $this->sent[1]->header('transId'), 'each question has a number of its own');
    }

    #[Test]
    public function a_moment_without_a_zone_is_read_by_the_one_clock_of_its_country_or_not_at_all(): void
    {
        self::assertSame('2026-12-20T13:42:00+03:00', Parcels::moment('2026-12-20T13:42:00', 'KW'));
        self::assertSame('2026-07-20T13:42:00+02:00', Parcels::moment('2026-07-20T13:42:00', 'DE'));
        self::assertSame('2026-12-20T13:42:00+08:00', Parcels::moment('2026-12-20T13:42:00', 'CN'));
        self::assertSame('2026-12-20T13:42:00Z', Parcels::moment('2026-12-20T13:42:00Z', 'US'));
        self::assertNull(Parcels::moment('2026-12-20T13:42:00', 'US'));
        self::assertNull(Parcels::moment('2026-12-20T13:42:00'));
        self::assertNull(Parcels::moment('2026-12-20', 'KW'));
        self::assertSame([1134, 1250, 900, null, null], [Parcels::grams('2.5', 'LB'), Parcels::grams('1.25', 'kg'), Parcels::grams('900', 'g'), Parcels::grams('0', 'KG'), Parcels::grams('3', 'stone')]);
    }

    /** Handed over at the sender is not delivered, and nobody but the parcel is told of: no name and no number of a person comes in. */
    #[Test]
    public function nothing_of_a_person_comes_out_of_a_carrier(): void
    {
        foreach (['fedex', 'dhl', 'ups', 'logestechs'] as $key) {
            $said = strtolower((string) json_encode(self::manifest($key)->datasets['parcels']->map ?? []).json_encode((require resource_path("connect/{$key}.php"))['datasets']));

            foreach (['receivedby', 'signedby', 'proofofdelivery', 'phone', 'street', 'postal', 'changedby', 'contact.', 'person:'] as $word) {
                self::assertStringNotContainsString($word, $said, "{$key}: {$word}");
            }
        }
    }

    /** @param  array<string, mixed>  $changes */
    #[Test]
    #[DataProvider('faults')]
    public function what_would_ask_wrongly_about_numbers_is_no_manifest(array $changes, string $at, string $why): void
    {
        $told = require resource_path('connect/fedex.php');

        foreach ($changes as $place => $value) {
            $value === null ? \Arr::forget($told, $place) : \Arr::set($told, $place, $value);
        }

        self::assertContains(['at' => "datasets.parcels.{$at}", 'why' => $why], ManifestCheck::problems($told));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function faults(): array
    {
        $by = 'datasets.parcels.by';

        return [
            'nobody named' => [["{$by}.carriers" => []], 'by.carriers', 'missing'],
            'a name nobody writes like that' => [["{$by}.carriers" => ['FedEx']], 'by.carriers', 'missing'],
            'a form that is open' => [["{$by}.like" => '/[0-9]+/'], 'by.like', 'not_a_pattern'],
            'a proof without a form' => [["{$by}.like" => null, "{$by}.proves" => true], 'by.like', 'not_a_pattern'],
            'many, and written for one' => [['datasets.parcels.ask.body.trackingInfo' => ['trackingNumber' => '{key}']], 'by.at_once', 'numbers_not_asked'],
            'one, and written for many' => [["{$by}.at_once" => 1], 'by.at_once', 'numbers_not_asked'],
            'pages of numbers' => [['datasets.parcels.pages' => ['kind' => 'link']], 'by.kind', 'numbers_not_asked'],
            'for each of nothing' => [[$by => ['kind' => 'none']], 'ask.body', 'numbers_without_numbers'],
        ];
    }

    private static function manifest(string $key): Manifest
    {
        return Manifest::of(require resource_path("connect/{$key}.php"));
    }

    private function readNow(ConnectSource $source): ConnectRun
    {
        $stream = ConnectStream::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => 'parcels', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()])->refresh();
        $this->reading = 'parcels';

        return $this->carry(app(RunDesk::class)->ask($stream, Taking::INCREMENTAL));
    }

    private function parcel(ConnectSource $source, string $number, ?string $carrier = null, string $state = 'in_transit', string $made = '2026-12-15T09:00:00Z', ?string $delivered = null): void
    {
        $told = array_filter(['key' => $number, 'carrier' => $carrier, 'direction' => 'out', 'state' => $state, 'made_at' => $made, 'delivered_at' => $delivered], static fn (mixed $one): bool => $one !== null);
        self::assertSame([], $this->takeIn($source, 'parcels', [$told])->refused);
    }
}
