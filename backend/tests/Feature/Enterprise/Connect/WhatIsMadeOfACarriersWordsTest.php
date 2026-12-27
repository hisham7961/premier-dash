<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Adapters\Shapes\FedEx;
use App\Domain\Connect\Adapters\Shapes\LogesTechs;
use App\Domain\Connect\Adapters\Shapes\Parcels;
use App\Domain\Connect\Adapters\Shapes\Ups;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** What a carrier says is believed only as far as it goes: which state, which try, whose parcel, and whether he answered at all. */
final class WhatIsMadeOfACarriersWordsTest extends TestCase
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
        Sleep::fake(syncWithCarbon: true);
    }

    #[Test]
    public function a_weight_or_a_day_nobody_can_read_is_not_known_and_the_parcel_and_those_behind_it_are_taken(): void
    {
        self::assertSame([1134, null, null, null, null, null], array_map(static fn (mixed $weight): ?int => Parcels::grams($weight, 'LBS'), [' 2.50', str_repeat('9', 20), '9999999', '2.5e3', '-1', ['2']]));

        foreach (['2026-13-20T10:00:00Z', '2026-02-30T10:00:00Z', '2026-12-20T25:00:00Z', '2026-12-20T10:00:61Z', '2026-12-20T10:00:00+99:99'] as $never) {
            self::assertNull(Parcels::moment($never));
        }

        self::assertNull(Parcels::moment('2026-02-30T10:00:00', 'KW'));

        $manifest = self::manifest('ups');
        [, $source] = $this->connected($manifest, $this->ours);
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);
        $told = self::fixture('ups/parcels-1');

        foreach (['101', '102', '103'] as $nth) {
            $this->parcel($shop, "1Z0000000000000{$nth}", 'ups');
        }

        $this->provider($manifest, ['parcels' => [static function (Request $request) use ($told) {
            $package = &$told['trackResponse']['shipment'][0]['package'][0];
            $package['trackingNumber'] = basename((string) parse_url($request->url(), PHP_URL_PATH));

            if (str_ends_with($package['trackingNumber'], '101')) {
                $package['weight']['weight'] = '99999999999999999999';
                $package['activity'][0]['gmtDate'] = '20261320';
            }

            return Http::response($told);
        }]]);
        $run = $this->read($source);

        self::assertSame([ConnectRun::WHOLE, 3, 0, null], [$run->state, $run->rows_seen, $run->rows_refused, $run->told['not_there'] ?? null]);
        // UPS says by itself that it was handed over, so that is known, and the hour of it is not.
        self::assertEquals([['delivered', null, null], ['delivered', '2026-12-20 10:42:00+00', 1250], ['delivered', '2026-12-20 10:42:00+00', 1250]], $this->parcels($source, 'state', 'delivered_at', 'weight_grams'));
    }

    #[Test]
    public function an_answer_no_shape_was_made_for_is_laid_aside_under_the_number_that_was_asked_for(): void
    {
        $manifest = self::manifest('ups');
        [, $source] = $this->connected($manifest, $this->ours);
        $this->theseNumbers([['1Z0000000000000101']]);
        $told = self::fixture('ups/parcels-1');
        $told['trackResponse']['shipment'][0]['package'] = [['trackingNumber' => '1Z0000000000000101', 'activity' => ['no thing']]];
        $this->provider($manifest, ['parcels' => [Http::response($told)]]);
        $page = $this->readOut($source, 'parcels')['pages'][0];

        self::assertSame([[], ['1Z0000000000000101'], 0], [$page->rows, array_column($page->refused, 'key'), $page->notThere]);
    }

    #[Test]
    public function without_a_moment_for_the_last_word_the_state_is_unknown_and_not_an_older_one(): void
    {
        $its = self::logestechs(['OUT_FOR_DELIVERY', '2026-12-20T08:00:00Z'], ['DELIVERED_TO_RECIPIENT', '2026-13-20T10:00:00Z']);
        self::assertSame(['unknown', null], [$its['state'], $its['@delivered']]);
    }

    #[Test]
    public function a_key_that_is_turned_down_for_everything_ends_the_reading_as_not_allowed(): void
    {
        [$run, $account] = $this->withLogesTechs(['PS0001', 'PS0002'], ['parcels' => [Http::response(['message' => 'no'], 403)], 'probe' => [Http::response(['message' => 'no'], 403)]]);
        self::assertSame([ConnectRun::FAILED, Refused::NOT_ALLOWED, null], [$run->state, $run->why, $run->told['not_there'] ?? null]);
        self::assertSame([Refused::NOT_ALLOWED, null], array_values((array) DB::table('connect_accounts')->where('id', $account)->first(['failing_why', 'answered_at'])));

        // The harmless question is open to it and not one of the parcels: that is no reading either.
        [$run] = $this->withLogesTechs(['PS0011', 'PS0012', 'PS0013', 'PS0014', 'PS0015', 'PS0016', 'PS0017'], ['parcels' => [Http::response(['message' => 'no'], 403)]], 'second');
        self::assertSame([ConnectRun::FAILED, Refused::NOT_ALLOWED, 5], [$run->state, $run->why, count($this->sent)]);
    }

    #[Test]
    public function one_parcel_that_may_not_be_asked_about_is_laid_aside_while_the_others_are_read(): void
    {
        $good = Http::response([['createdDate' => '2026-12-20T10:00:00.000Z', 'packageTrackingStatus' => 'IN_HUB']]);
        [$run, , $source] = $this->withLogesTechs(['PS0001', 'PS0002', 'PS0003'], ['parcels' => [Http::response(['message' => 'no'], 403), $good, Http::response(['message' => 'Record Not Found'], 404)]]);

        self::assertSame([ConnectRun::WHOLE, 'numbers_not_there', 1, 1], [$run->state, $run->why, $run->told['not_there'] ?? null, $run->rows_refused]);
        self::assertSame([['PS0002', 'in_transit', 'invented-express']], $this->parcels($source, 'key', 'state', 'carrier'));
        self::assertSame(['PS0001', Refused::NOT_ALLOWED], array_values((array) DB::table('connect_refused')->where('connect_source_id', $source->id)->first(['key', 'why'])));
    }

    #[Test]
    public function two_houses_on_the_same_system_are_asked_each_about_its_own_parcels(): void
    {
        $manifest = self::manifest('logestechs');
        [, $alpha] = $this->connected($manifest, $this->ours, ['carrier' => 'Alpha-Express'], key: 'alpha');
        [, $beta] = $this->connected($manifest, $this->ours, ['carrier' => 'beta-express'], key: 'beta');
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);
        $this->parcel($shop, 'PS0001', 'alpha-express');
        $this->provider($manifest, ['parcels' => [Http::response([['createdDate' => '2026-12-20T10:00:00.000Z', 'packageTrackingStatus' => 'IN_HUB']])]]);
        self::assertSame(ConnectRun::WHOLE, $this->read($alpha)->state);
        self::assertSame([['PS0001', 'alpha-express']], $this->parcels($alpha, 'key', 'carrier'));

        $this->provider($manifest);
        self::assertSame('no_numbers_yet', $this->read($beta)->detail);
        self::assertSame([], $this->sent);
    }

    #[Test]
    public function what_one_account_at_a_carrier_was_told_is_no_reason_to_ask_a_second_one(): void
    {
        $manifest = self::manifest('fedex');
        [, $one] = $this->connected($manifest, $this->ours, ['name' => 'one'], key: 'one');
        [, $other] = $this->connected($manifest, $this->ours, ['name' => 'other'], key: 'other');
        $this->parcel($one, '000000000101', 'fedex');
        $this->provider($manifest);
        self::assertSame('no_numbers_yet', $this->read($other)->detail);

        // The shop names the carrier and not the account, so both may be asked. That it ended one of them knows for both.
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours);
        $this->parcel($shop, '000000000101', 'fedex');
        $this->parcel($shop, '000000000102', 'fedex');
        $this->parcel($one, '000000000102', 'fedex', 'delivered', '2026-12-10T09:00:00Z');
        $this->travel(2)->hours();
        $this->read($other);
        $asked = array_values(array_filter($this->sent, static fn (Request $request): bool => str_contains($request->url(), '/track/')));
        self::assertSame([['000000000101']], array_map(static fn (Request $request): array => data_get($request->data(), 'trackingInfo.*.trackingNumberInfo.trackingNumber'), $asked));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $told
     * @param  array{0: string, 1: ?string, 2: ?string, 3: ?int}  $is  state, handed over, closed, tries
     */
    #[Test]
    #[DataProvider('courses')]
    public function what_became_of_a_parcel_follows_from_its_whole_course(array $told, array $is): void
    {
        $its = self::logestechs(...$told);
        self::assertSame($is, [$its['state'], $its['@delivered'], $its['@closed'], $its['@tries']]);
    }

    /** @return array<string, array{0: list<array{0: string, 1: string}>, 1: array{0: string, 1: ?string, 2: ?string, 3: ?int}}> */
    public static function courses(): array
    {
        $day = static fn (int $day, int $hour = 10): string => sprintf('2026-12-%02dT%02d:00:00Z', $day, $hour);

        return [
            'back at the sender, and the books closed' => [[['FAILED', $day(18)], ['DELIVERED_TO_SENDER', $day(20)], ['DELIVERED_AND_COMPLETED', $day(21)]], ['returned', null, $day(20), 1]],
            'returned to the sender, and completed' => [[['RETURNED_TO_SENDER', $day(20)], ['COMPLETED', $day(21)]], ['returned', null, $day(20), null]],
            'handed over, and completed' => [[['DELIVERED_TO_RECIPIENT', $day(20)], ['COMPLETED', $day(21)]], ['delivered', $day(20), $day(20), 1]],
            'handed over, told twice' => [[['DELIVERED', $day(20)], ['DELIVERED_AND_COMPLETED', $day(21)]], ['delivered', $day(20), $day(20), 1]],
            'completed, and nobody knows how' => [[['FAILED', $day(20)], ['COMPLETED', $day(21)]], ['unknown', null, null, 1]],
            'refused, sent out again and given to the receiver' => [[['RETURNED_BY_RECIPIENT', $day(18)], ['OUT_FOR_DELIVERY', $day(19)], ['DELIVERED_TO_RECIPIENT', $day(20)]], ['delivered', $day(20), $day(20), null]],
            'failed, refused, and given to the receiver at last' => [[['FAILED', $day(17)], ['RETURNED_BY_RECIPIENT', $day(18)], ['DELIVERED_TO_RECIPIENT', $day(20)]], ['delivered', $day(20), $day(20), 2]],
            'refused, and delivered to whom is not said' => [[['RETURNED_BY_RECIPIENT', $day(18)], ['DELIVERED', $day(20)]], ['returned', null, $day(20), null]],
            'one moment, the newest first' => [[['DELIVERED', $day(20)], ['OUT_FOR_DELIVERY', $day(20)], ['IN_HUB', $day(19)]], ['delivered', $day(20), $day(20), 1]],
            'one moment, the oldest first' => [[['IN_HUB', $day(19)], ['OUT_FOR_DELIVERY', $day(20)], ['DELIVERED', $day(20)]], ['delivered', $day(20), $day(20), 1]],
            'one moment, the newest first, and a failure' => [[['FAILED', $day(20)], ['OUT_FOR_DELIVERY', $day(20)], ['IN_HUB', $day(19)]], ['failed', null, null, 1]],
            'nothing but one moment' => [[['DELIVERED', $day(20)], ['OUT_FOR_DELIVERY', $day(20)]], ['delivered', $day(20), $day(20), 1]],
        ];
    }

    #[Test]
    public function ups_is_believed_where_it_stands_now_only_in_the_two_codes_that_are_known(): void
    {
        $of = static function (?string $now): array {
            $act = static fn (string $code, string $time): array => ['gmtDate' => '20261220', 'gmtTime' => $time, 'status' => ['code' => $code]];
            $its = (new Ups)->shape('parcels', ['trackingNumber' => '1Z', '@number' => '1Z', 'activity' => [$act('FS', '104200'), $act('OT', '104200')], 'currentStatus' => ['code' => $now]])[0];

            return [$its['@now'], $its['@delivered'], $its['@closed']];
        };

        self::assertSame(['FS', '2026-12-20T10:42:00Z', '2026-12-20T10:42:00Z'], $of(null));
        self::assertSame($of(null), $of('011'));
        self::assertSame('OT', $of('OT')[0]);
    }

    #[Test]
    public function fedex_tells_a_first_try_only_where_nothing_speaks_against_it(): void
    {
        $tries = static fn (string $told, string ...$events): ?int => (new FedEx)->shape('parcels', ['trackingNumber' => '1', 'trackResults' => [[
            'latestStatusDetail' => ['code' => array_last($events)], 'deliveryDetails' => ['deliveryAttempts' => $told],
            'scanEvents' => array_map(static fn (string $word, int $nth): array => ['eventType' => $word, 'date' => '2026-12-'.(18 + $nth).'T10:00:00+03:00'], $events, array_keys($events)),
        ]]])[0]['@tries'];

        self::assertSame([1, 2, null, 3, 1, null], [$tries('0', 'DL'), $tries('1', 'DE', 'DL'), $tries('1', 'DL'), $tries('3', 'DE'), $tries('no number', 'DL'), $tries('0', 'IT')]);
    }

    #[Test]
    public function an_error_beside_a_number_says_whether_the_carrier_does_not_know_it_or_did_not_answer(): void
    {
        $manifest = self::manifest('fedex');
        [, $source] = $this->connected($manifest, $this->ours);
        $this->theseNumbers([['000000000101', '000000000102', '000000000103', '000000000104', '000000000105']]);
        $beside = static fn (string $number, string $code): array => ['trackingNumber' => $number, 'trackResults' => [['error' => ['code' => $code, 'message' => 'invented']]]];
        $givenTwice = ['trackingNumber' => '000000000105', 'trackResults' => [['latestStatusDetail' => ['code' => 'IT']], ['latestStatusDetail' => ['code' => 'DL']]]];
        $answer = static fn (array ...$all) => Http::response(['output' => ['completeTrackResults' => $all]]);
        $this->provider($manifest, ['parcels' => [$answer($beside('000000000101', 'TRACKING.TRACKINGNUMBER.NOTFOUND'), $beside('000000000102', 'INTERNAL.SERVER.ERROR'), $beside('000000000103', 'TRACKING.DATA.NOTUNIQUE'), $beside('000000000104', 'TRACKING.TRACKINGNUMBER.INVALID'), $givenTwice)]]);
        $page = $this->readOut($source, 'parcels')['pages'][0];
        self::assertSame(['000000000102' => Refused::THEIR_FAULT, '000000000103' => 'number_twice', '000000000104' => 'not_answered', '000000000105' => 'number_twice'], array_column($page->refused, 'why', 'key'));
        self::assertSame(1, $page->notThere);

        $this->theseNumbers([['000000000101', '000000000102']]);
        $this->provider($manifest, ['parcels' => [$answer($beside('000000000101', 'INTERNAL.SERVER.ERROR'), $beside('000000000102', 'SERVICE.UNAVAILABLE.ERROR'))]]);
        $read = $this->readOut($source, 'parcels');
        self::assertSame([[], Refused::THEIR_FAULT], [$read['pages'], $read['refused']?->why]);
    }

    #[Test]
    public function one_parcel_asked_for_again_by_its_number_is_that_parcel_or_none(): void
    {
        $manifest = self::manifest('dhl');
        [, $source] = $this->connected($manifest, $this->ours);
        $told = self::fixture('dhl/parcels-1');
        $its = ['id' => '0000000101'] + $told['shipments'][0];
        $ask = function (array ...$shipments) use ($manifest, $source): array {
            // Both questions have one address at DHL.
            $this->provider($manifest, array_fill_keys(['parcels', 'parcels.one'], [Http::response(['shipments' => $shipments])]));
            $page = $this->readOut($source, 'parcels', new Wanted(Taking::BACKFILL, key: '0000000101'))['pages'][0];

            return [array_column($page->rows, 'key'), array_column($page->refused, 'why')];
        };

        self::assertSame([['0000000101'], []], $ask($its));
        self::assertSame([[], ['another_number']], $ask(['id' => '9999999999'] + $its));
        self::assertSame([[], ['number_twice']], $ask($its, ['service' => 'freight'] + $its));
    }

    #[Test]
    public function the_pages_of_one_count_of_the_stock_stand_under_the_day_it_began(): void
    {
        $this->travelTo('2026-12-23 20:59:55');
        $manifest = self::manifest('own_warehouse');
        [, $source] = $this->connected($manifest, $this->ours);
        $row = static fn (string $id): array => ['id' => $id, 'place' => 'A', 'place_kind' => 'own', 'sku' => $id, 'on_hand' => 5];
        $this->provider($manifest, ['stock' => [Http::response(['stock' => [$row('one')], 'more' => true, 'next' => 'one']), function () use ($row) {
            $this->travel(10)->seconds();

            return Http::response(['stock' => [$row('two')], 'more' => false, 'next' => null]);
        }]]);
        $run = $this->read($source, 'stock');

        self::assertSame(ConnectRun::WHOLE, $run->state);
        self::assertTrue(now()->greaterThan('2026-12-23 21:00:00'));
        self::assertSame(['2026-12-23|one', '2026-12-23|two'], DB::table('fabric_stock')->where('connect_source_id', $source->id)->orderBy('key')->pluck('key')->all());
    }

    /**
     * @param  array{0: string, 1: string}  ...$told
     * @return array<string, mixed>
     */
    private static function logestechs(array ...$told): array
    {
        $its = (new LogesTechs)->shape('parcels', ['@number' => 'PS0001', '@rows' => array_map(static fn (array $one): array => ['packageTrackingStatus' => $one[0], 'createdDate' => $one[1]], $told)])[0];

        return $its + ['state' => (require resource_path('connect/logestechs.php'))['datasets']['parcels']['map']['state']['one_of'][$its['@now']] ?? 'unknown'];
    }

    private static function manifest(string $key): Manifest
    {
        return Manifest::of(require resource_path("connect/{$key}.php"));
    }

    /** @return array<string, mixed> */
    private static function fixture(string $name): array
    {
        return (array) json_decode((string) file_get_contents(base_path("tests/Fixtures/connect/{$name}.json")), true);
    }

    /**
     * @param  list<string>  $numbers
     * @param  array<string, list<mixed>>  $answers
     * @return array{0: ConnectRun, 1: int, 2: ConnectSource}
     */
    private function withLogesTechs(array $numbers, array $answers, string $key = 'first'): array
    {
        $manifest = self::manifest('logestechs');
        [$account, $source] = $this->connected($manifest, $this->ours, ['carrier' => $key === 'first' ? 'invented-express' : $key], key: $key);
        $shop = $this->giveSource($this->accountOf($this->ours), $this->ours, key: "store-{$key}");

        foreach ($numbers as $number) {
            $this->parcel($shop, $number, $key === 'first' ? 'invented-express' : $key);
        }

        $this->provider($manifest, $answers);

        return [$this->read($source), (int) $account->id, $source];
    }

    private function read(ConnectSource $source, string $dataset = 'parcels'): ConnectRun
    {
        $stream = ConnectStream::query()->withoutLegalEntityScope()->firstOrCreate(['connect_source_id' => $source->id, 'dataset' => $dataset], ['legal_entity_id' => $source->legal_entity_id, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour()])->refresh();
        $this->reading = $dataset;

        return $this->carry(app(RunDesk::class)->ask($stream, Taking::INCREMENTAL));
    }

    /** @return list<list<mixed>> */
    private function parcels(ConnectSource $source, string ...$fields): array
    {
        return DB::table('fabric_parcels')->where('connect_source_id', $source->id)->orderBy('key')->get($fields)->map(static fn (object $one): array => array_values((array) $one))->all();
    }

    private function parcel(ConnectSource $source, string $number, string $carrier, string $state = 'in_transit', ?string $delivered = null): void
    {
        $told = ['key' => $number, 'carrier' => $carrier, 'direction' => 'out', 'state' => $state, 'made_at' => '2026-12-05T09:00:00Z', 'delivered_at' => $delivered];
        self::assertSame([], $this->takeIn($source, 'parcels', [array_filter($told, static fn (?string $one): bool => $one !== null)])->refused);
    }
}
