<?php

declare(strict_types=1);

namespace World;

/** What payment companies take, pay out and keep, what a carrier collects at the door, and what the bank books of it. */
trait BeingPaid
{
    /** Share of each payment and what is added to it: before the rise and after it. */
    private const FEES = ['pay' => [240, 275, 0.1], 'later' => [590, 590, 0.0], 'pay_abroad' => [290, 290, 0.09]];

    /** Days between a payout and the bank. */
    private const TO_THE_BANK = 2;

    /** What was taken and stands in no payout yet, by payer and day. @var array<string, array<int, list<array<string, mixed>>>> */
    private array $taken = [];

    /** What goes off a payout or comes back to it, by payer and day. @var array<string, array<int, list<array<string, mixed>>>> */
    private array $offIt = [];

    /** Cash that carriers hold, by the day it was collected. @var array<int, list<array<string, mixed>>> */
    private array $cash = [];

    /** What the marketplace owes, by day. @var array<int, list<array<string, mixed>>> */
    private array $atTheMarket = [];

    /** @var array<string, array<int, list<array<string, mixed>>>> what the bank books, by account and day */
    private array $ledger = ['bank' => [], 'bank_two' => []];

    /** @var array<string, int> */
    private array $balance = [];

    /** @var array<string, int> how many of a kind there were: payouts of a payer, movements of an account */
    private array $count = [];

    /** What the shop sells on an ordinary day, about. */
    private int $aDay;

    private int $restricted;

    private function openTheAccounts(): void
    {
        $all = array_sum($this->wanted);
        $price = 0;

        foreach ($this->wanted as $at => $weight) {
            $price += intdiv($weight * $this->plan->products[$at]['price'], $all);
        }

        // Some 1.7 lines of 1.4 pieces make a basket.
        $this->aDay = max($this->plan->dinars(50), (int) round($price * 2.4 * $this->plan->ordersADay));
        $this->restricted = intdiv($this->aDay * 5, 1000) * 1000;
        $this->balance = ['bank' => intdiv($this->aDay * 50, 1000) * 1000 + $this->restricted, 'bank_two' => 150_000];

        for ($month = Calendar::month($this->plan->from); $month <= $this->plan->until; $month = Calendar::month($month, 1)) {
            $word = gmdate('Y-m', $month * 86400);
            $this->books('bank', $month, -intdiv($this->aDay, 2), 'transfer', 'RENT '.$word, 'Rent of the warehouse', 'company');
            $this->books('bank', $month + 26, -Money::share($this->aDay * 30, 600), 'transfer', 'WAGES '.$word, 'Wages of the month', 'bank');
            $this->books('bank', Calendar::month($month, 1) - 1, -$this->plan->dinars(5), 'fee', 'FEE '.$word, 'Fee for keeping the account', 'bank');
        }
    }

    /** A payment, told with the payout it went into once that is made. */
    private function charge(Chance $chance, string $payer, int $day, int $at, ?string $order, ?string $number, string $customer, string $way, int $amount, bool $isTaken, int $refunded = 0, ?int $refundedAt = null, ?string $reason = null, ?string $bill = null): string
    {
        $key = ($payer === 'later' ? 'ltr-' : 'chg-').($number ?? $bill);
        $fields = [
            'way' => $way === 'later' ? 'later' : $way, 'scheme' => $way === 'card' ? $chance->one(['visa' => 5, 'mastercard' => 4, 'knet' => $this->plan->country === 'KW' ? 9 : 0]) : null, 'amount' => $this->own($amount), 'currency' => $this->plan->currency,
            'order_key' => $order, 'order_number' => $number, 'invoice_number' => $bill === null ? null : str_replace('-again', '', $bill), 'customer' => $customer, 'made_at' => self::at($at, $this->end), 'is_test' => false,
        ];

        if (! $isTaken) {
            $this->tell($payer, 'charges', $key, $at + 30, ['state' => 'failed', 'said_state' => 'declined', 'captured' => $this->own(0), 'failure' => $chance->one(['not_enough_funds' => 5, 'declined' => 4, 'expired_card' => 2])] + $fields);

            return $key;
        }

        [$before, $after, $flat] = self::FEES[$payer === 'pay' && ! $this->plan->trades ? 'pay_abroad' : $payer];
        $fee = Money::share($amount, $day >= $this->stories->feeRises() ? $after : $before) + $this->plan->dinars($flat);
        $isRefunded = $refunded > 0 && $refundedAt !== null && $refundedAt <= $this->end;
        $this->taken[$payer][$day][] = ['key' => $key, 'amount' => $amount, 'fee' => $fee, 'at' => $isRefunded ? $refundedAt : $at + 60, 'fields' => $fields + [
            'state' => 'captured', 'said_state' => 'paid', 'captured' => $this->own($amount), 'refunded' => $this->own($isRefunded ? $refunded : 0), 'fee' => $this->own($fee), 'fee_tax' => $this->own(0), 'net' => $this->own($amount - $fee),
            'captured_at' => self::at($at + 60, $this->end),
        ]];

        if ($isRefunded) {
            $this->tell($payer, 'refunds', 'rfd-'.($number ?? $bill), $refundedAt, [
                'charge_key' => $key, 'order_key' => $order, 'amount' => $this->own($refunded), 'currency' => $this->plan->currency, 'state' => 'done', 'reason' => $reason, 'fee_back' => $this->own(0), 'made_at' => self::at($refundedAt, $this->end),
            ]);
            $this->offIt[$payer][$this->dayOf($refundedAt)][] = ['kind' => 'refund', 'for_kind' => 'refund', 'for_key' => 'rfd-'.($number ?? $bill), 'amount' => -$refunded, 'fee' => 0];
        } elseif ($payer === 'pay' && $way === 'card') {
            $this->mayBeDisputed($chance, $day, $key, $order, $amount);
        }

        return $key;
    }

    private function mayBeDisputed(Chance $chance, int $day, string $key, ?string $order, int $amount): void
    {
        $isOfTheStory = $this->plan->trades && $day === $this->ago(Stories::DISPUTED) && ! $this->stories->isTold('dispute');

        if (! $isOfTheStory && ! $chance->hits(20)) {
            return;
        }

        $opened = $this->moment($isOfTheStory ? $this->ago(4) : $day + $chance->between(15, 40), 9);

        if ($opened > $this->end) {
            return;
        }

        $answerBy = $isOfTheStory ? $this->moment($this->plan->until + 3, 18) : $opened + 14 * 86400;
        $closed = $opened + 30 * 86400;
        $isOver = $closed <= $this->end;
        $isWon = $chance->hits(4_000);
        $fee = $this->plan->dinars(5);
        $its = 'dsp-'.substr($key, 4);
        $this->tell('pay', 'disputes', $its, $isOver ? $closed : $opened, [
            'charge_key' => $key, 'order_key' => $order, 'amount' => $this->own($amount), 'currency' => $this->plan->currency, 'fee' => $this->own($fee), 'reason' => $chance->one(['not_received' => 5, 'not_recognised' => 4, 'not_as_described' => 3]),
            'state' => $isOver ? ($isWon ? 'won' : 'lost') : ($isOfTheStory || $answerBy > $this->end ? 'open' : 'in_review'), 'opened_at' => self::at($opened, $this->end), 'answer_by' => gmdate('Y-m-d\TH:i:s\Z', $answerBy), 'closed_at' => self::at($closed, $this->end), 'recovered' => $this->own($isOver && $isWon ? $amount : 0),
        ]);
        $this->offIt['pay'][$this->dayOf($opened)][] = ['kind' => 'dispute', 'for_kind' => 'dispute', 'for_key' => $its, 'amount' => -$amount, 'fee' => $fee];
        $isWon && $this->offIt['pay'][$this->dayOf($closed)][] = ['kind' => 'dispute', 'for_kind' => 'dispute', 'for_key' => $its, 'amount' => $amount, 'fee' => 0];
        $isOfTheStory && $this->stories->tell('dispute', [$this->ago(4), $this->plan->until + 3], 'pay', 'disputes', [$its], ['disputed' => $this->own($amount), 'fee' => $this->own($fee)]);
    }

    private function payOut(int $day): void
    {
        $weekday = Calendar::weekday($day);
        ($this->plan->trades ? $weekday <= 4 : $weekday >= 1 && $weekday <= 5) && $this->paysOut('pay', $day);
        $weekday === 1 && $this->has('later') && $this->paysOut('later', $day);
        $day % 14 === 4 && $this->has('market') && $this->theMarketPaysOut($day);
        $this->plan->trades && $this->handsOver($day);
    }

    /** Everything a payment company holds from before today, less what went back. Nothing is paid out where nothing would be left. */
    private function paysOut(string $payer, int $day): void
    {
        $charges = array_merge(...array_values(array_filter($this->taken[$payer] ?? [], static fn (int $one): bool => $one < $day, ARRAY_FILTER_USE_KEY)));
        $others = array_merge(...array_values(array_filter($this->offIt[$payer] ?? [], static fn (int $one): bool => $one < $day, ARRAY_FILTER_USE_KEY)));

        if ($charges === [] || array_sum(array_column($charges, 'amount')) + array_sum(array_column($others, 'amount')) - array_sum(array_column([...$charges, ...$others], 'fee')) <= 0) {
            return;
        }

        $number = $this->next($payer.'.payout');
        $key = "po-{$payer}-{$number}";
        $isShort = $payer === 'pay' && $this->plan->trades && $day >= $this->ago(Stories::SHORT) && count($charges) >= 3 && ! $this->stories->isTold('payout_short');
        $isLate = $payer === 'pay' && $this->plan->trades && $day >= $this->ago(Stories::LATE) && ! $this->stories->isTold('payout_late');
        $left = $isShort ? $charges[intdiv(count($charges), 2)] : null;
        $items = [];

        foreach ($charges as $one) {
            $this->tell($payer, 'charges', $one['key'], max($one['at'], $this->moment($day, 6)), $one['fields'] + ['payout_key' => $key, 'expected_on' => Calendar::told($day + self::TO_THE_BANK)]);
            $one === $left || $items[] = ['kind' => 'charge', 'for_kind' => 'charge', 'for_key' => $one['key'], 'amount' => $one['amount'], 'fee' => $one['fee']];
        }

        $amount = $this->makesAPayout($payer, $key, $day, [...$items, ...$others], $this->plan->currency, 'bank', $isLate ? Stories::LATE_BY : 0);
        $isLate && $this->stories->tell('payout_late', [$day, $day + self::TO_THE_BANK + Stories::LATE_BY], $payer, 'payouts', [$key], ['amount' => $this->own($amount), 'days_late' => (string) Stories::LATE_BY]);
        $isShort && $this->stories->tell('payout_short', [$day], $payer, 'payouts', [$key, $left['key'], $left['fields']['order_key']], ['paid' => $this->own($amount), 'missing' => $this->own($left['amount'] - $left['fee'])]);

        foreach (['taken', 'offIt'] as $kept) {
            $this->{$kept}[$payer] = array_filter($this->{$kept}[$payer] ?? [], static fn (int $one): bool => $one >= $day, ARRAY_FILTER_USE_KEY);
        }
    }

    /**
     * One payout: the sum of its items and nothing else, at the bank two days later.
     *
     * @param  list<array{kind: string, for_kind: ?string, for_key: ?string, amount: int, fee: int}>  $items
     */
    private function makesAPayout(string $payer, string $key, int $day, array $items, string $currency, string $account, int $late = 0): int
    {
        $sum = static fn (string ...$kinds): int => array_sum(array_column(array_filter($items, static fn (array $one): bool => in_array($one['kind'], $kinds, true)), 'amount'));
        $fees = array_sum(array_column($items, 'fee')) - $sum('commission', 'fulfilment', 'storage');
        $amount = array_sum(array_column($items, 'amount')) - array_sum(array_column($items, 'fee'));
        $arrives = $day + self::TO_THE_BANK + $late;
        $reference = strtoupper(str_replace(['po-', '_'], '', $key));
        $told = static fn (int $one): string => Money::told($one, $currency);

        $this->tellUnlessSilent($payer, 'payouts', $key, $this->moment($arrives <= $this->plan->until ? $arrives : $day, 7), [
            'state' => $arrives <= $this->plan->until ? 'paid' : 'on_the_way', 'said_state' => $arrives <= $this->plan->until ? 'paid' : 'in_transit', 'made_on' => Calendar::told($day), 'expected_on' => Calendar::told($day + self::TO_THE_BANK), 'arrived_on' => $this->known($arrives),
            'amount' => $told($amount), 'currency' => $currency, 'gross' => $told($sum('charge', 'cod')), 'fees' => $told($fees), 'refunds' => $told(-$sum('refund', 'dispute')), 'held_back' => $told(0), 'released' => $told(0), 'other' => $told($sum('advertising')),
            'reference' => $reference, 'account_hint' => $account === 'bank' ? '0417' : '0982',
        ], ['payout_items' => array_map(static fn (array $one, int $which): array => [
            'key' => 'i'.($which + 1), 'kind' => $one['kind'], 'for_kind' => $one['for_kind'], 'for_key' => $one['for_key'], 'amount' => $told($one['amount']), 'fee' => $told($one['fee']), 'net' => $told($one['amount'] - $one['fee']), 'currency' => $currency,
        ], $items, array_keys($items))], $this->moment($day, 7));
        $this->books($account, $arrives, $amount, 'payout', $reference, $this->sources[$payer]['name'].' '.$reference, 'company');

        return $amount;
    }

    /** What happened after a source fell silent is not told by it, though the bank may show what came of it. */
    private function tellUnlessSilent(string $source, string $dataset, string $key, int $at, array $fields, array $below, int $began): void
    {
        $began <= $this->until($source) && $this->tell($source, $dataset, $key, $at, $fields, $below);
    }

    /** What the marketplace owes for an order, less its commission and what sending it cost. */
    private function sellsAtTheMarket(Chance $chance, int $day, string $key, int $total, ?int $backOn): void
    {
        $this->atTheMarket[$day][] = ['kind' => 'charge', 'for_kind' => 'order', 'for_key' => $key, 'amount' => $total, 'fee' => 0];
        $this->atTheMarket[$day][] = ['kind' => 'commission', 'for_kind' => 'order', 'for_key' => $key, 'amount' => -Money::share($total, 1_200), 'fee' => 0];
        $this->atTheMarket[$day][] = ['kind' => 'fulfilment', 'for_kind' => 'order', 'for_key' => $key, 'amount' => -$chance->between(1_100, 1_900), 'fee' => 0];

        if ($backOn !== null) {
            $this->atTheMarket[$backOn][] = ['kind' => 'refund', 'for_kind' => 'order', 'for_key' => $key, 'amount' => -$total, 'fee' => 0];
            $this->atTheMarket[$backOn][] = ['kind' => 'commission', 'for_kind' => 'order', 'for_key' => $key, 'amount' => Money::share($total, 1_200), 'fee' => 0];
        }
    }

    private function theMarketPaysOut(int $day): void
    {
        $items = array_merge(...array_values(array_filter($this->atTheMarket, static fn (int $one): bool => $one < $day, ARRAY_FILTER_USE_KEY)));
        $sold = array_sum(array_column($items, 'amount'));

        if ($sold <= 0) {
            return;
        }

        $items[] = ['kind' => 'storage', 'for_kind' => null, 'for_key' => null, 'amount' => -Money::share($sold, 90), 'fee' => 0];
        $items[] = ['kind' => 'advertising', 'for_kind' => null, 'for_key' => null, 'amount' => -Money::share($sold, 210), 'fee' => 0];
        $this->makesAPayout('market', 'po-market-'.$this->next('market.payout'), $day, $items, 'AED', 'bank_two');
        $this->atTheMarket = array_filter($this->atTheMarket, static fn (int $one): bool => $one >= $day, ARRAY_FILTER_USE_KEY);
    }

    /** What was collected at doors until five days ago, every Sunday. Once the carrier keeps it for nineteen days. */
    private function handsOver(int $day): void
    {
        $late = $this->stories->keptOr('cod_kept.on');

        if ($late === null && $day >= $this->ago(Stories::CASH_KEPT) && Calendar::weekday($day) === 0) {
            $oldest = min([$day - 1, ...array_keys($this->cash)]);
            $late = $this->stories->keep('cod_kept.on', $oldest + 19);
        }

        $isIt = $late === $day;

        if (! $isIt && (Calendar::weekday($day) !== 0 || ($late !== null && $day < $late))) {
            return;
        }

        $its = array_merge(...array_values(array_filter($this->cash, static fn (int $one): bool => $one <= $day - 5, ARRAY_FILTER_USE_KEY)));

        if ($its === []) {
            return;
        }

        $key = 'po-carrier-'.$this->next('carrier.payout');
        $items = array_map(static fn (array $one): array => ['kind' => 'cod', 'for_kind' => 'parcel', 'for_key' => $one['key'], 'amount' => $one['amount'], 'fee' => $one['fee']], $its);

        foreach ($its as $one) {
            $this->tell('carrier', 'parcels', $one['key'], $this->moment($day, 7), ['cod_payout_key' => $key] + $one['fields'], $one['below']);
        }

        $amount = $this->makesAPayout('carrier', $key, $day, $items, $this->plan->currency, 'bank');
        $isIt && $this->stories->tell('cod_kept', [$day - 19, $day], 'carrier', 'payouts', [$key], ['kept' => $this->own(array_sum(array_column($items, 'amount'))), 'handed_over' => $this->own($amount), 'days' => '19']);
        $this->cash = array_filter($this->cash, static fn (int $one): bool => $one > $day - 5, ARRAY_FILTER_USE_KEY);
    }

    /** What is owed and not paid on the last evening is told as it stands. */
    private function whatIsPaidLater(): void
    {
        foreach ($this->taken as $payer => $days) {
            foreach (array_merge(...array_values($days)) as $one) {
                $this->tell($payer, 'charges', $one['key'], $one['at'], $one['fields']);
            }
        }

        foreach (array_merge(...array_values($this->cash)) as $one) {
            $this->tell('carrier', 'parcels', $one['key'], $one['at'], $one['fields'], $one['below']);
        }

        if ($this->plan->trades) {
            $change = $this->stories->feeRises();
            $this->stories->tell('fee_rose', [$change], 'pay', 'charges', [], ['before' => '2.40', 'after' => '2.75', 'of_a_hundred_costs_more' => Money::told(Money::share($this->plan->dinars(100), 35), $this->plan->currency)]);
            $this->stories->tell('restricted', [$this->plan->until], 'bank', 'balances', ['bal-restricted-'.Calendar::told($this->plan->until)], ['booked' => $this->own($this->balance['bank']), 'restricted' => $this->own($this->restricted), 'free' => $this->own($this->balance['bank'] - $this->restricted)]);
        }
    }

    private function next(string $what): int
    {
        return $this->count[$what] = ($this->count[$what] ?? 0) + 1;
    }

    /** @param  ?array{0: int, 1: string, 2: int}  $from  the amount in the other currency, the currency, and the rate in millionths */
    private function books(string $account, int $day, int $amount, string $kind, string $reference, string $about, string $side, ?array $from = null): void
    {
        if ($day >= $this->plan->from && $day <= $this->plan->until && $amount !== 0) {
            $this->ledger[$account][$day][] = [$amount, $kind, $reference, $about, $side, $from];
        }
    }

    /** What is owed in dollars, paid out of the main account at the rate of the day. */
    private function paysInDollars(int $day, int $dollars, string $reference, string $about): void
    {
        $rate = $this->rate('USD', $day);
        $this->books('bank', $day, -Money::turned($dollars, $rate, 'USD', $this->plan->currency), 'card', $reference, $about, 'company', $this->plan->currency === 'USD' ? null : [-$dollars, 'USD', $rate]);
    }

    /** What one unit of a currency is in that of the company, in millionths. It breathes a little, as rates do. */
    private function rate(string $of, int $day): int
    {
        $dinars = ['USD' => 307_500, 'AED' => 83_730, 'KWD' => 1_000_000, 'SAR' => 82_000];

        return $of === $this->plan->currency ? 1_000_000 : intdiv($dinars[$of] * (10_000 + (int) round(25 * sin($day / 9))) * 100, $dinars[$this->plan->currency]);
    }

    /** The day as the bank shows it: each movement with what the account holds after it, and the balances of the evening. */
    private function book(int $day): void
    {
        if (gmdate('j', $day * 86400) === '8' && $this->has('bank_two') && $this->balance['bank_two'] > 200_000) {
            // Its own money goes from one account to the other: nobody earned anything by it.
            $dirhams = intdiv($this->balance['bank_two'] * 8, 1_000) * 100;
            $rate = $this->rate('AED', $day);
            $reference = 'OWN '.Calendar::told($day);
            $this->books('bank_two', $day, -$dirhams, 'transfer', $reference, 'To the main account', 'company');
            $this->books('bank', $day, Money::turned($dirhams, $rate, 'AED', $this->plan->currency), 'transfer', $reference, 'From the dirham account', 'company', $this->plan->currency === 'AED' ? null : [$dirhams, 'AED', $rate]);
        }

        foreach (['bank', 'bank_two'] as $account) {
            if (! $this->has($account)) {
                continue;
            }

            $currency = $this->sources[$account]['currency'];

            foreach ($this->ledger[$account][$day] ?? [] as [$amount, $kind, $reference, $about, $side, $from]) {
                $this->balance[$account] += $amount;
                $this->tell($account, 'movements', 'mov-'.$this->next($account.'.movement'), $this->moment($day, 8), [
                    'state' => 'booked', 'booked_on' => Calendar::told($day), 'value_on' => Calendar::told($day), 'amount' => Money::told($amount, $currency), 'currency' => $currency, 'kind' => $kind, 'reference' => $reference, 'about' => $about, 'other_side_kind' => $side,
                    'balance_after' => Money::told($this->balance[$account], $currency),
                ] + ($from === null ? [] : ['original_amount' => Money::told($from[0], $from[1]), 'original_currency' => $from[1], 'rate' => sprintf('%d.%06d', intdiv($from[2], 1_000_000), $from[2] % 1_000_000)]));
            }

            self::forget($this->ledger[$account], $day);
            $kinds = $account === 'bank' && $this->plan->trades ? ['booked' => $this->balance[$account], 'restricted' => $this->restricted, 'available' => $this->balance[$account] - $this->restricted] : ['booked' => $this->balance[$account]];

            foreach ($kinds as $kind => $amount) {
                $this->tell($account, 'balances', "bal-{$kind}-".Calendar::told($day), $this->moment($day, 23), ['at' => self::at($this->moment($day, 23), $this->end), 'kind' => $kind, 'amount' => Money::told($amount, $currency), 'currency' => $currency]);
            }
        }
    }
}
