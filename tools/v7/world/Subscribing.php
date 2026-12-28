<?php

declare(strict_types=1);

namespace World;

/** People who pay every month for a service, or stop doing so. Only for a company that sells one. */
trait Subscribing
{
    /** Name, service, price of a month in dollars, how often it is chosen. */
    private const PLANS = ['plan-solo' => ['Solo', 'dawam', 29, 50], 'plan-team' => ['Team', 'dawam', 79, 30], 'plan-books' => ['Books', 'fatora', 49, 20]];

    /** @var array<string, array<string, mixed>> those who have not ended */
    private array $subscribers = [];

    /** @var array<int, list<string>> whose month is over on a day */
    private array $due = [];

    /** @var array<int, list<array{0: string, 1: string}>> what is tried once more */
    private array $again = [];

    private function subscribe(int $day): void
    {
        if (! $this->has('billing')) {
            return;
        }

        $chance = Chance::of($this->plan->seed, 'subscribe', $day);

        if ($day === $this->plan->from) {
            foreach (self::PLANS as $key => [$name, $project, $price]) {
                $this->tell('billing', 'plans', $key, $this->moment($day, 1), ['name' => $name, 'project_key' => $project, 'price' => $price.'.00', 'currency' => $this->plan->currency, 'every' => 'month', 'every_count' => 1, 'state' => 'on', 'limits' => ['people' => $price > 50 ? 25 : 5]]);
            }

            for ($left = (int) round($this->plan->subscribersADay * 110); $left > 0; $left--) {
                $this->joins($chance, $day - $chance->between(20, 400), $day);
            }
        }

        for ($left = $chance->about($this->plan->subscribersADay * (0.75 + 0.5 * ($day - $this->plan->from) / max(1, $this->plan->until - $this->plan->from))); $left > 0; $left--) {
            $this->joins($chance, $day, $day);
        }

        foreach ($this->again[$day] ?? [] as [$key, $bill]) {
            $this->isTriedAgain($chance, $day, $key, $bill);
        }

        foreach ($this->due[$day] ?? [] as $key) {
            isset($this->subscribers[$key]) && $this->nextMonth($chance, $day, $key);
        }

        unset($this->due[$day], $this->again[$day]);
        $this->isUsed($chance, $day);
    }

    private function joins(Chance $chance, int $since, int $day): void
    {
        $plan = (string) $chance->one(array_map(static fn (array $one): int => $one[3], self::PLANS));
        $key = 'sub-'.$this->next('subscription');
        $at = $this->moment($since, $chance->between(7, 20), $chance->between(0, 3_599));
        $this->subscribers[$key] = ['plan' => $plan, 'at' => $at, 'since' => $since, 'customer' => 'person:'.++$this->people, 'months' => 0, 'state' => $since === $day ? 'trial' : 'active', 'trial_until' => $since + 14];
        $next = $since === $day ? $since + 14 : $this->monthAfter($since, $day);
        $this->due[$next][] = $key;
        $this->tellASubscriber($key, max($at, $this->moment($this->plan->from, 1)), $next);
    }

    /** The first day from a given one on that a month begins for somebody who came on another. */
    private function monthAfter(int $since, int $day): int
    {
        $of = min(28, (int) gmdate('j', $since * 86400)) - 1;
        $next = Calendar::month($day) + $of;

        return $next >= $day ? $next : Calendar::month($day, 1) + $of;
    }

    private function tellASubscriber(string $key, int $at, ?int $until, ?int $ended = null, ?string $why = null): void
    {
        $one = $this->subscribers[$key];
        [, $project, $price] = self::PLANS[$one['plan']];
        $this->tell('billing', 'subscriptions', $key, $at, [
            'customer' => $one['customer'], 'plan_key' => $one['plan'], 'state' => $one['state'], 'said_state' => $one['state'], 'started_at' => self::at($one['at'], $this->end), 'trial_ends_at' => gmdate('Y-m-d\TH:i:s\Z', $one['at'] + 14 * 86400), 'from_at' => $at <= $this->end ? self::at($at, $this->end) : null,
            'to_at' => $until === null ? null : gmdate('Y-m-d\TH:i:s\Z', $this->moment($until, 0)), 'ended_at' => self::at($ended, $this->end), 'end_reason' => $why, 'seats' => 1, 'price' => $price.'.00', 'currency' => $this->plan->currency, 'every' => 'month', 'every_count' => 1, 'project_key' => $project,
        ]);
    }

    private function nextMonth(Chance $chance, int $day, string $key): void
    {
        $one = &$this->subscribers[$key];
        $isTrial = $one['state'] === 'trial';
        $at = $this->moment($day, 6, $chance->between(0, 9_000));

        if ($chance->hits($isTrial ? 4_300 : ($one['months'] < 3 ? 650 : 280))) {
            $one['state'] = 'ended';
            $this->tellASubscriber($key, $at, null, $at, $isTrial ? 'trial_not_taken' : $chance->one(['too_expensive' => 4, 'not_used' => 4, 'went_elsewhere' => 2]));
            unset($this->subscribers[$key]);

            return;
        }

        if ($isTrial || ($one['plan'] === 'plan-solo' && $chance->hits(180))) {
            $one['plan'] = $isTrial ? $one['plan'] : 'plan-team';
            $one['state'] = 'active';
            $one['since'] = $isTrial ? $day : $one['since'];
            $this->tellASubscriber($key, $at, $this->monthAfter($one['since'], $day + 1));
        }

        $one['months']++;
        $next = $this->monthAfter($one['since'], $day + 1);
        $this->due[$next][] = $key;
        $number = $this->next('bill');
        $isPaid = ! $chance->hits(600);
        $isDouble = $isPaid && $day >= $this->ago(Stories::BILLED_TWICE) && ! $this->stories->isTold('billed_twice');
        $this->bill($chance, 'bil-'.$number, $key, $day, $at, $next - 1, $isPaid ? 'paid' : 'open');

        if ($isDouble) {
            $this->bill($chance, 'bil-'.$this->next('bill'), $key, $day, $at + 40, $next - 1, 'paid');
            $this->stories->tell('billed_twice', [$day], 'billing', 'bills', ['bil-'.$number, 'bil-'.($number + 1), $key], ['too_much' => self::PLANS[$one['plan']][2].'.00']);
        } elseif (! $isPaid) {
            $this->again[$day + 4][] = [$key, 'bil-'.$number];
        }
    }

    private function bill(Chance $chance, string $bill, string $key, int $day, int $at, int $until, string $state, ?int $paidAt = null, bool $isNew = true): void
    {
        $one = $this->subscribers[$key];
        $price = self::PLANS[$one['plan']][2] * 100;
        $this->tell('billing', 'bills', $bill, $paidAt ?? $at, [
            'subscription_key' => $key, 'customer' => $one['customer'], 'number' => strtoupper($bill), 'state' => $state, 'issued_at' => self::at($at, $this->end), 'due_on' => Calendar::told($day), 'paid_at' => $state === 'paid' ? self::at($paidAt ?? $at + 60, $this->end) : null, 'total' => $this->own($price), 'tax' => $this->own(0),
            'paid' => $this->own($state === 'paid' ? $price : 0), 'currency' => $this->plan->currency, 'from_day' => Calendar::told($day), 'to_day' => Calendar::told($until), 'credit' => $this->own(0),
        ]);
        $isNew && $this->charge($chance, 'pay', $day, $at, null, null, $one['customer'], 'card', $price, $state === 'paid', bill: $bill);
    }

    private function isTriedAgain(Chance $chance, int $day, string $key, string $bill): void
    {
        if (! isset($this->subscribers[$key])) {
            return;
        }

        $at = $this->moment($day, 6, 600);
        $first = $day - 4;
        $isPaid = $chance->hits(7_800);
        $this->bill($chance, $bill, $key, $first, $this->moment($first, 6), $this->monthAfter($this->subscribers[$key]['since'], $first + 1) - 1, $isPaid ? 'paid' : 'written_off', $at, false);
        $this->charge($chance, 'pay', $day, $at, null, null, $this->subscribers[$key]['customer'], 'card', self::PLANS[$this->subscribers[$key]['plan']][2] * 100, $isPaid, bill: $bill.'-again');

        if (! $isPaid) {
            $this->subscribers[$key]['state'] = 'ended';
            $this->tellASubscriber($key, $at, null, $at, 'not_paid');
            unset($this->subscribers[$key]);
        }
    }

    /** How much the services are used, as the app store and the services themselves count it. */
    private function isUsed(Chance $chance, int $day): void
    {
        $there = array_count_values(array_map(static fn (array $one): string => self::PLANS[$one['plan']][1], $this->subscribers));

        foreach (['dawam', 'fatora'] as $project) {
            $people = $there[$project] ?? 0;
            $active = (int) round($people * (Calendar::isWeekend($day) ? 0.35 : 0.8) * $chance->between(92, 108) / 100);

            foreach (['active_people' => $active, 'installs' => $chance->about($this->plan->subscribersADay * 3), 'removals' => $chance->about($this->plan->subscribersADay), 'feature:reports' => (int) round($active * 0.4), 'feature:reminders' => (int) round($active * 0.12)] as $measure => $value) {
                $this->tell('apps', 'usage_days', Calendar::told($day)."|{$project}|{$measure}", $this->moment($day + 1, 4), ['on_day' => Calendar::told($day), 'measure' => $measure, 'value' => (string) $value, 'unit' => 'number', 'project_key' => $project, 'platform' => 'all']);
            }

            $this->tell('apps', 'usage_days', Calendar::told($day)."|{$project}|crash_free", $this->moment($day + 1, 4), ['on_day' => Calendar::told($day), 'measure' => 'crash_free', 'value' => sprintf('99.%02d', $chance->between(41, 96)), 'unit' => 'percent', 'project_key' => $project, 'platform' => 'all']);
        }
    }
}
