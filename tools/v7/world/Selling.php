<?php

declare(strict_types=1);

namespace World;

/** Orders of the shop and of the marketplace, and what becomes of each: paid, sent, brought, sent back. */
trait Selling
{
    /** When people buy, hour by hour. */
    private const HOURS = [2, 1, 1, 1, 1, 2, 4, 7, 9, 10, 11, 10, 9, 8, 8, 9, 11, 13, 15, 17, 18, 16, 10, 5];

    /** What of ten thousand goes wrong before anything is sent. */
    private const NOT_PAID = 160;

    private const CALLED_OFF = 260;

    private const NOT_TAKEN = 700;

    private const SENT_BACK = 420;

    /** Shop order number of each order that stands in Odoo as well. @var array<int, string> */
    public array $numbersOfTheMirror = [];

    private int $number = 1000;

    private int $marketNumber = 20_000;

    private int $people = 0;

    private int $opens;

    /** @var array<int, int> what is asked for of a hundred, by article */
    private array $wanted = [];

    /** @var array<int, int> */
    private array $prices = [];

    /** @var array<int, list<array<string, mixed>>> orders that stand in Odoo, by day */
    private array $ofTheBooks = [];

    /** @var array<string, int> how often each code was used */
    private array $codes = [];

    /** @var array<string, array{0: string, 1: int, 2: int, 3: int}> name, share of the price, first and last day */
    private array $promotions = [];

    /** @var array<int, int> what was sold of an article today */
    private array $soldToday = [];

    private int $returnsOfTheLot = 0;

    private int $lossOnThePrice = 0;

    private int $soldBelowCost = 0;

    /** @var list<array<string, mixed>> what somebody types into the table by hand */
    private array $typed = [];

    private function openTheShop(): void
    {
        $plan = $this->plan;

        foreach ($plan->products as $at => $one) {
            $this->wanted[$at] = max(1, (int) round(100_000 / sqrt(max(1, $one['price']))));
            $this->prices[$at] = $one['price'];
        }

        foreach ($plan->mirror as $one) {
            $this->ofTheBooks[$this->dayOf($one['at'])][] = $one;
        }

        // The shop opens with an order that went into the books, so that number 1001 can be followed from the shop to the bank.
        $first = $this->ofTheBooks === [] ? $plan->from : min(array_keys($this->ofTheBooks));
        $this->opens = $first <= $plan->from + 31 ? $first : $plan->from;
        $this->promotions['WELCOME10'] = ['A tenth off the first order', 1000, $this->opens, $plan->until];

        for ($day = $plan->from; $day <= $plan->until; $day++) {
            if (Calendar::season($day)[1] === 'white_friday') {
                $code = 'WHITE'.gmdate('Y', $day * 86400);
                $this->promotions[$code] = ['White Friday', 1500, $this->promotions[$code][2] ?? $day, $day];
            }
        }

        $this->fillTheWarehouse();

        foreach (array_keys($plan->products) as $at) {
            $this->offer($at, $this->moment($plan->from, 8));
        }
    }

    /** An article as the shop shows it from a moment on. */
    private function offer(int $at, int $moment, ?int $was = null): void
    {
        $one = $this->plan->products[$at];
        $this->tell('shop', 'listings', 'var-'.($at + 1), $moment, [
            'product_key' => 'prd-'.($at + 1), 'variant_key' => 'var-'.($at + 1), 'sku' => $one['sku'], 'barcode' => $one['barcode'], 'name' => $one['name'], 'brand' => $one['brand'], 'category' => $one['category'],
            'state' => 'live', 'price' => $this->own($this->prices[$at]), 'was_price' => $this->own($was), 'currency' => $this->plan->currency, 'is_tax_inside' => false,
            'stock' => (string) $this->free($at), 'weight_grams' => $one['grams'], 'has_picture' => $at % 9 !== 8, 'has_words' => $at % 7 !== 6,
        ]);
    }

    private function sell(int $day): void
    {
        $chance = Chance::of($this->plan->seed, 'sell', $day);
        $this->soldToday = [];
        $this->changeThePrices($day);
        [$season, $why] = Calendar::season($day);
        $span = max(1, $this->plan->until - $this->plan->from);
        // Fridays sell more on the Gulf, Sundays less; the company grows by some eight tenths over its span.
        $often = $season * [0.92, 0.95, 0.97, 1.02, 1.08, 1.12, 0.94][Calendar::weekday($day)] * (0.7 + 0.6 * ($day - $this->plan->from) / $span);
        $opening = $day === $this->opens ? $this->ofTheBooks[$day][0]['at'] ?? $this->moment($day, 9) : 0;

        if ($day >= $this->opens) {
            $times = array_map(static fn (array $one): array => [$one['at'], $one], $this->ofTheBooks[$day] ?? []);

            for ($left = max($day === $this->opens ? 1 : 0, $chance->about($this->plan->ordersADay * $often)); $left > 0; $left--) {
                $at = $this->moment($day, $chance->one(self::HOURS), $chance->between(0, 3599));
                $times[] = [max($opening + 60 * $left * (int) ($opening > 0), $at), null];
            }

            usort($times, static fn (array $one, array $other): int => $one[0] <=> $other[0]);

            foreach ($times as [$at, $inTheBooks]) {
                $inTheBooks === null ? $this->order($chance, $day, $at, $why) : $this->orderOfTheBooks($chance, $day, $inTheBooks);
            }
        }

        if ($this->has('market')) {
            for ($left = $chance->about($this->plan->ordersADay * 0.16 * $often); $left > 0; $left--) {
                $this->marketOrder($chance, $day, $this->moment($day, $chance->one(self::HOURS), $chance->between(0, 3599)));
            }
        }
    }

    /** Some prices go up once in a while; one is set below what the article cost, for a week. */
    private function changeThePrices(int $day): void
    {
        $chance = Chance::of($this->plan->seed, 'price', $day);

        foreach (array_keys($this->prices) as $at) {
            if ($chance->hits(18) && $at > 0 && $day > $this->plan->from + 20 && $day < $this->ago(45)) {
                $was = $this->prices[$at];
                $this->prices[$at] = intdiv(Money::share($was, 10_600) + 24, 50) * 50;
                $this->offer($at, $this->moment($day, 7), $was);
            }
        }

        if (! $this->plan->trades) {
            return;
        }

        $at = $this->stories->article('below_cost');
        $cost = $this->plan->products[$at]['cost'];

        if ($day === $this->ago(Stories::BELOW_COST[0])) {
            $was = $this->prices[$at];
            $this->prices[$at] = Money::share($cost, 9_000);
            $this->promotions['WEEKOFCARE'] = ['A week of care', max(1, 10_000 - intdiv($this->prices[$at] * 10_000, $was)), $day, $this->ago(Stories::BELOW_COST[1])];
            $this->offer($at, $this->moment($day, 7), $was);
            $this->stories->keep('below_cost.was', $was);
        } elseif ($day === $this->ago(Stories::BELOW_COST[1]) + 1) {
            $this->prices[$at] = $this->stories->kept('below_cost.was');
            $this->offer($at, $this->moment($day, 7));
            $this->stories->tell('below_cost', [$this->ago(Stories::BELOW_COST[0]), $day - 1], 'shop', 'order_lines', ['var-'.($at + 1)], [
                'sold' => (string) $this->soldBelowCost, 'price' => $this->own(Money::share($cost, 9_000)), 'cost' => $this->own($cost), 'loss' => $this->own($this->lossOnThePrice),
            ]);
        }
    }

    private function order(Chance $chance, int $day, int $at, string $season): void
    {
        $plan = $this->plan;
        $lines = $this->basket($chance, $day);

        if ($lines === []) {
            return;
        }

        $number = ++$this->number;
        $isFirst = $this->people <= 20 || ! $chance->hits(3_800);
        // Whoever comes back came lately more often than long ago.
        $customer = $isFirst ? ++$this->people : $this->people - intdiv($chance->between(0, $this->people - 1) * $chance->between(0, $this->people - 1), $this->people);
        $goods = array_sum(array_column($lines, 'total'));
        $code = $season === 'white_friday' ? 'WHITE'.gmdate('Y', $day * 86400) : ($isFirst && $chance->hits(2_500) ? 'WELCOME10' : null);
        $code = isset($this->promotions[$code]) ? $code : null;
        $reduction = $code === null ? 0 : Money::share($goods, $this->promotions[$code][1]);
        $code === null || $this->codes[$code] = ($this->codes[$code] ?? 0) + 1;
        $country = $chance->hits($plan->trades ? 1_400 : 300) ? $chance->one(array_diff_key(['KW' => 1, 'AE' => 3, 'SA' => 4], [$plan->country => 1])) : $plan->country;
        $shipping = $goods >= $plan->dinars(60) ? 0 : $plan->dinars($country === $plan->country ? 1.5 : 4);
        $isAbroad = $country !== $plan->country;
        $ways = $plan->trades ? ['card' => 50, 'wallet' => 16, 'later' => 12, 'cod' => $isAbroad ? 0 : 22] : ['card' => 80, 'wallet' => 20];

        $this->goesOn($chance, $day, $at, $number, [
            'customer' => 'person:'.$customer, 'first' => $isFirst, 'lines' => $lines, 'goods' => $goods, 'reduction' => $reduction, 'shipping' => $shipping, 'tax' => 0,
            'code' => $code, 'country' => $country, 'city' => $chance->one($plan->cities($country)), 'way' => $number === 1001 ? 'card' : $chance->one($ways), 'channel' => $chance->hits(6_200) ? 'app' : 'web',
        ]);
    }

    /** An order somebody of the company copied into Odoo: the same goods, the same money, the same day. @param  array<string, mixed>  $one */
    private function orderOfTheBooks(Chance $chance, int $day, array $one): void
    {
        $number = ++$this->number;
        $this->numbersOfTheMirror[$one['id']] = (string) $number;
        $this->people = max(1, $this->people);
        $city = $chance->one($this->plan->cities());
        $this->goesOn($chance, $day, $one['at'], $number, [
            'customer' => $number === 1001 ? 'person:1' : $one['customer'], 'first' => $number === 1001, 'lines' => array_map(static fn (array $line): array => $line + ['at' => null, 'cost' => null], $one['lines']), 'goods' => $one['goods'], 'reduction' => 0, 'shipping' => 0,
            'tax' => $one['tax'], 'code' => null, 'country' => $this->plan->country, 'city' => $city, 'way' => 'card', 'channel' => 'wholesale',
        ]);
    }

    /**
     * Up to four articles that are there to be sold, taken out of the warehouse at once.
     *
     * @return list<array{at: int, sku: string, name: string, quantity: int, unit: int, total: int, cost: ?int}>
     */
    private function basket(Chance $chance, int $day, string $place = 'main'): array
    {
        $lines = [];
        $wanted = $this->wanted;

        foreach ($this->plan->trades ? $this->stories->moreWanted($day) : [] as $at => $times) {
            $wanted[$at] *= $times;
        }

        for ($left = $chance->one([1 => 55, 2 => 27, 3 => 12, 4 => 6]); $left > 0; $left--) {
            $at = $chance->one($wanted);
            $quantity = $chance->one([1 => 68, 2 => 22, 3 => 10]);

            if (isset($lines[$at]) || $this->hand[$place][$at] < $quantity) {
                continue;
            }

            $this->takeOut($place, $at, $quantity);
            $this->soldToday[$at] = ($this->soldToday[$at] ?? 0) + $quantity;
            $one = $this->plan->products[$at];
            $lines[$at] = ['at' => $at, 'sku' => $one['sku'], 'name' => $one['name'], 'quantity' => $quantity, 'unit' => $this->prices[$at], 'total' => $quantity * $this->prices[$at], 'cost' => $one['cost']];
        }

        return array_values($lines);
    }

    /** What becomes of an order, told as it stands on the last evening. @param  array<string, mixed>  $one */
    private function goesOn(Chance $chance, int $day, int $at, int $number, array $one): void
    {
        $plan = $this->plan;
        $end = $this->end;
        $key = 'ord-'.$number;
        $total = $one['goods'] - $one['reduction'] + $one['shipping'] + $one['tax'];
        $isPlain = $number === 1001 || $one['channel'] === 'wholesale';
        $isPrepaid = $one['way'] !== 'cod';
        $isHome = $one['country'] === $plan->country;
        $isPaid = ! $isPrepaid || $isPlain || ! $chance->hits(self::NOT_PAID);
        $calledOff = $isPaid && ! $isPlain && $chance->hits(self::CALLED_OFF) ? $at + $chance->between(900, 14_000) : null;
        [$sentOn, $broughtOn] = [$day + (int) (gmdate('G', $at + $plan->offset) >= 14), null];
        $sentOn += (int) (Calendar::weekday($sentOn) === 5);
        $sent = $this->moment($sentOn, 15, $chance->between(0, 9_000));
        $broughtOn = $sentOn + ($isHome ? $chance->between(1, 2) : $chance->between(3, 6)) + ($chance->hits(900) ? 2 : 0);
        $brought = $this->moment($broughtOn, 10, $chance->between(0, 32_000));
        $isTaken = $isPrepaid || ! $chance->hits(self::NOT_TAKEN);
        $goesOut = $isPaid && $calledOff === null;
        $refunded = 0;
        $refs = [];

        foreach ($goesOut ? [] : $one['lines'] as $line) {
            $line['at'] === null || $this->putBack($line['at'], $line['quantity'], $this->dayOf($calledOff ?? $at));
        }

        if ($goesOut) {
            $refs['parcel'] = $parcel = 'par-'.$number;
            $return = $isPlain || ! $isTaken ? null : $this->sentBack($chance, $day, $broughtOn, $number, $key, $one, $total);
            $refunded = $return['amount'] ?? 0;
            $return === null || $this->parcelBack($number, $key, $return, $one);
            $this->parcel($chance, $isHome || ! $this->has('carrier_two') ? 'carrier' : 'carrier_two', $parcel, $key, $number, $one, $sent, $brought, $isTaken, $isPrepaid ? null : $total);

            if (! $isTaken && $brought <= $end) {
                foreach ($one['lines'] as $line) {
                    $line['at'] === null || $this->putBack($line['at'], $line['quantity'], $broughtOn + 3);
                }
            }
        } elseif ($isPrepaid && $isPaid) {
            $refunded = $total;
        }

        if ($isPrepaid) {
            $refs['payment'] = $this->charge($chance, $one['way'] === 'later' ? 'later' : 'pay', $day, $at, $key, (string) $number, $one['customer'], $one['way'], $total, $isPaid, $refunded, match (true) {
                ! $isPaid => null, $calledOff !== null => $calledOff, default => $return['closed'] ?? null,
            }, $calledOff !== null ? 'called_off' : ($return['reason'] ?? null));
        } elseif ($goesOut && ($return ?? null) !== null) {
            // Cash cannot go back the way it came, so it is sent from the bank.
            $this->books('bank', $this->dayOf($return['closed']) + 1, -$return['amount'], 'transfer', 'REFUND '.$number, 'Refund of order '.$number, 'person');
        }

        $isBrought = $goesOut && $brought <= $end;
        [$state, $said] = match (true) {
            ! $isPaid => ['failed', 'payment_failed'],
            $calledOff !== null && $calledOff <= $end => ['cancelled', 'cancelled'],
            $isBrought && ! $isTaken => ['returned', 'refused_at_door'],
            $isBrought && $brought + 14 * 86400 <= $end => ['completed', 'closed'],
            $isBrought => ['delivered', 'delivered'],
            $goesOut && $sent <= $end => ['shipped', 'handed_over'],
            $goesOut && $day < $plan->until => ['processing', 'packing'],
            default => ['confirmed', 'new'],
        };
        $refundIsKnown = $refunded > 0 && ($calledOff ?? $return['closed'] ?? 0) <= $end;
        $last = max(array_filter([$at, $calledOff, $goesOut ? $sent : null, $goesOut ? $brought : null, $state === 'completed' ? $brought + 14 * 86400 : null, $refundIsKnown ? $return['closed'] ?? null : null], static fn (?int $one): bool => $one !== null && $one <= $end));
        $fields = [
            'number' => (string) $number, 'placed_at' => self::at($at, $end), 'state' => $state, 'said_state' => $said,
            'payment_state' => match (true) {
                ! $isPaid => 'failed',
                ! $isPrepaid => $isBrought && $isTaken ? ($refundIsKnown ? ($refunded >= $total ? 'refunded' : 'partly_refunded') : 'paid') : 'unpaid',
                $refundIsKnown => $refunded >= $total ? 'refunded' : 'partly_refunded',
                default => 'paid',
            },
            'pay_way' => $one['way'], 'currency' => $plan->currency, 'goods' => $this->own($one['goods']), 'reduction' => $this->own($one['reduction']), 'shipping' => $this->own($one['shipping']),
            'tax' => $this->own($one['tax']), 'total' => $this->own($total), 'is_tax_inside' => false, 'coupon' => $one['code'] === null ? null : strtolower($one['code']), 'channel' => $one['channel'], 'country' => $one['country'], 'city' => $one['city'],
            'customer' => $one['customer'], 'is_first_order' => $one['first'], ...$this->cameFrom($chance, $day, $one['channel'], $isPaid, $total), 'is_test' => false,
            'confirmed_at' => $isPaid ? self::at($at + 120, $end) : null, 'shipped_at' => $goesOut ? self::at($sent, $end) : null, 'delivered_at' => $isBrought && $isTaken ? self::at($brought, $end) : null,
            'cancelled_at' => self::at($calledOff, $end), 'cancel_reason' => $state === 'cancelled' ? 'changed_mind' : null, 'refs' => $refs,
        ];
        $this->tell('shop', 'orders', $key, $last, $fields, ['order_lines' => $this->lines($one['lines'], $goesOut && ($return['closed'] ?? PHP_INT_MAX) <= $end ? [$return['line'] => $return['quantity']] : [])]);
        $number === 1001 && $this->stories->keep('one_sale.total', $total);
        $this->isTyped($day, $key, (string) $number, $at, $total);
        $this->isWorkedOn($chance, $number, $at, $isPaid ? $calledOff : $at, $sent, $goesOut ? $brought : null, $isTaken, $return ?? null);
    }

    /** @param  list<array<string, mixed>>  $lines  @param  array<int, int>  $back  how many came back, by line @return list<array<string, mixed>> */
    private function lines(array $lines, array $back): array
    {
        $all = [];

        foreach ($lines as $which => $line) {
            $article = $line['at'] === null ? null : $this->plan->products[$line['at']];
            $all[] = [
                'key' => 'l'.($which + 1), 'product_key' => $article === null ? null : 'prd-'.($line['at'] + 1), 'variant_key' => $article === null ? null : 'var-'.($line['at'] + 1), 'sku' => $line['sku'], 'barcode' => $article['barcode'] ?? null,
                'name' => $line['name'], 'quantity' => (string) $line['quantity'], 'unit_price' => $this->own($line['unit']), 'total' => $this->own($line['total']), 'cost' => $this->own($line['cost']),
                'returned_quantity' => (string) ($back[$which] ?? 0), 'is_gift' => false, 'category' => $article['category'] ?? null,
            ];

            if ($article !== null && $line['cost'] !== null && $line['unit'] < $line['cost']) {
                $this->soldBelowCost += $line['quantity'];
                $this->lossOnThePrice += $line['quantity'] * ($line['cost'] - $line['unit']);
            }
        }

        return $all;
    }

    /**
     * Whether something of it comes back, and what is given back for it.
     *
     * @param  array<string, mixed>  $one
     * @return ?array{line: int, quantity: int, amount: int, closed: int, reason: string}
     */
    private function sentBack(Chance $chance, int $soldOn, int $broughtOn, int $number, string $key, array $one, int $total): ?array
    {
        $line = $chance->between(0, count($one['lines']) - 1);
        $isOfTheLot = false;

        if ($this->plan->trades) {
            foreach ($one['lines'] as $which => $its) {
                $isIt = $its['at'] === $this->stories->article('bad_lot') && $soldOn >= $this->ago(Stories::BAD_LOT[0]) && $broughtOn <= $this->ago(Stories::BAD_LOT[1]) - 5;

                if ($isIt && ($this->returnsOfTheLot < 4 || $chance->hits(1_600))) {
                    [$line, $isOfTheLot] = [$which, true];
                }
            }
        }

        if (! $isOfTheLot && ! $chance->hits(self::SENT_BACK)) {
            return null;
        }

        $its = $one['lines'][$line];
        $askedOn = $broughtOn + ($isOfTheLot ? $chance->between(1, 3) : $chance->between(2, 12));
        $asked = $this->moment($askedOn, 11, $chance->between(0, 30_000));
        $closed = $this->moment($askedOn + ($isOfTheLot ? 2 : 4), 12, $chance->between(0, 9_000));

        if ($asked > $this->end) {
            return null;
        }

        $quantity = $isOfTheLot ? $its['quantity'] : $chance->between(1, $its['quantity']);
        $amount = intdiv($its['unit'] * $quantity * ($one['goods'] - $one['reduction']), $one['goods']);
        $isOver = $closed <= $this->end;
        $reason = $isOfTheLot ? 'faulty' : $chance->one(['did_not_like' => 40, 'wrong_size' => 25, 'arrived_late' => 15, 'damaged' => 20]);
        $isSellable = ! in_array($reason, ['faulty', 'damaged'], true);
        $this->tell('shop', 'returns', 'ret-'.$number, $isOver ? $closed : $asked, [
            'order_key' => $key, 'kind' => 'return', 'stage' => $isOver ? 'refunded' : 'asked', 'reason' => $reason, 'currency' => $this->plan->currency, 'amount' => $this->own($amount), 'shipping_back' => $this->own($this->plan->dinars(1.25)), 'fee' => $this->own(0),
            'is_restocked' => $isOver && $isSellable, 'made_at' => self::at($asked, $this->end), 'closed_at' => self::at($closed, $this->end),
        ], ['return_lines' => [['key' => 'l1', 'line_key' => 'l'.($line + 1), 'sku' => $its['sku'], 'quantity' => (string) $quantity, 'amount' => $this->own($amount), 'condition' => ! $isOver ? 'unknown' : ($isSellable ? 'sellable' : 'damaged')]]]);

        if ($isSellable && $its['at'] !== null) {
            $this->putBack($its['at'], $quantity, $this->dayOf($closed));
        } elseif ($isOver) {
            $this->isDefect($this->dayOf($closed), 'ret-'.$number, $its['sku'], $isOfTheLot ? $this->stories->kept('bad_lot.lot') : null, $isOfTheLot ? 'faulty' : 'damaged', 'customer', $quantity, $amount);
            $this->returnsOfTheLot += (int) $isOfTheLot;
        }

        // One that comes back later than anybody knows of is not known to anybody.
        return $isOver ? ['line' => $line, 'quantity' => $quantity, 'amount' => $amount, 'closed' => $closed, 'reason' => $reason, 'asked' => $asked] : null;
    }

    /** An order of the marketplace, which takes the money, brings the goods and pays out every fortnight. */
    private function marketOrder(Chance $chance, int $day, int $at): void
    {
        $end = $this->until('market');
        $lines = $this->basket($chance, $day, 'market');

        if ($lines === [] || $at > $this->end) {
            return;
        }

        $number = ++$this->marketNumber;
        // The marketplace is priced in dirhams with the tax inside, some eight in a hundred above the shop.
        $lines = array_map(function (array $line): array {
            $unit = intdiv(Money::turned(Money::share($line['unit'], 10_800), 12_000_000, $this->plan->currency, 'AED') + 50, 100) * 100;

            return ['unit' => max(100, $unit), 'total' => max(100, $unit) * $line['quantity'], 'cost' => null] + $line;
        }, $lines);
        $total = array_sum(array_column($lines, 'total'));
        $brought = $this->moment($day + $chance->between(1, 3), 12, $chance->between(0, 20_000));
        $back = $chance->hits(650) ? $brought + $chance->between(3, 10) * 86400 : null;
        $back !== null && $back > $this->end && $back = null;
        $this->sellsAtTheMarket($chance, $day, 'mkt-'.$number, $total, $back === null ? null : $this->dayOf($back));

        if ($at > $end) {
            return;
        }

        $isBrought = $brought <= $end;
        $isBack = $back !== null && $back <= $end;
        $told = static fn (?int $amount): ?string => Money::told($amount, 'AED');
        $this->tell('market', 'orders', 'mkt-'.$number, $isBack ? $back : ($isBrought ? $brought : $at), [
            'number' => 'NK-'.$number, 'placed_at' => self::at($at, $end), 'state' => $isBack ? 'returned' : ($isBrought ? 'delivered' : 'processing'), 'said_state' => $isBack ? 'returned' : ($isBrought ? 'delivered' : 'open'),
            'payment_state' => $isBack ? 'refunded' : 'paid', 'pay_way' => 'other', 'currency' => 'AED', 'goods' => $told($total), 'reduction' => $told(0), 'shipping' => $told(0), 'tax' => $told(Money::share($total, 476)),
            'total' => $told($total), 'is_tax_inside' => true, 'channel' => 'marketplace', 'country' => 'AE', 'city' => $chance->one($this->plan->cities('AE')), 'is_test' => false, 'delivered_at' => $isBrought ? self::at($brought, $end) : null,
        ], ['order_lines' => array_map(static fn (array $line, int $which): array => [
            'key' => 'l'.($which + 1), 'sku' => $line['sku'], 'name' => $line['name'], 'quantity' => (string) $line['quantity'], 'unit_price' => $told($line['unit']), 'total' => $told($line['total']), 'returned_quantity' => (string) ($isBack ? $line['quantity'] : 0),
        ], $lines, array_keys($lines))]);

        $isBack && $this->tell('market', 'returns', 'mrt-'.$number, $back, [
            'order_key' => 'mkt-'.$number, 'kind' => 'return', 'stage' => 'refunded', 'reason' => 'did_not_like', 'currency' => 'AED', 'amount' => $told($total), 'is_restocked' => false, 'made_at' => self::at($back - 7_200, $end), 'closed_at' => self::at($back, $end),
        ]);
    }

    /** Somebody types the orders of one day into a table, and one of them wrongly. */
    private function isTyped(int $day, string $key, string $number, int $at, int $total): void
    {
        if ($this->has('table') && $day === $this->ago(Stories::TYPED)) {
            $this->typed[] = [$key, $number, $at, $total];
        }
    }

    private function closeTheYear(): void
    {
        foreach ($this->promotions as $code => [$name, $share, $from, $until]) {
            $isOver = $until < $this->plan->until;
            $this->tell('shop', 'promotions', 'prm-'.strtolower((string) $code), $isOver ? $this->moment($until, 23) : $this->end, [
                'code' => strtolower((string) $code), 'name' => $name, 'kind' => 'percent', 'value' => sprintf('%d.%02d', intdiv($share, 100), $share % 100), 'currency' => $this->plan->currency, 'starts_at' => self::at($this->moment($from, 0), $this->end),
                'ends_at' => $isOver ? self::at($this->moment($until, 23, 3599), $this->end) : null, 'used' => $this->codes[$code] ?? ($code === 'WEEKOFCARE' ? $this->soldBelowCost : 0), 'state' => $isOver ? 'ended' : 'running', 'is_platform_paid' => false,
            ]);
        }

        foreach ($this->plan->products as $at => $one) {
            $this->offer($at, $this->end);
        }

        if ($this->plan->trades) {
            $this->stories->tell('bad_lot', [$this->ago(Stories::BAD_LOT[0]), $this->ago(Stories::BAD_LOT[1])], 'warehouse', 'defects', [$this->stories->kept('bad_lot.lot')], ['came_back' => (string) $this->returnsOfTheLot]);
            $this->typeTheTable();
            $this->stories->tell('one_sale', [$this->opens], 'shop', 'orders', ['ord-1001', 'chg-1001', 'par-1001'], ['total' => $this->own($this->stories->kept('one_sale.total')), 'claimed_by' => 'Dalil Ads, Majlis Social']);
        }

        $this->whatIsPaidLater();
    }

    private function typeTheTable(): void
    {
        $wrong = intdiv(count($this->typed), 2);

        foreach ($this->typed as $which => [$key, $number, $at, $total]) {
            $told = $total + ($which === $wrong ? $this->plan->dinars(10) : 0);
            $this->tell('table', 'orders', 'row-'.$number, $this->moment($this->ago(Stories::TYPED) + 1, 9), [
                'number' => $number, 'placed_at' => self::at($at, $this->end), 'state' => 'unknown', 'currency' => $this->plan->currency, 'total' => $this->own($told),
            ]);
            $which === $wrong && $this->stories->tell('table_contradicts', [$this->ago(Stories::TYPED)], 'table', 'orders', [$key], ['shop' => $this->own($total), 'table' => $this->own($told), 'apart' => $this->own($told - $total)]);
        }
    }

    /** The way of an order through the hands of the company, for one in six of them. @param  ?array<string, mixed>  $return */
    private function isWorkedOn(Chance $chance, int $number, int $at, ?int $calledOff, int $sent, ?int $brought, bool $isTaken, ?array $return): void
    {
        if (! $this->has('desk') || $number % 6 !== 5) {
            return;
        }

        $steps = [['received', $at, 'sales']];
        $steps[] = ['confirmed', $at + $chance->between(300, 5_400), 'sales'];

        if ($chance->hits(900)) {
            // The address was wrong, and the order goes round once more.
            $steps[] = ['address_corrected', $at + 6_000, 'service'];
            $steps[] = ['confirmed', $at + 7_200, 'sales'];
        }

        if ($brought !== null) {
            $steps = [...$steps, ['picked', $sent - 5_400, 'warehouse'], ['packed', $sent - 2_400, 'warehouse'], ['handed_over', $sent, 'warehouse'], [$isTaken ? 'delivered' : 'refused_at_door', $brought, 'carrier']];
        } elseif ($calledOff !== null) {
            $steps[] = ['cancelled', max($calledOff, $at + 7_300), 'service'];
        }

        $this->steps('order_fulfilment', 'case-'.$number, $steps, ['delivered', 'refused_at_door', 'cancelled']);

        $return === null || $this->steps('returning', 'back-'.$number, [
            ['asked', $return['asked'], 'service'], ['approved', $return['asked'] + $chance->between(3_600, 40_000), 'service'], ['received_back', $return['closed'] - 50_000, 'warehouse'], ['inspected', $return['closed'] - 9_000, 'warehouse'], ['refunded', $return['closed'], 'finance'],
        ], ['refunded']);
    }

    /** @param  list<array{0: string, 1: int, 2: string}>  $steps  @param  list<string>  $last */
    private function steps(string $process, string $case, array $steps, array $last): void
    {
        $before = 0;

        foreach ($steps as $which => [$activity, $at, $team]) {
            $before = max($at, $before + 60);
            $before > $this->end || $this->tell('desk', 'case_events', $case.'-'.($which + 1), $before, [
                'process' => $process, 'case_key' => $case, 'activity' => $activity, 'at' => self::at($before, $this->end), 'team' => $team, 'is_end' => in_array($activity, $last, true),
            ]);
        }
    }
}
