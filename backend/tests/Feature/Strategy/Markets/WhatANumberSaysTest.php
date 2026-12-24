<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** What stands for a market where several numbers were written down, and which of them are laid beside each other. */
final class WhatANumberSaysTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    private const YEAR = ['about_from' => '2026-01-01', 'about_to' => '2026-12-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
    }

    #[Test]
    public function what_was_counted_stands_before_what_is_supposed_or_is_to_come_and_a_guess_in_a_score_is_called_one(): void
    {
        $this->weAre($this->ours);
        [$kuwait, $oman, $qatar] = [$this->named('KW'), $this->named('OM'), $this->named('QA')];
        $size = fn (int $market, string $value, array $with = []) => $this->known($market, ['measure' => 'market_size', 'definition' => 'Retail sales of care', 'value' => $value, 'currency' => 'KWD', 'basis' => 'observed', 'source_name' => 'Office', ...self::YEAR, ...$with])->assertCreated();
        $size($kuwait, '100');
        $size($oman, '200');
        $size($kuwait, '900', ['basis' => 'assumed', 'about_from' => '2029-01-01', 'about_to' => '2029-12-31']);
        $size($kuwait, '800', ['basis' => 'assumed']);
        $size($kuwait, '700', ['basis' => 'quoted', 'nature' => 'estimate']);
        $size($qatar, '300', ['basis' => 'assumed']);

        $this->say('GET', "markets/{$kuwait}")->assertJsonCount(1, 'data.numbers')->assertJsonCount(1, 'data.numbers.0.facts')->assertJsonPath('data.numbers.0.facts.0.value', '100');
        $of = $this->compared();
        // 100, 200 and 300 lie at nought, in the middle and at a hundred.
        $this->assertSame(['0.00', '50.00', '100.00'], array_map(fn (int $id): ?string => self::part($of[$id], 'size')['value'], [$kuwait, $oman, $qatar]));
        $this->assertSame([[], [], ['size']], [$of[$kuwait]['assumed_parts'], $of[$oman]['assumed_parts'], $of[$qatar]['assumed_parts']]);
    }

    #[Test]
    public function two_things_that_were_counted_are_two_numbers_and_one_source_that_says_something_new_has_corrected_itself(): void
    {
        $this->weAre($this->ours);
        $market = $this->named('KW');
        $people = fn (string $value, string $what, string $from) => $this->known($market, ['measure' => 'population', 'value' => $value, 'definition' => $what, 'source_name' => $from, ...self::YEAR])->assertCreated();
        $people('12', 'People', 'Office');
        $people('4', 'Women over 15', 'Office');
        $days = fn (string $value, string $on, string $from) => $this->known($market, ['measure' => 'delivery_days', 'value' => $value, 'definition' => 'To the door', 'seen_on' => $on, 'source_name' => $from])->assertCreated();
        $days('9', '2027-01-05', 'Post');
        $days('3', '2027-06-10', 'Post');
        $told = fn (): array => array_map(static fn (array $one): array => [$one['measure']['value'], $one['sources_disagree'], array_column($one['facts'], 'value')], $this->say('GET', "markets/{$market}")->json('data.numbers'));
        $this->assertSame([['population', false, ['12']], ['population', false, ['4']], ['delivery_days', false, ['3']]], $told());

        // Another source that says something else of the same thing is a disagreement.
        $days('5', '2027-06-01', 'Carrier');
        $this->assertSame(['delivery_days', true, ['3', '5']], $told()[2]);
    }

    #[Test]
    public function prices_and_costs_are_laid_beside_each_other_only_where_somebody_said_of_what_and_it_is_the_same(): void
    {
        $this->weAre($this->ours);
        [$kuwait, $oman] = [$this->named('KW'), $this->named('OM')];
        $price = fn (int $market, string $value, array $with) => $this->known($market, ['measure' => 'price_level', 'value' => $value, 'currency' => 'KWD', 'basis' => 'observed', 'source_name' => 'Shop', ...$with]);
        $price($kuwait, '5', [])->assertUnprocessable()->assertJsonPath('problems', ['price_needs_what_was_priced']);
        $price($kuwait, '5', ['names' => ['Coffee beans 1 kg']])->assertCreated();
        $price($oman, '40', ['names' => ['Car tyres']])->assertCreated();
        $this->known($kuwait, ['measure' => 'entry_cost', 'value' => '10', 'currency' => 'KWD'])->assertCreated();
        $this->known($oman, ['measure' => 'entry_cost', 'value' => '20', 'currency' => 'KWD'])->assertCreated();

        $of = $this->compared();
        $this->assertSame([null, 'It counts something else, or is of another time than in the other markets.'], [self::part($of[$oman], 'prices')['value'], self::part($of[$oman], 'prices')['missing']['text']]);
        $this->assertSame([null, 'Nobody said what it counts, so it cannot be laid beside another number.'], [self::part($of[$oman], 'entry')['value'], self::part($of[$oman], 'entry')['missing']['text']]);

        $price($oman, '7', ['names' => ['Coffee beans 1 kg']])->assertCreated();
        $of = $this->compared();
        $this->assertSame(['0.00', '100.00'], [self::part($of[$kuwait], 'prices')['value'], self::part($of[$oman], 'prices')['value']]);
    }

    #[Test]
    public function the_prices_seen_for_an_offer_are_those_of_the_same_goods_in_the_same_pack_and_none_that_is_supposed(): void
    {
        $offer = static fn (string $name, string $price): array => ['name' => $name, 'kind' => 'product', 'category' => 'Coffee', 'published' => [['price' => $price, 'currency' => 'KWD', 'country' => 'KW', 'on' => '2027-06-01']]];
        $this->weAre($this->ours, offers: ['offer:coffee' => $offer('Coffee beans 1 kg', '6'), 'offer:rice' => $offer('Rice 10 kg', '6')]);
        $market = $this->named('KW');
        $seen = fn (string $name, string $value, array $with = []) => $this->known($market, ['measure' => 'price_level', 'names' => [$name], 'value' => $value, 'currency' => 'KWD', 'basis' => 'observed', 'source_name' => 'Shop '.$value, ...$with])->assertCreated();
        $seen('Coffee beans 1kg', '5');
        $seen('coffee beans, 1.0 KG', '7');
        $seen('Coffee capsule', '0.2');
        $seen('Coffee beans 1 kg', '90', ['basis' => 'assumed']);
        $seen('Coffee beans 250 g', '2', ['offer_key' => 'offer:coffee']);
        $seen('Rice 1 kg', '0.8');

        $of = collect($this->say('GET', "markets/{$market}/offers")->json('data'))->keyBy('offer.key');
        $this->assertSame(['low' => '5', 'middle' => '6', 'high' => '7', 'seen' => 2, 'assumed' => 1], array_intersect_key($of['offer:coffee']['prices'], array_flip(['low', 'middle', 'high', 'seen', 'assumed'])));
        $this->assertSame('within', $of['offer:coffee']['ours']['stands']['value']);
        // Six for ten kilos is not above eight tenths for one.
        $this->assertSame([null, null], [$of['offer:rice']['prices'], $of['offer:rice']['ours']['stands']]);
        $this->say('POST', "markets/{$market}/margins", ['offer_key' => 'offer:coffee', 'costs' => [['name' => 'One bag', 'amount' => '6', 'currency' => 'KWD', 'basis' => 'assumed']]])->assertOk()
            ->assertJsonPath('data.tried.0.price', '5')->assertJsonPath('data.tried.0.covers_the_cost', false)->assertJsonPath('data.tried.2.covers_the_cost', true);
    }

    #[Test]
    public function markets_stand_in_the_order_of_the_points_that_are_sure_and_nothing_missing_lifts_one(): void
    {
        $this->weAre($this->ours, offers: ['offer:cream' => ['name' => 'Rose cream', 'kind' => 'product']]);
        [$kuwait, $oman] = [$this->named('KW'), $this->named('OM')];

        foreach (['market_size' => ['100', '200'], 'market_growth' => ['5', '5'], 'income_per_head' => ['120', '100'], 'internet_users' => ['90', '90']] as $measure => $values) {
            foreach ([$kuwait, $oman] as $at => $market) {
                $this->known($market, ['measure' => $measure, 'value' => $values[$at], 'definition' => 'Same', ...self::YEAR, ...(in_array($measure, ['market_size', 'income_per_head'], true) ? ['currency' => 'KWD'] : [])])->assertCreated();
            }
        }

        $this->known($kuwait, ['topic' => 'demand', 'names' => ['Rose cream'], 'text' => 'Asked for at a fair'])->assertCreated();
        $data = $this->say('GET', 'market-comparison')->assertOk()->json('data');
        $of = collect($data['markets'])->keyBy('market.id');

        // Oman: 100 x 20, 50 x 10, 0 x 10, 50 x 5: 2750 of 45, and nobody knows what is asked for there.
        $this->assertSame(['61.11', '45.00', ['least' => '27.50', 'most' => '82.50']], [$of[$oman]['score']['value'], $of[$oman]['score']['coverage'], $of[$oman]['sure']]);
        // Kuwait: 0 x 20, 50 x 10, 100 x 10, 50 x 5, 100 x 15: 3250 of 60.
        $this->assertSame(['54.17', '60.00', ['least' => '32.50', 'most' => '72.50']], [$of[$kuwait]['score']['value'], $of[$kuwait]['score']['coverage'], $of[$kuwait]['sure']]);
        $this->assertSame([$kuwait, $oman], $data['order']);
    }

    /** @return array<int, array<string, mixed>> */
    private function compared(): array
    {
        return collect($this->say('GET', 'market-comparison')->assertOk()->json('data.markets'))->keyBy('market.id')->all();
    }

    /**
     * @param  array<string, mixed>  $market
     * @return array<string, mixed>
     */
    private static function part(array $market, string $key): array
    {
        return array_column($market['score']['parts'], null, 'key')[$key];
    }
}
