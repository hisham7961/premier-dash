<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricTie;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario A: two owners, each with two stores, an order 1001 in each store, an article ABC, one payer, one bank, two
 * advertising platforms and books in Odoo. Every key is the same in both. May 2026, in dinars, worked out by hand:
 *
 *                                           ours                      theirs
 *   order 1001 of the first store       3 x 100 = 300             9 x 100 = 900
 *   order 1001 of the second store      1 x  80 =  80             1 x  80 =  80
 *   ordered in both stores              300 + 80 = 380            900 + 80 = 980
 *   its invoice INV/2026/0100           300                       900
 *   its payment p-1                     300                       900
 *   less 2 in 100 for the payer         300 - 6 = 294             900 - 18 = 882
 *   spent on the two platforms          45 + 30 = 75              70 + 60 = 130
 *   claimed by each of the two          300, 300                  900, 900
 *
 * So one sale of 300 is told six times over, and nowhere is it more than 300. The books hold 180 for the cost of the three
 * pieces in two more lines of the invoice, and it is no second sale of three pieces.
 */
final class ATest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    private const array OURS = ['total' => '300', 'pieces' => 3, 'fee' => '6', 'net' => '294', 'spent' => ['45', '30']];

    private const array THEIRS = ['total' => '900', 'pieces' => 9, 'fee' => '18', 'net' => '882', 'spent' => ['70', '60']];

    private const array MAY = ['start' => '2026-05-01', 'end' => '2026-05-20', 'currency' => 'KWD'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-20 09:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW, P::SALES_VIEW, P::REPORTS_EXPORT]);

        foreach ([[$this->insider, $this->ours, self::OURS, 'ours'], [$this->stranger, $this->theirs, self::THEIRS, 'theirs']] as [$who, $company, $its, $books]) {
            $this->theProvidersHold($company, $its);
            $this->theBooksHold($this->books[$books], [['number' => 'INV/2026/0100', 'day' => '2026-05-11', 'pieces' => $its['pieces'], 'each' => 100.0, 'cost' => 60.0, 'of' => '1001']]);
        }
    }

    #[Test]
    public function one_order_that_a_shop_the_books_a_payer_a_bank_and_two_platforms_know_is_one_sale(): void
    {
        $at = $this->everythingIsConnected($this->insider, $this->ours);
        $this->anHourGoesBy();
        $first = $at['store-1']->id;

        // Two stores have an order 1001 and the payment names its number alone: that is asked, and a person answers.
        self::assertSame(['Store 1' => '300.000 KWD', 'Store 2' => '80.000 KWD'], $this->finds($this->insider, $this->ours));
        self::assertSame(['ordered' => 'told 300.000 KWD', 'invoiced' => 'told 300.000 KWD', 'paid' => 'none', 'given_back' => 'none', 'paid_out' => 'none', 'claimed' => 'claimed 600.000 KWD'], $this->words($first));
        $question = $this->says($this->insider, $this->ours, 'GET', "money/way/order/source:{$first}/1001")->json('data.ties.0');
        self::assertSame(['proposed', 'p-1'], [$question['state']['key'], $question['to']['key']]);
        $this->says($this->insider, $this->ours, 'POST', "money/ties/{$question['id']}/confirm", ['why' => 'The amount is that of the first store.'])->assertOk();
        $second = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE, P::FINANCE_VIEW, P::SALES_VIEW, P::ENTERPRISE_ADMINISTER], [$this->books['ours']->id]);
        $asked = Approval::query()->withoutGlobalScopes()->where('status', 'pending')->sole();
        $this->says($second, $this->ours, 'POST', "cases/requests/{$asked->id}/approve", ['seen_digest' => $asked->payload_digest])->assertOk();
        $this->anHourGoesBy();
        self::assertSame(['ordered' => 'told 300.000 KWD', 'invoiced' => 'told 300.000 KWD', 'paid' => 'told 300.000 KWD', 'given_back' => 'none', 'paid_out' => 'seen 294.000 KWD', 'claimed' => 'claimed 600.000 KWD'], $this->words($first));

        // Whoever looks after selling, after advertising and after the money sees one and the same sale, each in their own word.
        $selling = $this->sees($this->insider, 'commerce.selling', $this->may());
        self::assertSame(['380.000 KWD', '2'], array_values(array_intersect_key(self::tilesOf($selling, 'at_a_glance'), ['store_sales' => 1, 'store_order_count' => 1])));
        self::assertSame([['Store 1', '300.000 KWD'], ['Store 2', '80.000 KWD']], array_map(static fn (array $one): array => [$one['store'], $one['sales']], self::rowsOf($selling, 'stores')));
        $claims = $this->sees($this->insider, 'marketing.claims', $this->may());
        self::assertSame(['380.000 KWD', '~600.000 KWD'], array_values(array_intersect_key(self::tilesOf($claims, 'beside'), ['sold' => 1, 'claimed' => 1])));
        self::assertSame([['1', '300.000 KWD'], ['1', '300.000 KWD']], array_map(static fn (array $one): array => [$one['attributed_orders'], $one['attributed_revenue']], self::rowsOf($claims, 'platforms')));
        self::assertSame('Claiming accounts: 2. An order two of them reached is claimed by both, and is one sale all the same.', $claims['blocks']['warning']['sentences'][0]['said']['text']);
        self::assertSame('75.000 KWD', self::tilesOf($this->sees($this->insider, 'marketing.overview', $this->may()), 'spent')['ad_spend']);
        self::assertSame('294.000 KWD', self::tilesOf($this->sees($this->insider, 'treasury.payouts', $this->may()), 'at_a_glance')['settled']);
        self::assertSame(['300.000 KWD', '6.000 KWD'], array_values(array_intersect_key(self::tilesOf($this->sees($this->insider, 'treasury.gateways', $this->may()), 'at_a_glance'), ['captured' => 1, 'payment_fees' => 1])));
        self::assertSame(['GET'], array_values(array_unique(array_map(static fn (Request $one): string => $one->method(), $this->sent))));
    }

    /** Whoever holds the other company knows each number of ours, for each is one of theirs too. No way leads to ours by it. */
    #[Test]
    public function the_other_owner_tries_every_way_with_the_numbers_of_the_first(): void
    {
        $at = $this->everythingIsConnected($this->insider, $this->ours);
        // They are told that a store of this name is read already, and not whose it is. Theirs is another one, and they say so.
        $this->everythingIsConnected($this->stranger, $this->theirs, isAnother: true);
        $this->anHourGoesBy();
        [$first, $account] = [$at['store-1']->id, $at['store-1']->connect_account_id];
        $tie = $this->unattended($this->ours, static fn (): int => (int) FabricTie::query()->orderBy('id')->firstOrFail()->id);
        $ways = [
            ['GET', "money/way/order/source:{$first}/1001"], ['GET', "accounts/{$account}/life"], ['GET', "sources/{$first}/streams"], ['POST', "sources/{$first}/streams/orders/runs"],
            ['POST', "money/ties/{$tie}/confirm", ['why' => 'Mine.']], ['POST', 'money/ties', ['why' => 'Mine.', 'from' => ['kind' => 'order', 'origin' => "source:{$first}", 'key' => '1001'], 'to' => ['kind' => 'order', 'origin' => "source:{$first}", 'key' => '1001']]],
        ];

        foreach ($ways as $way) {
            self::assertSame(404, $this->says($this->stranger, $this->ours, ...$way)->status(), $way[1]);
            self::assertContains($this->says($this->stranger, $this->theirs, ...$way)->status(), [404, 422], $way[1]);
        }

        foreach (['money/find?number=1001', 'accounts', 'cases'] as $list) {
            self::assertSame(404, $this->says($this->stranger, $this->ours, 'GET', $list)->status(), $list);
        }

        self::assertSame(['Store 1' => '900.000 KWD', 'Store 2' => '80.000 KWD'], $this->finds($this->stranger, $this->theirs));
        self::assertSame(['Store 1' => '300.000 KWD', 'Store 2' => '80.000 KWD'], $this->finds($this->insider, $this->ours));

        // The page and its file: alone, with their own, and with everything they hold.
        $page = static fn (string $companies, string $what = ''): string => '/api/v1/enterprise/views/commerce.selling'.$what.'?'.http_build_query(['companies' => $companies] + self::MAY);

        foreach ([(string) $this->ours->id, $this->ours->id.','.$this->theirs->id] as $companies) {
            $this->callAs($this->stranger, 'GET', $page($companies))->assertNotFound();
            $this->callAs($this->stranger, 'POST', $page($companies, '/file'), ['format' => 'csv'] + self::MAY)->assertNotFound();
        }

        self::assertSame('980.000 KWD', self::tilesOf($this->sees($this->stranger, 'commerce.selling', ['companies' => 'all'] + self::MAY), 'at_a_glance')['store_sales']);
        $written = $this->file($this->stranger, $page('all', '/file'));
        self::assertStringContainsString('980.000', $written);
        self::assertStringNotContainsString('380.000', $written);

        // A file that was made for one is given to no other, whoever has its address.
        $made = $this->callAs($this->insider, 'POST', $page((string) $this->ours->id, '/file'), ['format' => 'csv'] + self::MAY)->assertCreated()->json('data.download_url');
        $this->callAs($this->stranger, 'GET', (string) parse_url($made, PHP_URL_PATH))->assertNotFound();

        // Each owner has an invoice of that number, and finds their own.
        foreach ([[$this->insider, $this->books['ours']->id], [$this->stranger, $this->books['theirs']->id]] as [$who, $books]) {
            foreach (['1001' => 1, 'INV/2026/0100' => 1, 'ABC' => 0, 'po-1' => 0] as $number => $times) {
                $found = $this->callAs($who, 'GET', '/api/v1/search?'.http_build_query(['q' => (string) $number]))->assertOk()->json('data.groups');
                $invoices = array_merge(...array_column(array_filter($found, static fn (array $one): bool => $one['type'] === 'invoice'), 'results'));
                self::assertCount($times, $invoices, (string) $number);
                self::assertSame([], array_filter($invoices, static fn (array $one): bool => Invoice::query()->withoutGlobalScopes()->whereKey($one['id'])->value('company_id') !== $books));
            }
        }
    }

    private function file(User $who, string $at): string
    {
        $made = $this->callAs($who, 'POST', $at, ['format' => 'csv'] + self::MAY)->assertCreated()->json('data.download_url');

        return $this->actingAs($who)->get((string) parse_url($made, PHP_URL_PATH))->assertOk()->streamedContent();
    }

    /** @return array<string, string> */
    private function may(?LegalEntity $company = null): array
    {
        return ['companies' => (string) ($company ?? $this->ours)->id] + self::MAY;
    }

    /** @return array<string, string> the orders found by their number, by where they stand */
    private function finds(User $who, LegalEntity $company): array
    {
        $found = array_column($this->says($who, $company, 'GET', 'money/find?number=1001')->assertOk()->json('data'), 'amount', 'place');
        ksort($found);

        return array_map(self::plain(...), $found);
    }

    /** @return array<string, string> what each word about the order of the first store says */
    private function words(int $store): array
    {
        $words = $this->says($this->insider, $this->ours, 'GET', "money/way/order/source:{$store}/1001")->assertOk()->json('data.sale.words');

        return array_map(static fn (array $one): string => trim($one['state']['key'].' '.implode(' and ', array_map(self::plain(...), $one['amounts']))), array_column($words, null, 'key'));
    }

    /** @return array<string, ConnectSource> */
    private function everythingIsConnected(User $by, LegalEntity $company, bool $isAnother = false): array
    {
        $found = [];

        foreach (['invented_shop', 'invented_pay', 'invented_bank', 'invented_ads', 'invented_social'] as $provider) {
            $found += $this->connects($by, $company, $provider, isAnother: $isAnother);
        }

        return $found;
    }

    /** @param  array<string, mixed>  $its */
    private function theProvidersHold(LegalEntity $company, array $its): void
    {
        ['total' => $total, 'fee' => $fee, 'net' => $net] = $its;
        $order = static fn (string $total, string $day, int $pieces, string $each, array $as = []): array => $as + [
            'key' => '1001', 'number' => '1001', 'placed_at' => $day.'T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => false, 'changed_at' => $day.'T09:05:00Z',
            'order_lines' => [['key' => 'l1', 'product_key' => 'ABC', 'sku' => 'ABC', 'name' => 'Invented article', 'quantity' => $pieces, 'unit_price' => $each, 'total' => $total]],
        ];
        $this->at($company, 'invented_shop', 'store-1', ['orders' => [$order($total, '2026-05-10', $its['pieces'], '100', ['refs' => ['invoice' => 'INV/2026/0100'], 'came_campaign' => 'c-7'])]]);
        $this->at($company, 'invented_shop', 'store-2', ['orders' => [$order('80', '2026-05-12', 1, '80')]]);
        $this->at($company, 'invented_pay', 'pay-1', [
            'charges' => [['key' => 'p-1', 'state' => 'captured', 'amount' => $total, 'captured' => $total, 'currency' => 'KWD', 'fee' => $fee, 'net' => $net, 'order_number' => '1001', 'made_at' => '2026-05-10T09:01:00Z', 'captured_at' => '2026-05-10T09:01:00Z', 'changed_at' => '2026-05-10T09:01:00Z']],
            'payouts' => [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-14', 'arrived_on' => '2026-05-15', 'amount' => $net, 'gross' => $total, 'fees' => $fee, 'currency' => 'KWD', 'reference' => 'PAY2026', 'changed_at' => '2026-05-14T09:00:00Z',
                'payout_items' => [['key' => 'i1', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'p-1', 'order_number' => '1001', 'amount' => $total, 'fee' => $fee, 'net' => $net, 'currency' => 'KWD', 'on_day' => '2026-05-10']]]],
        ]);
        $this->at($company, 'invented_bank', 'acc-1', ['movements' => [['key' => 'm-1', 'state' => 'booked', 'booked_on' => '2026-05-15', 'value_on' => '2026-05-15', 'amount' => $net, 'currency' => 'KWD', 'kind' => 'transfer', 'reference' => 'PAY2026', 'changed_at' => '2026-05-15T09:00:00Z']]]);

        foreach (['invented_ads', 'invented_social'] as $n => $platform) {
            $this->at($company, $platform, 'act-1', [
                'campaigns' => [['key' => 'c-7', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on', 'currency' => 'KWD', 'changed_at' => '2026-05-01T06:00:00Z']],
                'ad_days' => [['key' => 'c-7|2026-05-10', 'on_day' => '2026-05-10', 'campaign_key' => 'c-7', 'currency' => 'KWD', 'spend' => $its['spent'][$n], 'shown' => 1000, 'clicks' => 50, 'is_final' => true, 'changed_at' => '2026-05-11T06:00:00Z',
                    'ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'number' => '1', 'value' => $total, 'currency' => 'KWD', 'is_counted' => true]]]],
            ]);
        }
    }
}
