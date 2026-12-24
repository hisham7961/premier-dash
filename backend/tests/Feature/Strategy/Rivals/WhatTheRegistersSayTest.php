<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Rivals\OurOffer;
use App\Domain\Strategy\Rivals\OurOffers;
use App\Domain\Strategy\Standing;
use App\Models\StrategyOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What somebody entered in the registers of the company, and approved, is what stands beside a competitor. */
final class WhatTheRegistersSayTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE, P::STRATEGY_VIEW_FINANCE, P::SALES_VIEW, P::PRODUCTS_VIEW]);
    }

    #[Test]
    public function a_price_entered_in_the_register_is_the_one_a_competitor_is_compared_with(): void
    {
        $offer = $this->say('POST', 'offers', ['kind' => 'product', 'name' => 'Rose shampoo', 'gtin' => '6291041500213', 'pack' => '250 ml'])->assertCreated()->json('data.id');
        $this->say('POST', "offers/{$offer}/prices", ['price' => '2.500', 'currency' => 'KWD'])->assertCreated();
        $this->sold($offer);
        $this->approves();

        $rival = $this->say('POST', 'rivals', ['name' => 'Quay Goods', 'markets' => ['KW']])->assertCreated()->json('data.id');
        $item = $this->say('POST', "rivals/{$rival}/items", ['seen_on' => '2027-06-12', 'kind' => 'product', 'name' => 'Rose shampoo 500 ml', 'identifiers' => ['gtin' => '6291041500213']])->assertCreated()->json('data.id');
        $this->say('POST', "rivals/{$rival}/items/{$item}/prices", ['seen_on' => '2027-06-12', 'kind' => 'list', 'amount' => '4.000', 'currency' => 'KWD', 'place' => 'KW', 'tax' => 'included', 'shipping' => 'extra'])->assertSuccessful();

        // 2.500 for 250 ml is 1.000 for 100 ml, and 4.000 for 500 ml is 0.800: a fifth less.
        $row = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0');
        $this->assertNull($row['why_no_price']);
        $this->assertSame(['1.000', '0.800', '-20.0'], [$row['cells'][0]['pair']['ours']['amount'], $row['cells'][0]['pair']['theirs']['amount'], $row['cells'][0]['pair']['percent']]);
        // Three were sold for 6 altogether: customers paid 2 on average, which is not what is asked.
        $this->assertSame(0, bccomp('2', (string) $row['realized'][0]['figure']['value'], 6), json_encode($row['realized']));
    }

    #[Test]
    public function products_an_offer_was_joined_to_are_known_without_another_version(): void
    {
        $offer = $this->say('POST', 'offers', ['kind' => 'product', 'name' => 'Rose shampoo'])->assertCreated()->json('data.id');
        $this->approves();
        $read = fn (): array => $this->unattended($this->ours, function (): array {
            $who = app(CompanyKnowledge::class)->of($this->ours);

            return [$who->version, $who->digest, $who->offers()[0]->value['product_ids'] ?? null];
        });
        [$version, $digest, $none] = $read();
        $this->assertNull($none);

        $row = $this->sold($offer);
        $this->assertSame([$version, $digest, [$row]], $read());
        // The number of it in another account is another thing.
        $this->unattended($this->ours, fn () => StrategyOffer::query()->whereKey($offer)->update(['links' => [['of' => 'product', 'account' => $this->books['theirs']->odoo_connection_id, 'number' => 999999]]]));
        $this->assertNull($read()[2]);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: array{0: string|null, 1: string|null, 2: string|null, 3: string|null}}> what a profile says, where the company sells, and what is compared: amount, place, period, measure */
    public static function offers(): array
    {
        $asks = static fn (string $price, ?string $country = null, array $more = []): array => ['price' => $price, 'currency' => 'KWD', 'country' => $country, 'on' => '2027-06-01', ...$more];

        return [
            'the price of the first country it sells in' => [['kind' => 'product', 'published' => [$asks('3', 'AE'), $asks('2', 'KW'), $asks('1')]], ['KW', 'AE'], ['2', 'KW', null, null]],
            'then the one of no country' => [['kind' => 'product', 'published' => [$asks('3', 'AE'), $asks('1')]], ['KW'], ['1', null, null, null]],
            'a price in dispute is none' => [['kind' => 'product', 'published' => [['price' => null, 'currency' => 'KWD', 'country' => 'KW', 'on' => '2027-06-01', 'standing' => 'conflicting']]], ['KW'], [null, null, null, null]],
            'a plan of every month' => [['kind' => 'plan', 'period' => ['every' => 1, 'unit' => 'month'], 'published' => [$asks('5')]], [], ['5', null, 'month', null]],
            'three months are a quarter' => [['kind' => 'plan', 'period' => ['every' => 3, 'unit' => 'month'], 'published' => [$asks('5')]], [], ['5', null, 'quarter', null]],
            'twelve months are a year' => [['kind' => 'plan', 'period' => ['every' => 12, 'unit' => 'month'], 'published' => [$asks('5')]], [], ['5', null, 'year', null]],
            'the period of the price where the plan names none' => [['kind' => 'plan', 'published' => [$asks('5', more: ['per' => 'شهر'])]], [], ['5', null, 'month', null]],
            'a price for each user is one for one of them' => [['kind' => 'plan', 'period' => ['every' => 1, 'unit' => 'month'], 'published' => [$asks('5', more: ['per' => 'user'])]], [], ['5', null, 'month', 'seats 1']],
            'a price for a kilo is no price of a jar' => [['kind' => 'product', 'pack' => '250 g', 'published' => [$asks('5', more: ['per' => 'kg'])]], [], ['5', null, null, 'mass 1000']],
            'a price for each piece is the price of it' => [['kind' => 'product', 'pack' => '250 g', 'published' => [$asks('5', more: ['per' => 'piece'])]], [], ['5', null, null, 'mass 250']],
            'a price for something nobody can measure is none' => [['kind' => 'product', 'published' => [$asks('5', more: ['per' => 'handful'])]], [], [null, null, null, null]],
        ];
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  list<string>  $places
     * @param  array{0: string|null, 1: string|null, 2: string|null, 3: string|null}  $comes
     */
    #[Test]
    #[DataProvider('offers')]
    public function what_the_profile_says_of_a_price_is_read_for_what_it_is(array $says, array $places, array $comes): void
    {
        $price = OurOffer::of(new Statement('offer:1', ['name' => 'Rose', ...$says], Standing::OWNER_STATED, on: '2027-06-01'), places: $places)?->price;

        $this->assertSame($comes, $price === null ? [null, null, null, null] : [
            rtrim(rtrim($price->amount->toDecimalString(), '0'), '.'), $price->place, $price->period, $price->measure === null ? null : $price->measure->kind.' '.$price->measure->amount,
        ]);
    }

    #[Test]
    public function an_offer_goes_by_the_brand_the_register_names(): void
    {
        $brand = $this->say('POST', 'brands', ['name' => 'Rosalie'])->assertCreated()->json('data.id');
        $this->say('POST', 'offers', ['kind' => 'product', 'name' => 'Rose shampoo', 'strategy_brand_id' => $brand])->assertCreated();
        $this->approves();

        $this->assertSame(['Rosalie'], array_values($this->unattended($this->ours, fn (): array => array_map(static fn (OurOffer $one): ?string => $one->brand, app(OurOffers::class)->of(app(CompanyKnowledge::class)->of($this->ours))))));
    }

    /** Three of it went out for 6.000 altogether, under the number the books have for it. @return int its row here */
    private function sold(int $offer): int
    {
        $books = $this->mirror('ours');
        $number = $books->product('Rose shampoo');
        $books->order('S/1', '2027-05-10', [['product' => $number, 'subtotal' => '6.000', 'ordered' => '3']]);
        DB::statement('UPDATE sales_order_items i SET product_id = p.id FROM products p WHERE p.odoo_connection_id = i.odoo_connection_id AND p.odoo_id = i.product_odoo_id');
        $this->unattended($this->ours, fn () => StrategyOffer::query()->whereKey($offer)->update(['links' => [['of' => 'product', 'account' => (int) $books->company->odoo_connection_id, 'number' => $number]]]));

        return (int) DB::table('products')->where('odoo_connection_id', $books->company->odoo_connection_id)->where('odoo_id', $number)->value('id');
    }

    private function approves(): void
    {
        $this->say('POST', 'profile/versions', ['seal' => $this->say('GET', 'profile/draft')->assertOk()->json('data.seal')])->assertCreated();
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where, array $with = []): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, '/api/v1/strategy/companies/'.$this->ours->id.'/'.$where, $with);
    }
}
