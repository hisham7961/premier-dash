<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\StrategyItemMatch;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** Our offers beside those of competitors, from naming one to the figure in the table. */
final class SideBySideTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;

    private const SHAMPOO = ['name' => 'Rose shampoo 250 ml', 'brand' => 'Rosalie', 'category' => 'Shampoo', 'gtin' => '6291041500213', 'price' => ['amount' => '2.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
    }

    #[Test]
    public function the_same_article_is_found_by_its_number_and_compared_at_its_list_price(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Shampoo Rose, 250ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-12', '1.800');
        // What it costs for a time is no list price and does not take its place.
        $this->asks($quay, $item, '2027-06-12', '1.500', ['kind' => 'offer', 'valid_until' => '2027-06-30']);

        $cell = $this->say('GET', 'rival-comparisons')->assertOk()->assertJsonPath('data.rows.0.offer.size.said.text', '250 ml')->json('data.rows.0.cells.0');
        $this->assertSame(['compares', 'exact', 'suggested'], [$cell['state'], $cell['match']['verdict']['value'], $cell['match']['state']['value']]);
        $this->assertSame(['0.800', '0.720', '-10.0'], [$cell['pair']['ours']['amount'], $cell['pair']['theirs']['amount'], $cell['pair']['percent']]);
        $this->assertSame(['list', 'offer'], array_keys($cell['item']['prices']));
        $this->assertContains('strategy_rivals.compare.nobody_looked_at_the_match', array_column($cell['limits'], 'key'));
        $this->say('GET', 'rival-comparisons?price=offer')->assertOk()->assertJsonPath('data.rows.0.cells.0.pair.percent', '-25.0');

        // One price is no middle of a market.
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.among.middle', null)->assertJsonPath('data.rows.0.among.why_none.key', 'strategy_rivals.compare.too_few');
    }

    #[Test]
    public function three_that_compare_show_where_we_stand_and_one_far_off_does_not_count(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);

        foreach (['Quay Goods' => '1.800', 'Dune Care' => '2.200', 'Palm Shop' => '2.500', 'Cape Store' => '25.000'] as $name => $amount) {
            $rival = $this->named($name);
            $this->asks($rival, $this->shows($rival, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]), '2027-06-12', $amount);
        }

        // The middle of 0.720, 0.880 and 1.000 for 100 ml is 0.880. Ours is 0.800: 9.1 percent below.
        $among = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0.among');
        $this->assertSame([3, '0.880', '-9.1'], [$among['counted'], $among['middle']['amount'], $among['percent']]);
    }

    #[Test]
    public function whoever_has_something_beside_ours_stands_before_those_who_have_nothing(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);

        foreach (['Amber Shop', 'Birch Shop', 'Cedar Shop', 'Dune Shop', 'Elm Shop'] as $name) {
            $this->named($name);
        }

        $last = $this->named('Zephyr Shop');
        $this->asks($last, $this->shows($last, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]), '2027-06-12', '1.800');
        $told = $this->say('GET', 'rival-comparisons')->assertOk()->assertJsonPath('data.rows.0.cells.0.state', 'compares');
        $this->assertSame(['Zephyr Shop', 'Amber Shop', 'Birch Shop', 'Cedar Shop', 'Dune Shop'], $told->json('data.rivals.*.name'));
        $this->assertCount(6, $told->json('meta.rivals_to_choose'));
    }

    #[Test]
    public function a_price_in_other_money_is_converted_at_the_rate_of_its_day_and_kept_as_it_was(): void
    {
        $this->mirror('ours')->rate('USD', '2027-06-01', '2.5');
        $this->mirror('ours')->rate('USD', '2027-06-14', '4');
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);

        // 5.50 at two and a half to one is 2.200, whatever the rate became later.
        $price = $this->asks($quay, $item, '2027-06-12', '5.50', ['currency' => 'USD'])->json('data');
        $this->assertSame(['5.50', 'USD', '2.200', 'KWD', 11], [$price['amount']['amount'], $price['amount']['currency'], $price['base']['amount'], $price['base']['currency'], $price['rate_age_days']]);
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.pair.percent', '10.0');
    }

    #[Test]
    public function in_a_market_whose_currency_has_no_rate_here_prices_are_compared_in_that_currency(): void
    {
        $there = ['currency' => 'OMR'] + self::SHAMPOO['price'];
        $this->weSell($this->ours, ['offer.shampoo' => ['price' => $there] + self::SHAMPOO]);

        foreach (['Quay Goods' => ['1.800', 'OMR'], 'Dune Care' => ['2.200', 'OMR'], 'Palm Shop' => ['2.500', 'OMR'], 'Cape Store' => ['2.000', 'KWD']] as $name => [$amount, $currency]) {
            $rival = $this->named($name);
            $this->asks($rival, $this->shows($rival, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]), '2027-06-12', $amount, ['currency' => $currency]);
        }

        $row = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0');
        $this->assertSame([3, '0.880', 'OMR', '-9.1'], [$row['among']['counted'], $row['among']['middle']['amount'], $row['among']['middle']['currency'], $row['among']['percent']]);
        // The one that asks in our own money stands apart, since nothing leads from one to the other.
        $apart = array_values(array_filter($row['cells'], static fn (array $cell): bool => $cell['state'] === 'refused'));
        $this->assertSame([1, ['strategy_rivals.compare.no_rate']], [count($apart), array_column($apart[0]['why'], 'key')]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function whatDoesNotCompare(): array
    {
        return [
            'without tax' => [['tax' => 'excluded'], 'tax_differs'],
            'in another country' => [['place' => 'AE'], 'markets_differ'],
            'not seen for long' => [['seen_on' => '2027-04-01'], 'not_seen_lately'],
            'over since' => [['valid_until' => '2027-06-13'], 'no_longer_holds'],
            'not begun' => [['valid_from' => '2027-07-20', 'valid_until' => '2027-07-25'], 'not_yet'],
        ];
    }

    /** @param  array<string, mixed>  $with */
    #[Test]
    #[DataProvider('whatDoesNotCompare')]
    public function what_does_not_compare_says_why_and_shows_no_figure(array $with, string $why): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $day = $with['seen_on'] ?? '2027-06-12';
        $this->asks($quay, $this->shows($quay, $day, ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]), $day, '1.800', $with);

        $cell = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0.cells.0');
        $this->assertSame(['refused', null], [$cell['state'], $cell['pair']]);
        $this->assertContains('strategy_rivals.compare.'.$why, array_column($cell['why'], 'key'));
    }

    #[Test]
    public function a_person_says_what_belongs_together_and_the_reckoning_does_not_take_it_back(): void
    {
        $who = $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO, 'offer.cream' => ['name' => 'Hand cream 75 ml', 'category' => 'Cream']]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);

        $this->say('PUT', 'rival-matches', ['offer' => 'offer.shampoo', 'item' => $item, 'verdict' => 'refused'])->assertStatus(422);
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.shampoo', 'item' => $item, 'verdict' => 'refused', 'because' => 'Another recipe'])->assertOk()->assertJsonPath('data.state.value', 'refused');
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.cream', 'item' => $item, 'verdict' => 'substitute'])->assertOk()->assertJsonPath('data.decided_by', $this->insider->name);
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.none', 'item' => $item, 'verdict' => 'exact'])->assertNotFound();

        $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think($who, now()->addMinute()->toDateTimeImmutable()));
        $this->assertSame(['offer.cream' => 'substitute', 'offer.shampoo' => 'refused'], $this->unattended($this->ours, static fn (): array => StrategyItemMatch::query()->orderBy('offer_key')->pluck('verdict', 'offer_key')->all()));
        $this->assertSame(2, AuditLog::query()->where('action', 'strategy.rival.match_decided')->count());
    }

    #[Test]
    public function a_service_is_compared_only_after_a_person_looked_at_what_it_covers(): void
    {
        $this->weSell($this->ours, ['offer.care' => ['name' => 'Garden care', 'kind' => 'service', 'category' => 'Garden', 'period' => 'month', 'price' => ['amount' => '20.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included']]]);
        $quay = $this->named('Quay Gardens');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Garden care', 'kind' => 'service', 'category' => 'Garden', 'period' => 'month']);
        $this->asks($quay, $item, '2027-06-12', '25.000', ['shipping' => 'unknown']);

        $this->assertContains('strategy_rivals.compare.scope_not_looked_at', array_column($this->say('GET', 'rival-comparisons')->json('data.rows.0.cells.0.why'), 'key'));
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.care', 'item' => $item, 'verdict' => 'exact'])->assertOk();
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.pair.percent', '25.0')->assertJsonPath('data.rows.0.cells.0.pair.basis.value', 'per_month');

        // What was confirmed was the care of a garden, and not what stands under that key now.
        $this->weSell($this->ours, ['offer.care' => ['name' => 'Pool building', 'kind' => 'service', 'category' => 'Garden', 'period' => 'month', 'price' => ['amount' => '20.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included']]]);
        $cell = $this->say('GET', 'rival-comparisons')->json('data.rows.0.cells.0');
        $this->assertSame([null, ['strategy_rivals.compare.scope_changed_since']], [$cell['pair'], array_column($cell['why'], 'key')]);
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.care', 'item' => $item, 'verdict' => 'substitute'])->assertOk()->assertJsonPath('data.look_again', null);
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.pair.percent', '25.0');
    }

    #[Test]
    public function an_article_that_was_confirmed_and_is_another_one_now_is_no_longer_compared(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'category' => 'Shampoo']);
        $this->asks($quay, $item, '2027-06-12', '1.800');
        $this->say('PUT', 'rival-matches', ['offer' => 'offer.shampoo', 'item' => $item, 'verdict' => 'exact'])->assertOk();
        $cell = fn (): array => $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0.cells.0');
        $this->assertSame('-10.0', $cell()['pair']['percent']);
        $kind = function (): string {
            $this->unattended($this->ours, fn () => app(RivalsAtWork::class)->think(app(CompanyKnowledge::class)->of($this->ours), now()->addMinute()->toDateTimeImmutable()));

            return $this->say('GET', 'rivals')->assertOk()->json('data.0.kind.value');
        };
        $this->assertSame('direct', $kind());

        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo classic 250 ml'] + self::SHAMPOO]);
        $this->assertContains('strategy_rivals.compare.changed_since', array_column($cell()['limits'], 'key'));
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Hand cream 250 ml', 'category' => 'Cream'] + self::SHAMPOO]);
        $this->assertSame([null, ['strategy_rivals.compare.no_longer_alike']], [$cell()['pair'], array_column($cell()['why'], 'key')]);
        // Nor does it make them a direct competitor any longer.
        $this->assertNotSame('direct', $kind());
    }

    #[Test]
    public function one_letter_tells_two_articles_of_a_brand_apart(): void
    {
        $this->weSell($this->ours, ['offer.vitamin' => ['name' => 'Vitamin C 30 tablets', 'category' => 'Vitamins'] + self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $verdict = function (string $name) use ($quay): array {
            $item = $this->shows($quay, '2027-06-12', ['name' => $name, 'brand' => 'Rosalie', 'category' => 'Vitamins']);
            $match = $this->say('GET', "rivals/{$quay}/items/{$item}")->json('data.matches.0');

            return [$match['verdict']['value'], array_column($match['against'], 'text')];
        };

        $this->assertSame(['exact', []], $verdict('Vitamin C 30 tablets'));
        $this->assertSame('substitute', $verdict('Vitamin D 30 tablets')[0]);
        // Four words of five are alike, and the fifth is what sets them apart.
        $this->weSell($this->ours, ['offer.vitamin' => ['name' => 'Vitamin C strong day formula 30 tablets', 'category' => 'Vitamins'] + self::SHAMPOO]);
        $this->assertSame(['substitute', ['Only one of the two names says: kids.']], $verdict('Vitamin C strong day formula kids 30 tablets'));
    }

    #[Test]
    public function a_plan_for_five_stands_beside_one_for_fifty_by_what_each_user_costs(): void
    {
        $this->weSell($this->ours, ['offer.plan' => ['name' => 'Team plan', 'kind' => 'plan', 'period' => 'month', 'size' => '50 users', 'price' => ['amount' => '50.000', 'currency' => 'KWD', 'on' => '2027-06-10', 'place' => 'OM', 'tax' => 'included']]]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Team plan', 'kind' => 'plan', 'period' => 'month', 'size' => '5 users']);
        $this->asks($quay, $item, '2027-06-12', '10.000', ['shipping' => 'unknown']);

        $cell = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0.cells.0');
        $this->assertSame(['1.000', '2.000', '100.0', 'For one seat a month'], [$cell['pair']['ours']['amount'], $cell['pair']['theirs']['amount'], $cell['pair']['percent'], $cell['pair']['basis']['label']['text']]);
        $this->assertSame(['Size: yours 50 seats, theirs 5 seats.'], array_column($cell['differences'], 'text'));
    }

    #[Test]
    public function a_price_of_our_country_is_compared_whatever_was_seen_in_another(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-12', '1.800');
        $this->asks($quay, $item, '2027-06-12', '1.700', ['place' => 'KW']);
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.pair.percent', '-10.0');
        $this->asks($quay, $item, '2027-06-14', '1.600', ['place' => 'KW']);
        $this->say('GET', 'rival-comparisons')->assertJsonPath('data.rows.0.cells.0.pair.percent', '-10.0');
    }

    #[Test]
    public function only_what_holds_today_is_on_offer_and_what_is_no_longer_shown_does_not_compare(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $shows = fn (string $name, array $with, string $on = '2027-06-12'): int => tap($this->shows($quay, $on, ['name' => $name]), fn (int $item) => $this->asks($quay, $item, $on, '1.000', ['kind' => 'offer', ...$with]));
        $now = $shows('Lily soap 100 g', []);
        $shows('Fig soap 100 g', ['valid_from' => '2027-07-20']);
        $shows('Oud soap 100 g', ['valid_until' => '2027-06-14']);
        $shows('Mint soap 100 g', [], '2027-01-10');
        $this->assertSame([$now], array_column($this->say('GET', "rivals/{$quay}/items?offers=1")->assertOk()->json('data'), 'id'));

        $item = $this->shows($quay, '2027-06-12', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-12', '1.800');
        $this->unattended($this->ours, static fn () => StrategyRivalItem::query()->whereKey($item)->update(['gone_since' => '2027-06-15']));
        $this->say('GET', 'rival-comparisons?offers[]=offer.shampoo')->assertJsonPath('data.rows.0.cells.0.pair', null)->assertJsonPath('data.rows.0.cells.0.why.0.key', 'strategy_rivals.compare.no_longer_shown');
        $this->say('GET', "rivals/{$quay}/items/{$item}")->assertJsonPath('data.is_by_hand', true);
    }

    #[Test]
    public function what_is_filled_in_of_long_ago_is_history_and_nobody_is_told(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2024-06-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2024-06-01', '10.000');
        $this->asks($quay, $item, '2024-12-01', '5.000');

        $this->say('GET', 'rival-changes?dimension=price')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.percent', '-50.0');
        $this->assertSame(0, Notification::query()->where('type', 'rival_change')->count());
    }

    #[Test]
    public function a_reading_between_two_others_moves_the_change_to_its_day_and_tells_nobody_again(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-05-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-05-01', '2.000');
        $this->asks($quay, $item, '2027-06-14', '1.500');
        $moves = fn (): array => array_map(static fn (array $one): array => [$one['kind'], $one['was_seen_on'], $one['seen_on'], $one['percent']], $this->say('GET', 'rival-changes?dimension=price')->json('data'));

        $this->asks($quay, $item, '2027-06-10', '1.500');
        $this->assertSame([['price_down', '2027-05-01', '2027-06-10', '-25.0']], $moves());

        // 1.800 on 5 June: the fall came in two steps, a tenth and then a sixth.
        $this->asks($quay, $item, '2027-06-05', '1.800');
        $this->assertSame([['price_down', '2027-06-05', '2027-06-10', '-16.7'], ['price_down', '2027-05-01', '2027-06-05', '-10.0']], $moves());
        $this->assertSame(1, Notification::query()->where('type', 'rival_change')->where('user_id', $this->insider->id)->count());
    }

    #[Test]
    public function a_price_that_falls_as_its_tax_becomes_known_is_told_with_that_and_other_terms_are_told_as_such(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-01', '2.000', ['tax' => 'unknown']);
        $this->asks($quay, $item, '2027-06-12', '1.000');
        $this->asks($quay, $item, '2027-06-14', '0.950', ['tax' => 'excluded']);

        [$terms, $fall] = $this->say('GET', 'rival-changes?dimension=price')->assertJsonPath('meta.total', 2)->json('data');
        $this->assertSame(['price_down', '-50.0', 'strategy_rivals.weight.tax_became_known'], [$fall['kind'], $fall['percent'], $fall['because'][0]['key']]);
        $this->assertSame(['price_terms', null], [$terms['kind'], $terms['percent']]);
        $this->assertSame('Quay Goods states the price of Rose shampoo 250 ml on other tax terms: Tax included before, Without tax now.', $terms['said']['text']);
    }

    #[Test]
    public function a_large_move_of_an_article_beside_ours_is_told_once_and_a_reading_that_was_written_stays(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-06-01', ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]);
        $this->asks($quay, $item, '2027-06-01', '2.000');
        $this->asks($quay, $item, '2027-06-14', '1.500');
        $this->asks($quay, $item, '2027-06-14', '1.500');

        $change = $this->say('GET', 'rival-changes?dimension=price')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $this->assertSame(['price_down', '-25.0', 'material', '2027-06-01'], [$change['kind'], $change['percent'], $change['weight']['value'], $change['was_seen_on']]);
        $this->assertSame('Quay Goods lowered the price of Rose shampoo 250 ml by 25%.', $change['said']['text']);

        $told = Notification::query()->where('type', 'rival_change')->get();
        $this->assertSame([1, 1], [$told->where('user_id', $this->insider->id)->count(), $told->where('user_id', $this->owner->id)->count()]);
        $this->say('GET', "rivals/{$quay}/evidence?of=change&id={$change['id']}")->assertOk()->assertJsonCount(1, 'data.rows');

        $this->expectExceptionMessage('strategy_rival_prices');
        DB::transaction(fn () => $this->unattended($this->ours, static fn () => StrategyRivalPrice::query()->first()?->update(['amount' => '9'])));
    }

    /** Prices asked for in one currency are not split by the day from which a rate is known. */
    #[Test]
    public function a_row_and_the_lines_beneath_it_stand_in_one_currency(): void
    {
        $this->mirror('ours')->rate('OMR', '2027-06-10', '1.25');
        $this->weSell($this->ours, ['offer.shampoo' => ['price' => ['currency' => 'OMR', 'on' => '2027-06-12', 'place' => 'OM'] + self::SHAMPOO['price']] + self::SHAMPOO]);
        $asked = ['Quay Goods' => ['1.800', '2027-06-12'], 'Dune Care' => ['2.200', '2027-06-12'], 'Palm Shop' => ['2.500', '2027-06-08'], 'Cape Store' => ['2.300', '2027-06-08']];
        $all = [];

        foreach ($asked as $name => [$amount, $day]) {
            $all[$name] = $this->named($name);
            $this->asks($all[$name], $this->shows($all[$name], $day, ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']]), $day, $amount, ['currency' => 'OMR', 'place' => 'OM']);
        }

        $row = $this->say('GET', 'rival-comparisons')->assertOk()->json('data.rows.0');
        $this->assertSame([4, '0.900', 'OMR', '-11.1'], [$row['among']['counted'], $row['among']['middle']['amount'], $row['among']['middle']['currency'], $row['among']['percent']]);
        $this->assertSame(['OMR'], array_values(array_unique(array_map(static fn (array $cell): string => $cell['pair']['theirs']['currency'], $row['cells']))));
        $line = $this->say('GET', 'rival-comparisons/series?offers[]=offer.shampoo')->assertOk()->json('data');
        $this->assertSame(['0.800', 'OMR'], array_values(array_intersect_key($line['ours_on_basis'], ['amount' => 1, 'currency' => 1])));
        $this->assertEqualsCanonicalizing(['0.720', '0.880', '1.000', '0.920'], array_map(static fn (array $one): string => $one['points'][0]['on_basis']['amount'], $line['lines']));

        // Where every pair of the row reaches the money of the company it stands in that, and what was seen
        // before the first rate stays on the line all the same.
        $only = $this->say('GET', 'rival-comparisons?rivals[]='.$all['Quay Goods'])->json('data.rows.0.cells.0.pair.theirs');
        $this->assertSame(['0.576', 'KWD'], [$only['amount'], $only['currency']]);
        $item = StrategyRivalItem::query()->withoutGlobalScopes()->where('strategy_party_id', $all['Quay Goods'])->value('id');
        $this->asks($all['Quay Goods'], (int) $item, '2027-06-02', '2.000', ['currency' => 'OMR', 'place' => 'OM']);
        $its = $this->say('GET', 'rival-comparisons/series?offers[]=offer.shampoo&rivals[]='.$all['Quay Goods'])->json('data');
        $this->assertSame([['0.800', 'OMR'], ['0.720', 'OMR']], array_map(static fn (array $point): array => [$point['on_basis']['amount'], $point['on_basis']['currency']], $its['lines'][0]['points']));
        $this->assertSame('OMR', $its['ours_on_basis']['currency']);
    }

    #[Test]
    public function the_line_over_time_keeps_what_was_recorded_beside_what_compares(): void
    {
        $this->weSell($this->ours, ['offer.shampoo' => self::SHAMPOO]);
        $quay = $this->named('Quay Goods');
        $item = $this->shows($quay, '2027-05-01', ['name' => 'Rose shampoo 500 ml', 'brand' => 'Rosalie', 'category' => 'Shampoo']);
        $this->asks($quay, $item, '2027-05-01', '3.000');
        $this->asks($quay, $item, '2027-06-12', '3.600');

        $line = $this->say('GET', 'rival-comparisons/series?offers[]=offer.shampoo')->assertOk()->assertJsonPath('data.ours_on_basis.amount', '0.800')->json('data.lines.0');
        $this->assertSame(['3.000', '3.600'], array_column(array_column(array_column($line['points'], 'price'), 'amount'), 'amount'));
        $this->assertSame(['0.600', '0.720'], array_column(array_column($line['points'], 'on_basis'), 'amount'));

        // 2.500 for 500 ml, seen most of a year before ours was stated: too far apart to compare, and still a point of their line.
        $this->asks($quay, $item, '2026-08-01', '2.500');
        $line = $this->say('GET', 'rival-comparisons/series?offers[]=offer.shampoo')->json('data.lines.0');
        $this->assertSame(['0.500', '0.600', '0.720'], array_column(array_column($line['points'], 'on_basis'), 'amount'));
    }
}
