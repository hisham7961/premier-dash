<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** What is said by one store or marketplace alone and would cost money if it were read like the others. */
final class WhatAStoreSaysTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise();
        $this->openTheWire(clockGoesOn: true);
    }

    /** The page the owner hands to whoever looks after his shop shows the answers that are really read, and no others. */
    #[Test]
    public function the_page_about_a_shop_of_ones_own_shows_what_is_read(): void
    {
        preg_match_all('/```json\n(.*?)\n```/s', (string) file_get_contents(base_path('../docs/v7/data/OWN_SHOP.md')), $shown);
        $files = array_map(static fn (string $one): string => trim((string) file_get_contents(base_path("tests/Fixtures/connect/own_shop/{$one}.json"))), ['probe', 'orders-1', 'returns-1', 'listings-1']);
        self::assertSame($files, $shown[1]);
    }

    /** What the builder writes is stored as JSON. The example loses nothing on that way and is read as before. */
    #[Test]
    public function the_example_of_a_shop_is_data_and_nothing_but_data(): void
    {
        $told = require resource_path('connect/own_shop.php');
        $written = json_decode((string) json_encode($told), true);
        self::assertSame($told, $written);
        self::assertSame([], ManifestCheck::problems($written));
        $manifest = Manifest::of($written);
        $rows = $this->rows($manifest, 'orders', $this->source($manifest, 'main'));
        self::assertSame(['9001', '9002'], array_map(static fn (Row $one): string => $one->key, $rows));
        self::assertSame(['delivered', 'paid', '12.250', 'KWD', false], $this->of($rows[0], 'state', 'payment_state', 'total', 'currency', 'is_test'));
        self::assertSame(['placed', 'unpaid', '57.50', 'SAR', true], $this->of($rows[1], 'state', 'payment_state', 'total', 'currency', 'is_test'));
    }

    /** The region of a payout is told and its currency is not. Riyals read as lira would be wrong by a factor of ten. */
    #[Test]
    public function a_payout_whose_currency_nobody_told_is_not_taken_for_lira(): void
    {
        $trendyol = $this->manifest('trendyol');
        $order = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/trendyol/payouts-1.json')), true);
        $order['content'][0] = ['id' => 112361, 'regionCode' => 'SA'] + $order['content'][0];
        $pages = $this->read($trendyol, 'payouts', $this->source($trendyol, '123456'), ['payouts' => [Http::response($order)]]);
        self::assertSame([[], []], [$pages[0]->rows, $pages[0]->refused]);
        self::assertCount(1, $this->sent, 'nor is it asked what went into it');
    }

    /** The parts of a payout come by further questions. Half of them would look like a smaller commission. */
    #[Test]
    public function a_further_question_that_does_not_come_to_its_end_is_refused_and_not_cut(): void
    {
        $trendyol = $this->manifest('trendyol');
        $half = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/trendyol/payouts.sold-1.json')), true);
        $read = $this->readRefused($trendyol, 'payouts', $this->source($trendyol, '123456'), ['payouts.sold' => [Http::response($half), Http::response(['content' => []] + $half)]]);
        self::assertSame([[], Refused::NOT_AN_ANSWER], [$read['pages'], $read['refused']?->why]);
    }

    /** The clock in Istanbul is three hours ahead, and only the day of the order is counted from it. */
    #[Test]
    public function an_order_of_the_night_at_trendyol_stays_on_its_day(): void
    {
        $trendyol = $this->manifest('trendyol');
        $row = $this->rows($trendyol, 'orders', $this->source($trendyol, '123456'))[0];
        self::assertSame(['2026-12-20T21:30:00Z', '2026-12-22T18:05:00Z'], array_map(static fn (mixed $one): string => $one->toIso8601ZuluString(), $this->of($row, 'placed_at', 'delivered_at')));
    }

    /** An empty page of the older interface is a status and no words, and is no failure. */
    #[Test]
    public function a_store_without_a_new_order_says_so_with_an_empty_answer(): void
    {
        $store = $this->manifest('bigcommerce');
        $read = $this->readRefused($store, 'orders', $this->source($store, 'abc123xyz'), ['orders' => [Http::response('', 204)]]);
        self::assertNull($read['refused']);
        self::assertSame([], array_merge(...array_map(static fn (Page $one): array => $one->rows, $read['pages'])));
    }

    private function manifest(string $provider): Manifest
    {
        return Manifest::of(require resource_path("connect/{$provider}.php"));
    }

    private function source(Manifest $manifest, string $key): ConnectSource
    {
        return $this->connected($manifest, $this->ours, key: $key, currency: 'TRY')[1];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return list<Page>
     */
    private function read(Manifest $manifest, string $dataset, ConnectSource $source, array $answers = []): array
    {
        $read = $this->readRefused($manifest, $dataset, $source, $answers);
        self::assertNull($read['refused'], (string) $read['refused']?->detail);

        return $read['pages'];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array{pages: list<Page>, refused: ?Refused}
     */
    private function readRefused(Manifest $manifest, string $dataset, ConnectSource $source, array $answers): array
    {
        $this->provider($manifest, $answers);

        return $this->readOut($source, $dataset);
    }

    /** @return list<Row> */
    private function rows(Manifest $manifest, string $dataset, ConnectSource $source): array
    {
        return array_merge(...array_map(static fn (Page $one): array => $one->rows, $this->read($manifest, $dataset, $source)));
    }

    /** @return list<mixed> */
    private function of(Row $row, string ...$fields): array
    {
        return array_map(static fn (string $one): mixed => $row->values[$one] ?? null, $fields);
    }
}
