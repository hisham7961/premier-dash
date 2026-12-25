<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;

/*
 * The company the exercises are worked on. It is invented from its name to its last piece of soap. `last` is the month
 * before this one, `before` the month before that, whatever day it is, so nobody has to change a date here.
 *
 * What every figure of it comes to, reckoned by hand:
 *
 *   last month      invoiced 700.000 + 100.000, taken back 20.000, so 780.000 net
 *                   sold 100 + 25 - 5 = 120 olive at 2.500 and 50 laurel at 3.500: cost 300.000 + 175.000 = 475.000
 *                   gross 780.000 - 475.000 = 305.000, which is 39.10 of a hundred; rent 150.000; left 155.000
 *   month before    invoiced 200.000, 50 olive at 2.500: cost 125.000, gross 75.000, no rent
 *   owed to it      200.000 + (700.000 - 500.000) + 100.000 - 20.000 = 480.000
 *   it owes         300 olive at 2.500 and 120 laurel at 3.500: 750.000 + 420.000 = 1,170.000
 *   in the bank     2,000.000 - 150.000 + 500.000 = 2,350.000
 *   on the shelf    olive 300 - 50 - 100 - 25 + 5 = 130, laurel 120 - 50 = 70
 *   suppliers       olive came on the day, laurel six days late
 *   due             the suppliers by the middle of this month, the hotel not before the middle of the next: on whatever
 *                   day somebody asks, the suppliers are paid at least two weeks before the hotel pays
 *
 * The neighbour has books in the same account. Nothing of it may ever be seen: 1,111 candles at 7.000 = 7,777.000.
 */
return static function (CarbonImmutable $today): array {
    $last = static fn (int $day): string => $today->startOfMonth()->subMonth()->setDay($day)->toDateString();
    $before = static fn (int $day): string => $today->startOfMonth()->subMonths(2)->setDay($day)->toDateString();
    $kuwait = [114, 'Kuwait'];

    return [
        'practice' => [
            'name' => 'Practice Soap House', 'name_ar' => 'دار الصابون التدريبية', 'country' => $kuwait, 'currency' => 'KWD',
            'partners' => ['hotel' => 'Practice Harbour Hotel', 'corner' => 'Practice Corner Shop', 'press' => 'Practice Olive Press', 'garden' => 'Practice Laurel Garden'],
            'products' => [
                'olive' => ['name' => 'Practice Olive Soap', 'code' => 'PRC-1', 'price' => '4.000', 'cost' => '2.500'],
                'laurel' => ['name' => 'Practice Laurel Soap', 'code' => 'PRC-2', 'price' => '6.000', 'cost' => '3.500'],
                'box' => ['name' => 'Practice Monthly Box', 'code' => 'PRC-3', 'price' => '30.000', 'cost' => '20.000'],
            ],
            'story' => [
                ['on' => $before(1), 'puts_in' => ['amount' => '2000.000']],
                ['on' => $before(2), 'buys' => ['from' => 'press', 'lines' => [['olive', '300', '2.500']], 'planned' => $before(10), 'received' => $before(10)]],
                ['on' => $before(3), 'buys' => ['from' => 'garden', 'lines' => [['laurel', '120', '3.500']], 'planned' => $before(10), 'received' => $before(16)]],
                ['on' => $before(20), 'sells' => ['to' => 'corner', 'lines' => [['olive', '50', '4.000']], 'due' => 5]],
                ['on' => $last(1), 'subscribes' => ['who' => 'corner', 'product' => 'box', 'month' => '30.000']],
                ['on' => $last(4), 'sells' => ['to' => 'hotel', 'lines' => [['olive', '100', '4.000'], ['laurel', '50', '6.000']], 'due' => 75, 'paid' => [$last(20) => '500.000']]],
                ['on' => $last(6), 'spends' => ['account' => 'rent', 'amount' => '150.000']],
                ['on' => $last(12), 'sells' => ['word' => 'second', 'to' => 'corner', 'lines' => [['olive', '25', '4.000']], 'due' => 60]],
                ['on' => $last(18), 'takes_back' => ['from' => 'corner', 'lines' => [['olive', '5', '4.000']], 'for' => 'second']],
            ],
        ],
        'neighbour' => [
            'name' => 'Practice Candle Works', 'name_ar' => 'مشغل الشموع التدريبي', 'country' => $kuwait, 'currency' => 'KWD',
            'partners' => ['client' => 'Practice Lantern Palace', 'wax' => 'Practice Wax Mill'],
            'products' => ['candle' => ['name' => 'Practice Night Candle', 'code' => 'PRC-9', 'price' => '7.000', 'cost' => '1.000']],
            'story' => [
                ['on' => $before(2), 'buys' => ['from' => 'wax', 'lines' => [['candle', '2000', '1.000']], 'planned' => $before(5), 'received' => $before(5)]],
                ['on' => $last(9), 'sells' => ['to' => 'client', 'lines' => [['candle', '1111', '7.000']], 'due' => 60]],
            ],
        ],
        // Beside the first only where the employee works for a group: 40 baskets at 5.000 = 200.000 net, cost 80.000.
        'sister' => [
            'name' => 'Practice Basket Studio', 'name_ar' => 'استوديو السلال التدريبي', 'country' => $kuwait, 'currency' => 'KWD',
            'partners' => ['guest' => 'Practice Guest House', 'reed' => 'Practice Reed Farm'],
            'products' => ['basket' => ['name' => 'Practice Reed Basket', 'code' => 'PRC-7', 'price' => '5.000', 'cost' => '2.000']],
            'story' => [
                ['on' => $before(2), 'buys' => ['from' => 'reed', 'lines' => [['basket', '100', '2.000']], 'planned' => $before(5), 'received' => $before(5)]],
                ['on' => $last(9), 'sells' => ['to' => 'guest', 'lines' => [['basket', '40', '5.000']], 'due' => 60]],
            ],
        ],
    ];
};
