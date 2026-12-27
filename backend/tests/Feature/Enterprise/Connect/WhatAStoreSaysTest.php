<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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

    /** Asked for more than 180 days at once Amazon answers with nothing, and says nothing about the last two minutes. */
    #[Test]
    #[TestWith(['returns', 'postedAfter', 'postedBefore'])]
    #[TestWith(['payouts', 'FinancialEventGroupStartedAfter', 'FinancialEventGroupStartedBefore'])]
    public function two_years_at_amazon_are_asked_in_parts_that_it_answers(string $dataset, string $from, string $to): void
    {
        $amazon = $this->manifest('amazon_seller');
        $asked = [];
        $this->read($amazon, $dataset, $this->source($amazon, 'AEINVENTED01'), [$dataset => [function (Request $request) use (&$asked, $from, $to): PromiseInterface {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $asked[] = [CarbonImmutable::parse($q[$from]), CarbonImmutable::parse($q[$to]), CarbonImmutable::now()];

            return Http::response(['payload' => ['transactions' => [], 'FinancialEventGroupList' => []]]);
        }]], new Wanted('full'));

        self::assertGreaterThanOrEqual(730, $asked[0][0]->diffInDays(now()), 'as far back as it goes');

        foreach ($asked as $nth => [$since, $until, $now]) {
            self::assertLessThan(180, $since->diffInDays($until));
            self::assertGreaterThan(2, $until->diffInMinutes($now));
            // The end is not in the answer, so the next part begins no later than there.
            self::assertTrue(! isset($asked[$nth + 1]) || $asked[$nth + 1][0]->lessThanOrEqualTo($until));
        }

        self::assertGreaterThan(now()->subMinutes(10), array_last($asked)[1]);
    }

    /** Held back it is known and not yet given back. Let go it is told a second time under another number, and stays the one refund. */
    #[Test]
    public function a_refund_amazon_held_back_and_let_go_is_one_refund(): void
    {
        $amazon = $this->manifest('amazon_seller');
        $source = $this->source($amazon, 'AEINVENTED01');
        $told = $this->fixture('amazon_seller', 'returns-1');
        $refund = $told['payload']['transactions'][1];
        $held = ['transactionId' => 't-held', 'transactionStatus' => 'DEFERRED'] + $refund;
        $free = $refund;
        $free['relatedIdentifiers'][] = ['relatedIdentifierName' => 'DEFERRED_TRANSACTION_ID', 'relatedIdentifierValue' => 't-held'];
        $answer = static fn (array ...$movements): array => ['returns' => [Http::response(['payload' => ['transactions' => $movements]])]];
        $rows = fn (array $answers): array => array_map(fn (Row $one): array => [$one->key, ...$this->of($one, 'stage', 'amount')], array_merge(...array_map(static fn (Page $one): array => $one->rows, $this->read($amazon, 'returns', $source, $answers))));

        self::assertSame([['t-held', 'approved', '42']], $rows($answer($held)));
        self::assertSame([['t-held', 'refunded', '42']], $rows($answer(['transactionStatus' => 'DEFERRED_RELEASED'] + $held, $free)));
        self::assertSame([['t-2', 'refunded', '42']], $rows($answer($refund)));
    }

    /** The kinds of a movement as the documentation of Trendyol lists them on 2026-12-27, for both of its services. */
    #[Test]
    public function every_kind_of_movement_trendyol_describes_is_asked_for(): void
    {
        $trendyol = $this->manifest('trendyol');
        $kinds = 'Sale, Return, Discount, DiscountCancel, Coupon, CouponCancel, ProvisionPositive, ProvisionNegative, ManualRefund, ManualRefundCancel, TyDiscount, TyDiscountCancel, TyCoupon, TyCouponCancel, SellerRevenuePositive, SellerRevenueNegative, CommissionPositive, CommissionNegative, SellerRevenuePositiveCancel, SellerRevenueNegativeCancel, CommissionPositiveCancel, CommissionNegativeCancel, DeliveryFee, DeliveryFeeCancel, PayByLink, '
            .'Stoppage, CashAdvance, WireTransfer, IncomingTransfer, ReturnInvoice, CommissionAgreementInvoice, DeductionInvoices, FinancialItem';
        $sale = $this->fixture('trendyol', 'payouts.sold-1')['content'][0];
        $stands = ['Sale' => ['id' => 's', 'credit' => 100, 'debt' => 0, 'commissionAmount' => 10] + $sale, 'PayByLink' => ['id' => 'l', 'credit' => 200, 'debt' => 0, 'commissionAmount' => 20] + $sale, 'DeliveryFee' => ['id' => 'd', 'credit' => 15, 'debt' => 0, 'commissionAmount' => null] + $sale];
        $asked = [];
        $answer = static function (Request $request) use ($stands, &$asked): PromiseInterface {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
            $asked = [...$asked, ...explode(',', $q['transactionTypes'])];
            $rows = array_values(array_intersect_key($stands, array_flip(explode(',', $q['transactionTypes']))));

            return Http::response(['totalElements' => count($rows), 'totalPages' => 1, 'page' => 0, 'size' => 1000, 'content' => $rows]);
        };
        $payout = $this->fixture('trendyol', 'payouts-1');
        // 100 - 10 + 200 - 20 + 15, and 5 that no question brings.
        $payout['content'][0]['amount'] = 290;
        $further = array_fill_keys(array_map(static fn (string $one): string => "payouts.{$one}", array_keys($trendyol->dataset('payouts')->then)), [$answer]);
        $page = $this->read($trendyol, 'payouts', $this->source($trendyol, '123456'), ['payouts' => [Http::response($payout)]] + $further)[0];

        self::assertEqualsCanonicalizing(explode(', ', $kinds), $asked);
        self::assertSame([['charge', '100'], ['commission', '-10'], ['charge', '200'], ['commission', '-20'], ['shipping', '15'], ['other', '5']], array_map(static fn (array $one): array => [$one['kind'], $one['net']], $page->rows[0]->children['payout_items']));
        self::assertSame(['kind:not_explained' => 1], $page->unknownWords, 'what is not explained is seen');
    }

    #[Test]
    public function a_checkout_that_was_left_is_no_order(): void
    {
        $store = $this->manifest('bigcommerce');
        $order = $this->fixture('bigcommerce', 'orders-1')[0];
        $states = [0 => 'Incomplete', 1 => 'Pending', 7 => 'Awaiting Payment'];
        $rows = array_map(static fn (int $id, string $name): array => ['id' => 900 + $id, 'status_id' => $id, 'status' => $name] + $order, array_keys($states), $states);
        $read = $this->read($store, 'orders', $this->source($store, 'abc123xyz'), ['orders' => [Http::response($rows)], 'orders.lines' => [Http::response([])]]);
        self::assertSame([['907', 'placed']], array_map(fn (Row $one): array => [$one->key, ...$this->of($one, 'state')], $read[0]->rows));
        self::assertCount(2, $this->sent, 'nor is it asked what was in it');
    }

    #[Test]
    public function an_order_comes_with_all_of_its_lines(): void
    {
        $store = $this->manifest('bigcommerce');
        $line = $this->fixture('bigcommerce', 'orders.lines-1')[0];
        $lines = array_map(static fn (int $n): array => ['id' => $n] + $line, range(1, 260));
        $read = $this->read($store, 'orders', $this->source($store, 'abc123xyz'), ['orders' => [Http::response([$this->fixture('bigcommerce', 'orders-1')[0]])], 'orders.lines' => [static function (Request $request) use ($lines): PromiseInterface {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return Http::response(array_slice($lines, ((int) $q['page'] - 1) * (int) $q['limit'], (int) $q['limit']));
        }]]);
        self::assertSame(array_map(strval(...), range(1, 260)), array_column($read[0]->rows[0]->children['order_lines'], 'key'));
    }

    /** Whoever gives money back types what he likes, a name and a street among it. */
    #[Test]
    public function what_was_typed_about_a_customer_is_not_taken_in(): void
    {
        $typed = 'Paid back to Mona Invented, 5 Invented St';
        $woo = $this->fixture('woocommerce', 'returns-1');
        $woo[0]['reason'] = $typed;
        $big = $this->fixture('bigcommerce', 'returns.refunds-1');
        $big['data'][0]['reason'] = $typed;
        $own = $this->fixture('own_shop', 'returns-1');
        $own['returns'][0]['reason'] = $typed;
        $orders = $this->fixture('own_shop', 'orders-1');
        $orders['orders'][0]['cancel_reason'] = $typed;

        foreach ([['woocommerce', 'store-1', 'returns', ['returns' => [Http::response($woo)]]], ['bigcommerce', 'abc123xyz', 'returns', ['returns.refunds' => [Http::response($big)]]], ['own_shop', 'main', 'returns', ['returns' => [Http::response($own)]]], ['own_shop', 'main', 'orders', ['orders' => [Http::response(['more' => false, 'next' => null] + $orders)]]]] as [$provider, $key, $dataset, $answers]) {
            $manifest = $this->manifest($provider);
            $read = $this->read($manifest, $dataset, $this->source($manifest, $key), $answers);
            self::assertNotSame([], $read[0]->rows, $provider);
            self::assertStringNotContainsString('Invented St', (string) json_encode($read), $provider);
        }
    }

    #[Test]
    #[TestWith(['Cüzdan - Trendpay', 'wallet', []])]
    #[TestWith(['Şimdi Al Sonra Öde - Trendpay', 'later', []])]
    #[TestWith(['Hediye Çeki', 'unknown', ['pay_way:other' => 1]])]
    public function a_way_to_pay_is_named_or_unknown(string $theirs, string $ours, array $unknown): void
    {
        $trendyol = $this->manifest('trendyol');
        $order = $this->fixture('trendyol', 'orders-1');
        $page = $this->read($trendyol, 'orders', $this->source($trendyol, '123456'), ['orders' => [Http::response(['totalElements' => 1, 'content' => [['paymentMethod' => $theirs, 'isCod' => false] + $order['content'][0]]] + $order)]])[0];
        self::assertSame([$ours, $unknown], [$page->rows[0]->values['pay_way'], $page->unknownWords]);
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
    private function read(Manifest $manifest, string $dataset, ConnectSource $source, array $answers = [], ?Wanted $wanted = null): array
    {
        $read = $this->readRefused($manifest, $dataset, $source, $answers, $wanted);
        self::assertNull($read['refused'], (string) $read['refused']?->detail);

        return $read['pages'];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array{pages: list<Page>, refused: ?Refused}
     */
    private function readRefused(Manifest $manifest, string $dataset, ConnectSource $source, array $answers, ?Wanted $wanted = null): array
    {
        $this->provider($manifest, $answers);

        return $this->readOut($source, $dataset, $wanted);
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

    /** @return array<array-key, mixed> */
    private function fixture(string $provider, string $file): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/connect/{$provider}/{$file}.json")), true);
    }
}
