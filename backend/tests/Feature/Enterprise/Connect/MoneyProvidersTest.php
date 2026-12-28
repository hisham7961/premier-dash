<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Way\Rights;
use App\Domain\Fabric\Contracts\Row;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** What is special of those who hold the company's money, beside what every connector has to keep. */
final class MoneyProvidersTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 09:00:00');
        $this->openTheEnterprise();
        $this->openTheWire(clockGoesOn: true);
    }

    /** @return array<string, array{0: string}> */
    public static function providers(): array
    {
        return array_combine($all = ['stripe', 'paypal', 'myfatoorah', 'tabby', 'tamara', 'wise', 'mercury'], array_map(static fn (string $one): array => [$one], $all));
    }

    #[Test]
    #[DataProvider('providers')]
    public function a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before(string $provider): void
    {
        $told = require resource_path("connect/{$provider}.php");

        self::assertSame([], ManifestCheck::problems($told));
        self::assertTrue(($told['auth']['refuses'] ?? []) !== [] || isset($told['auth']['wide']['en'], $told['auth']['wide']['ar']), $provider);

        foreach (Manifest::of($told)->datasets as $dataset => $reads) {
            self::assertSame('GET', $reads->ask->method, "{$provider}.{$dataset}");
        }
    }

    #[Test]
    public function an_application_that_may_also_send_money_is_too_wide(): void
    {
        $paypal = $this->shipped('paypal');

        self::assertSame([], Rights::tooWide($paypal, $paypal->auth['reads']));
        self::assertNotSame([], Rights::tooWide($paypal, [...$paypal->auth['reads'], 'https://uri.paypal.com/payments/payouts']));
        self::assertNotSame([], Rights::tooWide($this->shipped('stripe'), ['charge_read', 'charge_write']));
    }

    #[Test]
    public function what_went_into_a_payout_is_read_to_its_end_or_the_payout_is_not_taken_at_all(): void
    {
        $stripe = $this->shipped('stripe');
        [, $source] = $this->connected($stripe, $this->ours, ['account' => 'acct_1Invented0Account'], $this->ownBooks);
        $folder = base_path('tests/Fixtures/connect/stripe');
        $first = json_decode((string) file_get_contents("{$folder}/payouts.items-1.json"), true);

        // The second page says again what the first one said: the list does not go on, and nobody knows what is missing.
        $this->provider($stripe, ['payouts.items' => [Http::response($first), Http::response($first), Http::response($first)]], ['account' => 'acct_1Invented0Account']);
        ['pages' => $pages, 'refused' => $refused] = $this->readOut($source, 'payouts');

        self::assertNotNull($refused);
        self::assertSame([], array_filter($this->rows($pages), static fn (Row $row): bool => $row->children !== []));
    }

    /** Twenty payouts of eight pages each, ten asked for at a time: what is finished is kept, and a reading that broke off goes on behind it. */
    #[Test]
    public function the_payouts_of_a_busy_shop_come_in_parts_and_a_reading_goes_on_behind_the_last_one_that_was_kept(): void
    {
        $settings = ['account' => 'acct_1Invented0Account'];
        $stripe = $this->shipped('stripe');
        [, $source] = $this->connected($stripe, $this->ours, $settings, $this->ownBooks);
        $listed = static function (Request $request): PromiseInterface {
            $from = (int) substr((string) ($request->data()['starting_after'] ?? 'po_0'), 3);
            $size = (int) $request->data()['limit'];

            return Http::response(['data' => array_map(self::payout(...), range($from + 1, min(20, $from + $size))), 'has_more' => $from + $size < 20]);
        };
        $items = static function (Request $request) use (&$breaksAt): PromiseInterface {
            $of = $request->data()['payout'];

            if ($of === $breaksAt) {
                return Http::response('oops', 503);
            }

            $from = (int) (explode('_', (string) ($request->data()['starting_after'] ?? ''))[2] ?? 0);

            return Http::response(['data' => array_map(static fn (int $nth): array => ['id' => "t_{$of[3]}_".($from + $nth), 'type' => 'charge', 'source' => "ch_{$nth}", 'amount' => 10, 'fee' => 1, 'net' => 9, 'currency' => 'kwd', 'created' => 1_798_000_000], range(1, 25)), 'has_more' => $from + 25 < 200]);
        };
        $this->provider($stripe, ['payouts' => [$listed], 'payouts.items' => [$items]], $settings);

        // The last but one cannot be read this time. Those before it are there, the last of them among what the cursor names.
        $breaksAt = 'po_19';
        ['pages' => $pages, 'refused' => $refused] = $this->readOut($source, 'payouts');
        self::assertSame(Refused::THEIR_FAULT, $refused?->why);
        $first = array_map(static fn (Row $row): string => $row->key, $this->rows($pages));
        self::assertSame(array_map(static fn (int $nth): string => "po_{$nth}", range(1, count($first))), $first);
        self::assertGreaterThan(10, count($first), 'nothing of the page it broke off in was kept');
        self::assertSame(array_last($first), array_last($pages)->cursor['after']);
        self::assertSame([], array_filter($pages, static fn (Page $page): bool => count($page->rows) > 10));

        $breaksAt = null;
        ['pages' => $pages, 'refused' => $refused] = $this->readOut($source, 'payouts', new Wanted('incremental', cursor: array_last($pages)->cursor));
        self::assertNull($refused);
        self::assertSame(array_map(static fn (int $nth): string => "po_{$nth}", range(count($first) + 1, 20)), array_map(static fn (Row $row): string => $row->key, $this->rows($pages)));
        self::assertSame([200], array_values(array_unique(array_map(static fn (Row $row): int => count($row->children['payout_items']), $this->rows($pages)))));
    }

    #[Test]
    public function a_payout_with_more_in_it_than_can_be_read_is_laid_aside_and_the_next_one_is_taken(): void
    {
        $settings = ['account' => 'acct_1Invented0Account'];
        $stripe = $this->shipped('stripe');
        [, $source] = $this->connected($stripe, $this->ours, $settings, $this->ownBooks);
        $turn = 0;
        $items = static function (Request $request) use (&$turn): PromiseInterface {
            $row = ['id' => 't_'.++$turn, 'type' => 'charge', 'source' => 'ch_1', 'amount' => 1_000, 'fee' => 0, 'net' => 1_000, 'currency' => 'kwd', 'created' => 1_798_000_000];

            return Http::response(['data' => [$row], 'has_more' => $request->data()['payout'] === 'po_1']);
        };
        $this->provider($stripe, ['payouts' => [Http::response(['data' => [self::payout(1), self::payout(2)], 'has_more' => false])], 'payouts.items' => [$items]], $settings);
        ['pages' => $pages, 'refused' => $refused] = $this->readOut($source, 'payouts');

        self::assertNull($refused);
        self::assertSame(['po_2'], array_map(static fn (Row $row): string => $row->key, $this->rows($pages)));
        self::assertSame([['po_1', 'too_long']], array_map(static fn (array $one): array => [$one['key'], $one['why']], array_merge(...array_map(static fn (Page $page): array => $page->refused, $pages))));
    }

    /** Asked by the day each was made, a provider says nothing of what became of it later unless that day is asked for again. */
    #[Test]
    public function what_becomes_of_a_payout_and_a_dispute_days_later_is_read(): void
    {
        $settings = ['account' => 'acct_1Invented0Account'];
        $stripe = $this->shipped('stripe');
        [, $source] = $this->connected($stripe, $this->ours, $settings, $this->ownBooks);
        $made = now()->subHour()->getTimestamp();
        $only = static fn (Request $request, array $row): PromiseInterface => Http::response(['data' => $made >= (int) $request->data()['created']['gte'] ? [$row] : [], 'has_more' => false]);
        [$paidOut, $disputed] = ['in_transit', 'needs_response'];
        $answers = [
            'payouts' => [static function (Request $request) use ($only, $made, &$paidOut): PromiseInterface {
                return $only($request, ['created' => $made, 'status' => $paidOut, 'automatic' => false] + self::payout(1));
            }],
            'disputes' => [static function (Request $request) use ($only, $made, &$disputed): PromiseInterface {
                return $only($request, ['id' => 'dp_1', 'charge' => 'ch_1', 'amount' => 1_000, 'currency' => 'kwd', 'created' => $made, 'livemode' => true, 'status' => $disputed]);
            }],
        ];
        $since = now()->subDay();

        foreach ([[0, 'in_transit', 'needs_response', 'on_the_way', 'open'], [2, 'paid', 'needs_response', 'paid', 'open'], [6, 'failed', 'under_review', 'failed', 'in_review'], [80, 'failed', 'lost', 'failed', 'lost']] as [$days, $paidOut, $disputed, $payout, $dispute]) {
            $this->travelTo(CarbonImmutable::parse('2026-12-26 09:00:00')->addDays($days));
            $this->provider($stripe, $answers, $settings);

            foreach (['payouts', 'disputes'] as $dataset) {
                $this->takeIn($source, $dataset, $this->rows($this->readOut($source, $dataset, new Wanted('incremental', since: $since->toImmutable()))['pages']));
            }

            self::assertSame([[$payout], [$dispute]], [DB::table('fabric_payouts')->pluck('state')->all(), DB::table('fabric_disputes')->pluck('state')->all()], "after {$days} days");
            $since = now()->subHour();
        }
    }

    /** PayPal does not say whether its days are those of making or of changing, so what it does not name may still be there. */
    #[Test]
    public function a_transaction_paypal_does_not_name_is_not_taken_as_gone(): void
    {
        foreach ($this->shipped('paypal')->datasets as $dataset => $reads) {
            self::assertArrayNotHasKey('seen_at', $reads->map, $dataset);
        }
    }

    #[Test]
    public function the_statement_of_a_balance_is_asked_for_in_its_own_currency(): void
    {
        $wise = $this->shipped('wise');
        [, $source] = $this->connected($wise, $this->ours, ['profile' => '10000001'], $this->ownBooks, '200001', 'EUR');
        $this->provider($wise, [], ['profile' => '10000001']);

        self::assertNull($this->readOut($source, 'movements')['refused']);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/balance-statements/200001/statement.json') && $request->data()['currency'] === 'EUR');
    }

    #[Test]
    public function the_balance_of_yesterday_stays_when_that_of_today_is_read(): void
    {
        $mercury = $this->shipped('mercury');
        [, $source] = $this->connected($mercury, $this->ours, [], $this->ownBooks, 'acc-1', 'USD');

        foreach (['2026-12-25 09:00:00', '2026-12-26 09:00:00', '2026-12-26 15:00:00'] as $moment) {
            $this->travelTo($moment);
            $this->provider($mercury);
            $this->takeIn($source, 'balances', $this->rows($this->readOut($source, 'balances')['pages']));
        }

        self::assertSame(['available|2026-12-25', 'available|2026-12-26', 'booked|2026-12-25', 'booked|2026-12-26'], DB::table('fabric_balances')->where('connect_source_id', $source->id)->orderBy('key')->pluck('key')->all());
        self::assertSame(0, DB::table('fabric_balances')->where('legal_entity_id', '!=', $this->ownBooks->id)->count());
    }

    #[Test]
    public function an_order_that_was_only_authorised_is_no_money(): void
    {
        $tabby = $this->shipped('tabby');
        $settings = ['country' => 'api.tabby.sa', 'store' => 'invented_store'];
        [, $source] = $this->connected($tabby, $this->ours, $settings, $this->ownBooks, 'invented_store', 'SAR');
        $this->provider($tabby, [], $settings);
        $this->takeIn($source, 'charges', $this->rows($this->readOut($source, 'charges')['pages']));

        self::assertEquals(['pay-1' => 0, 'pay-4' => 0], DB::table('fabric_charges')->whereIn('state', ['authorised', 'voided'])->pluck('captured', 'key')->map(static fn (string $one): float => (float) $one)->all());
        self::assertSame(['pay-5'], DB::table('fabric_charges')->where('is_test', true)->pluck('key')->all());
        self::assertSame(0, DB::table('fabric_refunds')->count());
    }

    /** @return array<string, mixed> 200 items of 0.010 KWD with a fee of 0.001 each */
    private static function payout(int $nth): array
    {
        return ['id' => "po_{$nth}", 'object' => 'payout', 'amount' => 1_800, 'arrival_date' => 1_798_100_000, 'automatic' => true, 'created' => 1_798_000_000, 'currency' => 'kwd', 'livemode' => true, 'statement_descriptor' => null, 'status' => 'paid'];
    }

    private function shipped(string $provider): Manifest
    {
        return Manifest::of(require resource_path("connect/{$provider}.php"));
    }

    /**
     * @param  list<Page>  $pages
     * @return list<Row>
     */
    private function rows(array $pages): array
    {
        return array_merge(...array_map(static fn (Page $page): array => $page->rows, $pages ?: [new Page([], [], null, true)]));
    }
}
