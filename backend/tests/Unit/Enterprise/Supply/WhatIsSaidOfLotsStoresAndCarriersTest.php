<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Supply;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Bought;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Terms;
use App\Domain\Intelligence\Supply\CarrierCell;
use App\Domain\Intelligence\Supply\CarrierCompare;
use App\Domain\Intelligence\Supply\Concentration;
use App\Domain\Intelligence\Supply\Expiry;
use App\Domain\Intelligence\Supply\LotLying;
use App\Domain\Intelligence\Supply\LotOutlook;
use App\Domain\Intelligence\Supply\StoreHolds;
use App\Domain\Intelligence\Supply\SupplierScore;
use App\Domain\Intelligence\Supply\WhereToKeep;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every number here was reckoned by hand. */
final class WhatIsSaidOfLotsStoresAndCarriersTest extends TestCase
{
    #[Test]
    public function the_lot_that_ends_first_goes_first_and_what_the_days_do_not_carry_is_left(): void
    {
        $told = Expiry::of([
            new LotLying('late', '500', '500', '2026-12-31'), new LotLying('none', '30', '30', null), new LotLying('first', '100', '100', '2026-06-11'), new LotLying('second', '200', '150', '2026-07-01'), new LotLying('over', '7', '7', '2026-05-31'),
        ], '6', '2026-06-01');

        $this->assertSame(['over', 'first', 'second', 'late', 'none'], array_map(static fn (LotOutlook $one): string => $one->lot->key, $told));
        // Ten days at 6 are 60 of 100. Thirty days are 180: 60 of them went from the first lot, whose other 40 end before their turn, so 120 of its 150 free ones go.
        $this->assertSame(['60', '40'], [(string) $told[1]->sold->value, (string) $told[1]->left->value]);
        $this->assertSame(['120', '30'], [(string) $told[2]->sold->value, (string) $told[2]->left->value]);
        $this->assertSame([LotOutlook::EXPIRED, LotOutlook::LEFT_OVER, LotOutlook::LEFT_OVER, LotOutlook::FINE, LotOutlook::NO_DAY], array_map(static fn (LotOutlook $one): string => $one->state, $told));
        // What is over is never sold and has no turn; one without a day comes last and nothing is promised of it.
        $this->assertSame([null, '0', '7'], [$told[0]->turn, (string) $told[0]->sold->value, (string) $told[0]->left->value]);
        $this->assertNull($told[4]->left->value);
    }

    #[Test]
    public function pieces_that_end_unsold_take_no_day_from_the_next_lot(): void
    {
        $told = Expiry::of([new LotLying('tomorrow', '1000', '1000', '2026-06-02'), new LotLying('next', '100', '100', '2026-12-01')], '5', '2026-06-01');

        $this->assertSame([['5', '995'], ['100', '0']], array_map(static fn (LotOutlook $one): array => [(string) $one->sold->value, (string) $one->left->value], $told));
        $this->assertSame(LotOutlook::FINE, $told[1]->state);
    }

    #[Test]
    public function on_its_last_day_a_lot_is_still_good_and_without_a_pace_nothing_is_said_of_what_is_left(): void
    {
        [$one] = Expiry::of([new LotLying('a', '10', null, '2026-06-01')], null, '2026-06-01');
        $this->assertSame([LotOutlook::SOON, 0, null], [$one->state, $one->daysLeft, $one->left->value]);
    }

    #[Test]
    public function a_store_gives_only_what_it_does_not_need_itself_and_the_way_there_is_counted(): void
    {
        $told = WhereToKeep::of([
            new StoreHolds('north', '20', '5', 14, 60, 2), new StoreHolds('south', '100', '1', 14, 30), new StoreHolds('east', '12', '1', 14, 30, 1, '2'), new StoreHolds('silent', '900', null, 14, 30),
        ]);

        // North has 4 days left, sells 10 on the way and needs 70: 60. South keeps 30 of its 100 and can give 70.
        // East has 11 when they come and needs 14: 3, and has room for 2.
        $this->assertSame([['from' => 'south', 'to' => 'north', 'pieces' => '60', 'lasts' => 4], ['from' => 'south', 'to' => 'east', 'pieces' => '2', 'lasts' => 12]], $told['moves']);
        $this->assertSame(['silent'], $told['silent']);
    }

    #[Test]
    public function how_much_hangs_on_one_is_told_of_what_was_bought_and_not_of_nothing(): void
    {
        $told = Concentration::of(['a' => '60', 'b' => '25', 'c' => '15', 'd' => '0']);
        $this->assertSame(['a', '60.0000', 2, 3], [$told['first'], (string) $told['share']->value, $told['makes_most'], $told['of']]);
        $this->assertSame(Unavailable::NO_ACTIVITY, Concentration::of(['a' => '0'])['share']->reason);
    }

    #[Test]
    public function a_score_rests_on_enough_cases_and_says_which_part_it_does_not_know(): void
    {
        $part = static fn (int $cases, string $good, string $all): array => ['cases' => $cases, 'good' => $good, 'all' => $all];
        $told = SupplierScore::of(['price' => $part(6, '80', '100'), 'fulfilment' => $part(6, '90', '100'), 'reliability' => $part(6, '3', '6'), 'quality' => $part(4, '4', '4')]);

        // (80 + 90 + 50) / 3; four cases of quality say nothing yet.
        $this->assertSame(['73.3', 75, null], [(string) $told['score']->value, $told['weighs'], $told['parts']['quality']->of]);
        $this->assertStringContainsString('75 of a hundred', (string) $told['score']->basis);
        $this->assertSame('62.0', (string) SupplierScore::of(['price' => $part(5, '80', '100'), 'reliability' => $part(5, '50', '100')], ['quality' => 0, 'price' => 40, 'fulfilment' => 0, 'reliability' => 60])['score']->value);
        // One brilliant part of four is no judgement of a supplier.
        $this->assertNull(SupplierScore::of(['price' => $part(500, '100', '100')])['score']->value);
    }

    #[Test]
    public function a_carrier_with_nine_parcels_is_not_laid_beside_one_with_nine_thousand(): void
    {
        $cell = static fn (int $closed, int $delivered, string $cost, string $country = 'KW'): CarrierCell => new CarrierCell('next_day', $country, 'kg_1', false, $closed, $closed, $delivered, $closed - $delivered, priced: $closed, cost: $cost);

        $few = CarrierCompare::of([$cell(9, 9, '9')], [$cell(9_000, 8_100, '18000')]);
        $this->assertSame(['few', [9, 9_000], null, null], [$few['why'], $few['of'], $few['one']['delivered']->value, $few['other']['cost']->value]);

        $this->assertSame('country', CarrierCompare::of([$cell(900, 810, '900')], [$cell(9_000, 8_100, '18000', 'SA')])['why']);
    }

    #[Test]
    public function each_kind_counts_alike_on_both_sides_and_what_came_back_was_paid_for_too(): void
    {
        $cell = static fn (string $weight, int $closed, int $delivered, string $cost): CarrierCell => new CarrierCell('next_day', 'KW', $weight, false, $closed, $closed, $delivered, $closed - $delivered, priced: $closed, cost: $cost);
        // The first carrier got the light ones, the other the heavy ones. Kind by kind both bring nine and five of ten.
        $told = CarrierCompare::of([$cell('light', 900, 810, '810'), $cell('heavy', 100, 50, '100')], [$cell('light', 100, 90, '90'), $cell('heavy', 900, 450, '900')]);

        $this->assertSame([null, 2, [1_000, 1_000]], [$told['why'], $told['kinds'], $told['parcels']]);
        $this->assertSame(['70.000000', '70.000000'], [(string) $told['one']['delivered']->value, (string) $told['other']['delivered']->value]);
        // 1 for a light one that arrived, 2 for a heavy one of which every second came back.
        $this->assertSame(['1.500000', '1.500000'], [(string) $told['one']['cost']->value, (string) $told['other']['cost']->value]);
        $this->assertSame(Unavailable::DATA_NOT_AVAILABLE, $told['one']['days']->reason);
    }

    #[Test]
    public function a_lower_price_is_asked_for_only_where_the_same_quantity_had_it(): void
    {
        $buy = static fn (string $on, string $pieces, string $price, string $currency = 'KWD', string $state = 'received'): Purchase => new Purchase(1, 'source:1', $on, $on, 's', 'Invented mill', $state, $on, null, null, $currency, null, [['article' => 'a', 'name' => 'ABC', 'sku' => 'ABC', 'ordered' => $pieces, 'received' => $pieces, 'price' => $price]], null);
        $told = Bought::of([$buy('2026-05-01', '100', '1.200'), $buy('2026-04-01', '1000', '0.900'), $buy('2026-03-01', '100', '1.000'), $buy('2026-02-01', '100', '0.100', state: 'cancelled'), $buy('2026-02-01', '100', '0.500', 'USD')]);

        $this->assertCount(2, $told, 'Two currencies are two stories.');
        $this->assertSame(['1.000', '20.000', 'as_before'], [$told[0]['ask']['price'], $told[0]['ask']['saves'], $told[0]['ask']['kind']]);
        $this->assertSame([['from' => '100', 'price' => '1.200', 'times' => 2], ['from' => '1000', 'price' => '0.900', 'times' => 1]], $told[0]['steps']);
    }

    /** 40 at 1.000 and 60 at 1.500 in one order are 100 at 1.300. The time before is the order before it. */
    #[Test]
    public function an_article_on_two_lines_of_an_order_was_bought_once(): void
    {
        $line = static fn (string $pieces, string $price): array => ['article' => 'a', 'name' => 'ABC', 'ordered' => $pieces, 'received' => $pieces, 'refused' => null, 'price' => $price];
        $order = static fn (string $on, array $lines): Purchase => new Purchase(1, 'source:1', $on, $on, 's', 'Invented mill', 'received', $on, null, null, 'KWD', null, $lines, null);
        [$told] = Bought::of([$order('2026-05-01', [$line('40', '1.000'), $line('60', '1.500')]), $order('2026-04-01', [$line('100', '1.250')])]);

        $this->assertSame([2, '1.3', '100', '1.250'], [$told['times'], $told['last']['price'], $told['last']['pieces'], $told['before']['price']]);
    }

    #[Test]
    public function a_term_says_which_bills_the_seller_bears_and_an_unknown_one_says_none(): void
    {
        $this->assertSame([['freight', 'insurance'], [], [], []], array_map(Terms::ofTheSeller(...), ['cif', 'EXW', 'whatever', null]));
        $this->assertSame(['freight', 'duty'], Terms::ofTheSeller('DDP Kuwait'));
    }
}
