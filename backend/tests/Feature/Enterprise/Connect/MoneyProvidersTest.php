<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Way\Rights;
use App\Domain\Fabric\Contracts\Row;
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
        $this->openTheWire();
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
