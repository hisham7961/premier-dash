<?php

declare(strict_types=1);

namespace World;

/** Where the goods come from and where they lie: suppliers, consignments, lots by place, parcels, and what was broken. */
trait Supplying
{
    /** Supplier => his name, whether he is abroad, days until he pays off, days from order to shelf. */
    private const SUPPLIERS = [
        'sup-1' => ['Bahar Laboratories example', true, 30, [21, 30]],
        'sup-2' => ['Tilal Instruments example', true, 45, [24, 36]],
        'sup-3' => ['Hawdaj Wholesale example', false, 15, [4, 8]],
    ];

    /** What of a hundred thousand of the goods each cost of a consignment comes to, and by what it is spread. */
    private const COSTS = ['freight' => [4_200, 'weight'], 'insurance' => [350, 'value'], 'duty' => [5_000, 'value'], 'clearance' => [500, 'value'], 'handling' => [400, 'quantity']];

    /** Pieces that can be sold, by place and article. @var array<string, array<int, int>> */
    private array $hand = [];

    /** @var array<string, array<int, list<array{0: string, 1: ?int, 2: int}>>> lot, the day it ends, pieces: the one opened first stands first */
    private array $lots = [];

    /** @var array<string, array<int, int>> what can no longer be sold, by place and article */
    private array $broken = ['main' => [], 'market' => []];

    /** @var array<int, int> on its way from a supplier */
    private array $coming = [];

    /** @var array<int, list<array<string, mixed>>> what reaches the shelf, by day */
    private array $arrives = [];

    /** @var array<int, list<array{0: int, 1: int}>> what comes back from customers, by day */
    private array $comesBack = [];

    /** @var array<int, float> pieces of an article a day, as the last weeks sold them */
    private array $pace = [];

    /** What went in and out, so that the shelf can be counted after. @var array<string, int> */
    public array $counted = ['opening' => 0, 'received' => 0, 'back' => 0, 'sold' => 0, 'broken' => 0];

    private function fillTheWarehouse(): void
    {
        $all = array_sum($this->wanted);

        foreach ($this->plan->products as $at => $one) {
            $this->pace[$at] = $this->plan->ordersADay * 2.4 * $this->wanted[$at] / $all;
            $this->coming[$at] = 0;

            foreach (['main' => 70, 'market' => 12] as $place => $days) {
                $pieces = $place === 'market' && ! $this->has('market') ? 0 : (int) ceil($this->pace[$at] * $days * ($place === 'market' ? 0.2 : 1)) + ($place === 'market' ? 5 : 30);
                $ends = $one['keeps'] === null ? null : $this->plan->from + $one['keeps'];
                $this->hand[$place][$at] = $pieces;
                $this->lots[$place][$at] = [[sprintf('LOT-%02d-000', $at + 1), $ends, $pieces]];
                $this->counted['opening'] += $pieces;
            }
        }
    }

    private function free(int $at): int
    {
        return $this->hand['main'][$at];
    }

    private function takeOut(string $place, int $at, int $quantity): void
    {
        $this->hand[$place][$at] -= $quantity;
        $this->counted['sold'] += $quantity;
        $this->outOfTheLots($place, $at, $quantity);
    }

    /** @return list<array{0: string, 1: ?int, 2: int}> what was taken, with its lots */
    private function outOfTheLots(string $place, int $at, int $quantity): array
    {
        $taken = [];

        foreach ($this->lots[$place][$at] as $which => [$lot, $ends, $there]) {
            $some = min($there, $quantity);
            $taken[] = [$lot, $ends, $some];
            $quantity -= $some;

            if ($some === $there) {
                unset($this->lots[$place][$at][$which]);
            } else {
                $this->lots[$place][$at][$which][2] -= $some;
            }

            if ($quantity === 0) {
                break;
            }
        }

        $this->lots[$place][$at] = array_values($this->lots[$place][$at]);

        return $taken;
    }

    private function putBack(int $at, int $quantity, int $day): void
    {
        $this->comesBack[$day][] = [$at, $quantity];
    }

    /** @param  bool  $isOpened  whether it is taken from before the others */
    private function putIn(string $place, int $at, int $quantity, string $lot, ?int $ends, bool $isOpened = false): void
    {
        $this->hand[$place][$at] += $quantity;

        foreach ($this->lots[$place][$at] as $which => [$its]) {
            if ($its === $lot) {
                $this->lots[$place][$at][$which][2] += $quantity;

                return;
            }
        }

        $isOpened ? array_unshift($this->lots[$place][$at], [$lot, $ends, $quantity]) : $this->lots[$place][$at][] = [$lot, $ends, $quantity];
    }

    /** What reaches the shelf this morning, and what the marketplace's own warehouse is given of it. */
    private function receive(int $day): void
    {
        foreach ($this->arrives[$day] ?? [] as $one) {
            $this->putIn('main', $one['at'], $one['quantity'], $one['lot'], $one['ends'], $one['is_opened'] ?? false);
            $this->coming[$one['at']] -= $one['quantity'];
            $this->counted['received'] += $one['quantity'];
        }

        foreach ($this->comesBack[$day] ?? [] as [$at, $quantity]) {
            if ($this->plan->trades && $at === $this->stories->article('empty_shelf') && $this->isEmptyShelf($day)) {
                $this->comesBack[$this->ago(Stories::EMPTY_SHELF[1]) + 1][] = [$at, $quantity];

                continue;
            }

            $this->putIn('main', $at, $quantity, sprintf('LOT-%02d-000', $at + 1), $this->plan->products[$at]['keeps'] === null ? null : $this->plan->from + $this->plan->products[$at]['keeps']);
            $this->counted['back'] += $quantity;
        }

        self::forget($this->arrives, $day);
        self::forget($this->comesBack, $day);
        $this->plan->trades && $this->whatTheStoriesDoToTheShelf($day);

        if ($this->has('market')) {
            foreach ($this->hand['market'] as $at => $there) {
                $wanted = (int) ceil($this->pace[$at] * 0.2 * 14) + 3;

                if ($there < intdiv($wanted, 2) + 1 && $this->hand['main'][$at] > 3 * $wanted) {
                    $this->hand['main'][$at] -= $wanted;

                    foreach ($this->outOfTheLots('main', $at, $wanted) as [$lot, $ends, $some]) {
                        $this->putIn('market', $at, $some, $lot, $ends);
                    }
                }
            }
        }
    }

    private function isEmptyShelf(int $day): bool
    {
        return $day >= $this->ago(Stories::EMPTY_SHELF[0]) && $day <= $this->ago(Stories::EMPTY_SHELF[1]);
    }

    private function whatTheStoriesDoToTheShelf(int $day): void
    {
        $empty = $this->stories->article('empty_shelf');

        if ($day === $this->ago(Stories::EMPTY_SHELF[0])) {
            // Water in the warehouse: everything of one article is spoilt, in both places.
            foreach (['main', 'market'] as $place) {
                $spoilt = $this->hand[$place][$empty];
                $this->outOfTheLots($place, $empty, $spoilt);
                $this->hand[$place][$empty] = 0;
                $this->broken[$place][$empty] = $spoilt;
                $this->counted['broken'] += $spoilt;
                $spoilt > 0 && $this->isDefect($day, 'water-'.$place, $this->plan->products[$empty]['sku'], null, 'damaged', 'storage', $spoilt, $spoilt * $this->worth($empty));
            }
        } elseif ($day === $this->ago(Stories::EMPTY_SHELF[1]) + 1) {
            $again = max(20, (int) ceil($this->pace[$empty] * 45));
            $this->putIn('main', $empty, $again, sprintf('LOT-%02d-NEW', $empty + 1), $this->plan->products[$empty]['keeps'] === null ? null : $day + $this->plan->products[$empty]['keeps']);
            $this->counted['received'] += $again;
            $this->supply('sup-3', $day - 7, $day, [[$empty, $again]], sprintf('LOT-%02d-NEW', $empty + 1), false);
        }

        if ($day === $this->ago(Stories::BAD_LOT[0])) {
            $at = $this->stories->article('bad_lot');
            $pieces = max(30, (int) ceil($this->pace[$at] * 4 * (Stories::BAD_LOT[0] - Stories::BAD_LOT[1])));
            $lot = $this->stories->keep('bad_lot.lot', sprintf('LOT-%02d-BAD', $at + 1));
            $this->putIn('main', $at, $pieces, $lot, $this->plan->products[$at]['keeps'] === null ? null : $day + $this->plan->products[$at]['keeps'], true);
            $this->counted['received'] += $pieces;
            $this->supply('sup-3', $day - 8, $day, [[$at, $pieces]], $lot, false);
        }

        if ($day === $this->ago(30)) {
            $at = $this->stories->article('lot_ends');
            $pieces = max(40, (int) ceil($this->pace[$at] * 60));
            $ends = $this->plan->until + Stories::ENDS_IN;
            $lot = sprintf('LOT-%02d-OLD', $at + 1);
            $this->putIn('main', $at, $pieces, $lot, $ends);
            $this->counted['received'] += $pieces;
            $this->supply('sup-3', $day - 6, $day, [[$at, $pieces]], $lot, false);
            $this->stories->keep('lot_ends.lot', $lot);
        }

        $day === $this->ago(Stories::CONSIGNMENT) && $this->theWronglySpreadConsignment($day);
    }

    /** What a piece costs, about where nobody told it. */
    private function worth(int $at): int
    {
        return $this->plan->products[$at]['cost'] ?? Money::share($this->plan->products[$at]['price'], 6_000);
    }

    /** Each Sunday what runs low is ordered again, for each supplier by itself. */
    private function orderMore(int $day): void
    {
        foreach ($this->pace as $at => $pace) {
            $this->pace[$at] = $pace * 0.95 + ($this->soldToday[$at] ?? 0) * 0.05;
        }

        if (Calendar::weekday($day) === 0) {
            $chance = Chance::of($this->plan->seed, 'order', $day);
            $wanted = [];

            foreach ($this->pace as $at => $pace) {
                // What would arrive under water is not ordered before it was.
                $waits = $this->plan->trades && $at === $this->stories->article('empty_shelf') && $day > $this->ago(Stories::EMPTY_SHELF[0] + 40) && $day <= $this->ago(Stories::EMPTY_SHELF[1]);

                if (! $waits && $this->hand['main'][$at] + $this->coming[$at] < $pace * 50) {
                    $wanted[array_keys(self::SUPPLIERS)[$at % 3]][] = [$at, max(20, (int) ceil($pace * 6) * 10)];
                }
            }

            foreach ($wanted as $supplier => $lines) {
                $arrives = $day + $chance->between(...self::SUPPLIERS[$supplier][3]);
                $lot = 'L'.gmdate('ymd', $day * 86400);
                $this->supply($supplier, $day, $arrives, $lines, $lot, self::SUPPLIERS[$supplier][1]);

                foreach ($lines as [$at, $quantity]) {
                    $keeps = $this->plan->products[$at]['keeps'];
                    $this->coming[$at] += $quantity;
                    $this->arrives[$arrives][] = ['at' => $at, 'quantity' => $quantity, 'lot' => sprintf('LOT-%02d-%s', $at + 1, $lot), 'ends' => $keeps === null ? null : $arrives + $keeps];
                }
            }
        }

        $this->countTheShelves($day);
    }

    /** An order to a supplier and what it cost to bring it here. @param  list<array{0: int, 1: int}>  $lines  article and pieces */
    private function supply(string $supplier, int $orderedOn, int $arrivesOn, array $lines, string $lot, bool $isAbroad): string
    {
        [$name, , $terms] = self::SUPPLIERS[$supplier];
        $number = $this->next('supply');
        $isHere = $arrivesOn <= $this->plan->until;
        $value = 0;
        $told = [];

        foreach ($lines as $which => [$at, $quantity]) {
            $one = $this->plan->products[$at];
            $value += $quantity * $this->worth($at);
            $told[] = ['key' => 'l'.($which + 1), 'sku' => $one['sku'], 'name' => $one['name'], 'quantity' => (string) $quantity, 'received' => (string) ($isHere ? $quantity : 0), 'refused' => '0', 'unit_price' => $this->own($this->worth($at)), 'total' => $this->own($quantity * $this->worth($at))];
        }

        $key = 'spo-'.$number;

        if ($this->has('purchasing')) {
            $this->tell('purchasing', 'supplies', $key, $this->moment($isHere ? $arrivesOn : $orderedOn, 14), [
                'number' => 'PUR-'.sprintf('%05d', $number), 'supplier_key' => $supplier, 'supplier_name' => $name, 'state' => $isHere ? 'received' : 'ordered', 'ordered_on' => Calendar::told($orderedOn),
                'promised_on' => Calendar::told($arrivesOn - ($number % 4 === 0 ? 3 : 0)), 'received_on' => $this->known($arrivesOn), 'currency' => $this->plan->currency, 'total' => $this->own($value), 'terms_days' => $terms,
            ], ['supply_lines' => $told]);
            $isAbroad && $this->consignment($number, $key, $orderedOn, $arrivesOn, $lines, $value);
        }

        $this->books('bank', $arrivesOn + $terms, -$value, 'transfer', 'PUR-'.sprintf('%05d', $number), $name, 'company');

        return $key;
    }

    /** @param  list<array{0: int, 1: int}>  $lines */
    private function consignment(int $number, string $supply, int $orderedOn, int $arrivesOn, array $lines, int $value, ?string $by = null): void
    {
        $grams = array_sum(array_map(fn (array $one): int => $one[1] * $this->plan->products[$one[0]]['grams'], $lines));
        $isBySea = $grams > 400_000;
        [$left, $came, $cleared] = [$orderedOn + 5, $arrivesOn - 4, $arrivesOn - 2];
        $today = $this->plan->until;
        $costs = [];
        $sum = 0;

        foreach (self::COSTS as $kind => [$share, $spread]) {
            $amount = max($this->plan->dinars(5), intdiv($value * $share, 100_000));
            $sum += $amount;
            $costs[] = ['key' => $kind, 'kind' => $kind, 'amount' => $this->own($amount), 'currency' => $this->plan->currency, 'is_recoverable' => false, 'is_in_stock_value' => false, 'by' => $kind === 'freight' && $by !== null ? $by : $spread];
        }

        $litres = static fn (int $grams): string => sprintf('%d.%04d', intdiv($grams * 5, 1_000_000), intdiv(($grams * 5) % 1_000_000, 100));
        $kilos = static fn (int $grams): string => sprintf('%d.%03d', intdiv($grams, 1_000), $grams % 1_000);
        $this->tell('purchasing', 'freights', 'frt-'.$number, $this->moment(min($today, max(array_filter([$orderedOn + 1, $left, $came, $cleared, $arrivesOn], static fn (int $one): bool => $one <= $today) ?: [$orderedOn])), 15), [
            'mode' => $isBySea ? 'sea' : 'air', 'carrier' => 'Shiraa Lines example', 'origin' => $number % 2 === 0 ? 'Izmir' : 'Shenzhen', 'destination' => 'Shuwaikh', 'incoterm' => 'fob',
            'state' => match (true) {
                $arrivesOn <= $today => 'received', $cleared <= $today => 'cleared', $came <= $today => 'arrived', $left <= $today => 'on_the_way', default => 'planned'
            },
            'booked_on' => Calendar::told(min($today, $orderedOn + 1)), 'expected_out' => Calendar::told($left), 'left_on' => $this->known($left), 'expected_in' => Calendar::told($came - ($number % 5 === 0 ? 4 : 0)), 'arrived_on' => $this->known($came), 'cleared_on' => $this->known($cleared), 'received_on' => $this->known($arrivesOn),
            'weight_kg' => $kilos($grams), 'volume_m3' => $litres($grams), 'declaration' => sprintf('x%05d', $number * 37 % 100_000),
        ], [
            'freight_lines' => array_map(fn (array $one, int $which): array => [
                'key' => 'l'.($which + 1), 'supply_key' => $supply, 'sku' => $this->plan->products[$one[0]]['sku'], 'quantity' => (string) $one[1], 'received' => $arrivesOn <= $today ? (string) $one[1] : null, 'unit_price' => $this->own($this->worth($one[0])), 'currency' => $this->plan->currency,
                'weight_kg' => $kilos($one[1] * $this->plan->products[$one[0]]['grams']), 'volume_m3' => $litres($one[1] * $this->plan->products[$one[0]]['grams']),
            ], $lines, array_keys($lines)),
            'freight_costs' => $costs,
        ]);
        $this->books('bank', $arrivesOn + 5, -$sum, 'transfer', 'FRT-'.sprintf('%05d', $number), 'Shiraa Lines example', 'company');
    }

    /** One light and dear article and one heavy and cheap one came together, and the freight was spread by pieces. */
    private function theWronglySpreadConsignment(int $day): void
    {
        [$light, $heavy] = $this->stories->lightAndHeavy();
        $pieces = 200;
        $value = $pieces * ($this->worth($light) + $this->worth($heavy));
        $number = ($this->count['supply'] ?? 0) + 1;
        $lot = 'LOT-FRT';
        $this->supply('sup-1', $day - 24, $day, [[$light, $pieces], [$heavy, $pieces]], $lot, false);
        $this->consignment($number, 'spo-'.$number, $day - 24, $day, [[$light, $pieces], [$heavy, $pieces]], $value, 'quantity');

        foreach ([$light, $heavy] as $at) {
            $this->putIn('main', $at, $pieces, $lot.'-'.($at + 1), null);
            $this->counted['received'] += $pieces;
        }

        $freight = max($this->plan->dinars(5), intdiv($value * self::COSTS['freight'][0], 100_000));
        [$its, $other] = [$this->plan->products[$light]['grams'], $this->plan->products[$heavy]['grams']];
        $byWeight = intdiv($freight * $its, $its + $other);
        $this->stories->tell('freight_spread', [$day], 'purchasing', 'freights', ['frt-'.$number], [
            'freight' => $this->own($freight), 'light' => $this->plan->products[$light]['sku'], 'heavy' => $this->plan->products[$heavy]['sku'], 'told_for_each' => $this->own(intdiv($freight, 2)), 'light_by_weight' => $this->own($byWeight), 'heavy_by_weight' => $this->own($freight - $byWeight),
        ]);
    }

    /** What lies where, on each Sunday and on every day of the last five weeks. */
    private function countTheShelves(int $day): void
    {
        if ($day < $this->ago(35) && Calendar::weekday($day) !== 0) {
            return;
        }

        foreach ($this->has('market') ? ['main' => ['Rafid main hall', 'carrier'], 'market' => ['Nakhla hall', 'marketplace']] : ['main' => ['Rafid main hall', 'carrier']] as $place => [$name, $kind]) {
            foreach ($this->hand[$place] as $at => $there) {
                $one = $this->plan->products[$at];
                $lots = $this->lots[$place][$at] ?: [[null, null, 0]];

                foreach ($lots as $which => [$lot, $ends, $pieces]) {
                    $broken = $which === 0 ? $this->broken[$place][$at] ?? 0 : 0;
                    $this->tell('warehouse', 'stock', Calendar::told($day)."|{$place}|{$one['sku']}|".($lot ?? '-'), $this->moment($day, 23), [
                        'on_day' => Calendar::told($day), 'place_key' => $place, 'place_name' => $name.' example', 'place_kind' => $kind, 'product_key' => 'prd-'.($at + 1), 'sku' => $one['sku'], 'barcode' => $one['barcode'], 'lot' => $lot, 'expires_on' => $ends === null ? null : Calendar::told($ends),
                        'unit' => 'piece', 'on_hand' => (string) ($pieces + $broken), 'free' => (string) $pieces, 'reserved' => '0', 'damaged' => (string) $broken, 'coming' => (string) ($place === 'main' && $which === 0 ? $this->coming[$at] : 0), 'unit_value' => $this->own($one['cost']), 'currency' => $this->plan->currency,
                    ]);
                }
            }
        }

        if ($day === $this->plan->until && $this->plan->trades) {
            $lot = $this->stories->kept('lot_ends.lot');
            $at = $this->stories->article('lot_ends');
            $left = array_sum(array_map(fn (string $place): int => array_sum(array_column(array_filter($this->lots[$place][$at], static fn (array $one): bool => $one[0] === $lot), 2)), ['main', 'market']));
            $this->stories->tell('lot_ends', [$day, $day + Stories::ENDS_IN], 'warehouse', 'stock', [$lot], ['pieces' => (string) $left, 'worth' => $this->own($left * $this->worth($at)), 'days_left' => (string) Stories::ENDS_IN]);
        }
    }

    private function isDefect(int $day, string $key, string $sku, ?string $lot, string $kind, string $stage, int $quantity, int $amount): void
    {
        $day > $this->plan->until || $this->tell('warehouse', 'defects', 'def-'.$key, $this->moment($day, 16), [
            'on_day' => Calendar::told($day), 'sku' => $sku, 'lot' => $lot, 'supplier_key' => $lot === null ? null : 'sup-3', 'kind' => $kind, 'stage' => $stage, 'quantity' => (string) $quantity, 'amount' => $this->own($amount), 'currency' => $this->plan->currency, 'claim_state' => $lot === null ? 'none' : 'open',
        ]);
    }

    /** A parcel as it stands on the last evening. One that carries cash is told again when the cash is handed over. @param  array<string, mixed>  $one */
    private function parcel(Chance $chance, string $by, string $key, string $order, int $number, array $one, int $sent, int $brought, bool $isTaken, ?int $cash): void
    {
        $end = $this->end;

        if ($sent > $end) {
            return;
        }

        $grams = array_sum(array_map(fn (array $line): int => $line['quantity'] * ($line['at'] === null ? 400 : $this->plan->products[$line['at']]['grams']), $one['lines'])) + 120;
        $isAbroad = $one['country'] !== $this->plan->country;
        $charged = (int) (ceil($grams / 500) * 500);
        $price = $this->plan->dinars($isAbroad ? 3.5 : 1.1) + intdiv($charged, 500) * $this->plan->dinars($isAbroad ? 0.4 : 0.05);
        $isBrought = $brought <= $end;
        $tries = $isTaken ? ($chance->hits(900) ? 2 : 1) : 3;
        $out = $brought - 14_400;
        $steps = [['made', $sent - 7_200], ['picked_up', $sent], ['in_transit', $sent + 10_800], ['out_for_delivery', max($out, $sent + 14_400)]];
        $tries > 1 && $steps[] = ['failed', max($out, $sent + 14_400) + 3_600];
        $steps[] = $isTaken ? ['delivered', $brought] : ['returning', $brought];
        $isTaken || $steps[] = ['returned', $brought + 3 * 86400];
        $there = array_values(array_filter($steps, static fn (array $step): bool => $step[1] <= $end));
        [$state, $last] = $there[count($there) - 1];
        $isPaid = $cash !== null && $isTaken && $isBrought;
        $fields = [
            'order_key' => $order, 'order_number' => (string) $number, 'carrier' => $by === 'carrier' ? 'qafila' : 'sahra', 'service' => $isAbroad ? 'cross_border' : 'next_day', 'direction' => 'out', 'state' => $state, 'said_state' => $state, 'made_at' => self::at($sent - 7_200, $end), 'picked_at' => self::at($sent, $end),
            'promised_on' => Calendar::told($this->dayOf($sent) + ($isAbroad ? 5 : 2)), 'first_try_at' => self::at($tries > 1 ? max($out, $sent + 14_400) + 3_600 : $brought, $end), 'delivered_at' => $isTaken ? self::at($brought, $end) : null, 'closed_at' => self::at($isTaken ? $brought : $brought + 3 * 86400, $end),
            'tries' => $isBrought ? $tries : 0, 'failure' => $tries > 1 && $isBrought ? ($isTaken ? 'nobody_home' : 'refused') : null, 'from_country' => $this->plan->country, 'from_city' => array_key_first($this->plan->cities()), 'country' => $one['country'], 'city' => $one['city'], 'zone' => $isAbroad ? 'gulf' : 'home',
            'weight_grams' => $grams, 'charged_grams' => $charged, 'pieces' => 1, 'price' => $this->own($price), 'currency' => $this->plan->currency, 'cod_amount' => $cash === null ? null : $this->own($cash), 'cod_currency' => $cash === null ? null : $this->plan->currency, 'cod_collected_at' => $isPaid ? self::at($brought, $end) : null,
        ];
        $below = ['parcel_events' => array_map(static fn (array $step, int $which): array => ['key' => 'e'.($which + 1), 'at' => gmdate('Y-m-d\TH:i:s\Z', $step[1]), 'state' => $step[0], 'code' => $step[0], 'country' => $one['country']], $there, array_keys($there))];
        $this->owes($by, $this->dayOf($sent), $price);

        if ($isPaid) {
            $this->cash[$this->dayOf($brought)][] = ['key' => $key, 'amount' => $cash, 'fee' => Money::share($cash, 100) + $this->plan->dinars(0.25), 'at' => $last, 'fields' => $fields, 'below' => $below];
        } else {
            $this->tell($by, 'parcels', $key, $last, $fields, $below);
        }
    }

    /** @param  array<string, mixed>  $return  @param  array<string, mixed>  $one */
    private function parcelBack(int $number, string $order, array $return, array $one): void
    {
        $isHome = $one['country'] === $this->plan->country || ! $this->has('carrier_two');
        $made = $return['asked'] + 20_000;
        $brought = max($made + 30_000, $return['closed'] - 50_000);
        $price = $this->plan->dinars($isHome ? 1.25 : 4);
        $this->owes($isHome ? 'carrier' : 'carrier_two', $this->dayOf($made), $price);
        $this->tell($isHome ? 'carrier' : 'carrier_two', 'parcels', 'pbk-'.$number, $brought, [
            'order_key' => $order, 'order_number' => (string) $number, 'carrier' => $isHome ? 'qafila' : 'sahra', 'service' => 'back', 'direction' => 'back', 'state' => 'delivered', 'made_at' => self::at($made, $this->end), 'picked_at' => self::at($made + 9_000, $this->end), 'delivered_at' => self::at($brought, $this->end), 'closed_at' => self::at($brought, $this->end),
            'tries' => 1, 'from_country' => $one['country'], 'from_city' => $one['city'], 'country' => $this->plan->country, 'city' => array_key_first($this->plan->cities()), 'zone' => $isHome ? 'home' : 'gulf', 'pieces' => 1, 'price' => $this->own($price), 'currency' => $this->plan->currency, 'return_of' => 'par-'.$number,
        ]);
    }

    /** A carrier writes one bill for a month, paid on the fifth of the next. */
    private function owes(string $carrier, int $day, int $amount): void
    {
        $due = Calendar::month($day, 1) + 4;
        $reference = strtoupper(str_replace('_', '', $carrier)).' '.gmdate('Y-m', $day * 86400);

        foreach ($this->ledger['bank'][$due] ?? [] as $which => $one) {
            if ($one[2] === $reference) {
                $this->ledger['bank'][$due][$which][0] -= $amount;

                return;
            }
        }

        $this->books('bank', $due, -$amount, 'transfer', $reference, $this->sources[$carrier]['name'], 'company');
    }
}
