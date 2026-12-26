<?php

declare(strict_types=1);

namespace World;

/** What a company runs its business on: servers, what they cost and do, whether they answer, and the work on them. */
trait Systems
{
    /** Service, category, what a day costs in cents where nobody buys, and in cents for each hundred orders or subscribers, name and machine. */
    private const RUNNING = [
        'srv-front' => ['Compute', 'compute', 410, 45, 'server', 34], 'srv-back' => ['Compute', 'compute', 620, 70, 'server', 47], 'srv-old' => ['Compute', 'compute', 320, 0, 'server', 1],
        'db-main' => ['Database', 'database', 540, 60, 'database', 38], 'bucket-media' => ['Storage', 'storage', 95, 20, 'bucket', null], 'net-edge' => ['Network', 'network', 130, 38, 'network', null],
    ];

    /** @var array<string, int> cents by month */
    private array $cloudBill = [];

    private function project(): string
    {
        return $this->plan->subscribersADay > 0 ? 'dawam' : 'shop-site';
    }

    private function buildTheSystems(): void
    {
        $made = $this->plan->from - 200;

        foreach (self::RUNNING as $key => [, , $aDay, , $kind, $busy]) {
            $this->tell('cloud', 'resources', $key, $this->moment($this->plan->from, 1), [
                'kind' => $kind, 'name' => $key.'.invalid', 'project_key' => $this->project(), 'region' => 'gulf-1', 'state' => 'on', 'cpu' => $kind === 'server' ? '4' : null, 'memory_mb' => $kind === 'server' ? 16_384 : null, 'disk_gb' => 200, 'price_month' => Money::told($aDay * 30, 'USD'), 'currency' => 'USD', 'made_at' => gmdate('Y-m-d\TH:i:s\Z', $this->moment($made, 9)),
                'tags' => $busy === 1 ? [] : ['team' => 'web'],
            ]);
        }

        $this->tell('cloud', 'resources', 'lic-design', $this->moment($this->plan->from, 1), ['kind' => 'seat_plan', 'name' => 'Rasm design tool example', 'state' => 'on', 'seats' => 25, 'seats_used' => 9, 'price_month' => '300.00', 'currency' => 'USD', 'renews_on' => Calendar::told($this->plan->until + 26)]);
        $this->tell('cloud', 'resources', 'crt-shop', $this->moment($this->plan->from, 1), ['kind' => 'certificate', 'name' => 'shop.marsa.example', 'state' => 'ending', 'ends_on' => Calendar::told($this->plan->until + 12), 'project_key' => $this->project()]);
        $this->tell('cloud', 'resources', 'dom-shop', $this->moment($this->plan->from, 1), ['kind' => 'domain', 'name' => 'marsa.example', 'state' => 'on', 'price_month' => '1.50', 'currency' => 'USD', 'renews_on' => Calendar::told($this->plan->until + 58)]);

        foreach ([['mls-1', 'New checkout', $this->ago(40), $this->ago(12), $this->ago(9)], ['mls-2', 'Second warehouse', $this->ago(30), $this->plan->until + 15, null]] as [$key, $title, $began, $due, $done]) {
            $this->tell('code', 'work_items', $key, $this->moment(max($this->plan->from, $done ?? $began), 9), ['project_key' => $this->project(), 'kind' => 'milestone', 'title' => $title, 'state' => $done === null ? 'open' : 'closed', 'made_at' => gmdate('Y-m-d\TH:i:s\Z', $this->moment($began, 9)), 'due_on' => Calendar::told($due), 'closed_at' => $done === null ? null : self::at($this->moment($done, 9), $this->end)]);
        }
    }

    private function runTheSystems(int $day): void
    {
        $chance = Chance::of($this->plan->seed, 'systems', $day);
        $busy = $this->number - 1000 > 0 ? array_sum($this->soldToday) + count($this->subscribers) : 0;
        $told = Calendar::told($day);

        foreach (self::RUNNING as $key => [$service, $category, $aDay, $more, , $cpu]) {
            $this->costs($day, $key, $service, $category, $aDay + intdiv($busy * $more, 100), 'usage', $key);
            $cpu === null || $this->tell('cloud', 'usage_days', "{$told}|{$key}|cpu", $this->moment($day + 1, 3), ['on_day' => $told, 'measure' => 'cpu', 'value' => $cpu === 1 ? sprintf('0.%d', $chance->between(6, 9)) : (string) ($cpu + $chance->between(-6, 9)), 'unit' => 'percent', 'limit' => '100', 'project_key' => $this->project(), 'resource_key' => $key]);
        }

        // From a day on, one program asks the model three times for every answer.
        $times = $day >= $this->ago(Stories::ASKED_THRICE) ? 3 : 1;
        $asked = (40 + $busy * 6) * $times;
        $this->costs($day, 'ai', 'Language model', 'ai', max(5, intdiv($asked * 18, 10)), 'usage', null);

        foreach (['tokens_in' => $asked * 1_400, 'tokens_out' => $asked * 260, 'calls' => $asked] as $measure => $value) {
            $this->tell('cloud', 'usage_days', "{$told}|ai|{$measure}", $this->moment($day + 1, 3), ['on_day' => $told, 'measure' => $measure, 'value' => (string) $value, 'unit' => $measure === 'calls' ? 'number' : 'tokens', 'project_key' => $this->project(), 'model' => 'invented-large']);
        }

        if (gmdate('j', $day * 86400) === '2') {
            $this->costs($day, 'lic-design', 'Rasm design tool example', 'tool', 30_000, 'fixed', 'lic-design');
        } elseif (gmdate('j', $day * 86400) === '4') {
            $month = gmdate('Y-m', Calendar::month($day, -1) * 86400);
            ($this->cloudBill[$month] ?? 0) > 0 && $this->paysInDollars($day, $this->cloudBill[$month], 'SAHAB '.$month, 'Sahab Cloud example');
        }

        $this->isWatched($chance, $day);
        $this->isBuilt($chance, $day);

        if ($day === $this->plan->until) {
            $idle = self::RUNNING['srv-old'][2];
            $this->stories->tell('idle_server', [$this->ago(30), $day], 'cloud', 'resources', ['srv-old'], ['a_month' => Money::told($idle * 30, 'USD'), 'busy_percent' => '1']);
            $this->stories->tell('unused_seats', [$day], 'cloud', 'resources', ['lic-design'], ['unused' => '16', 'a_month' => '192.00']);
            $this->stories->tell('model_asked_thrice', [$this->ago(Stories::ASKED_THRICE)], 'cloud', 'cost_lines', ['ai'], ['times' => '3']);
        } elseif ($day === $this->ago(Stories::NO_RATE) && $this->plan->trades) {
            $this->tell('cloud', 'cost_lines', $told.'|dom-abroad', $this->moment($day, 12), ['on_day' => $told, 'service' => 'Domain in Sweden', 'category' => 'network', 'amount' => '240.00', 'currency' => 'SEK', 'kind' => 'fixed', 'is_estimate' => false, 'project_key' => $this->project()]);
            $this->stories->tell('no_rate', [$day], 'cloud', 'cost_lines', [$told.'|dom-abroad'], ['amount' => '240.00', 'currency' => 'SEK']);
        }
    }

    private function costs(int $day, string $key, string $service, string $category, int $cents, string $kind, ?string $resource): void
    {
        $month = gmdate('Y-m', $day * 86400);
        $this->cloudBill[$month] = ($this->cloudBill[$month] ?? 0) + $cents;
        $this->tell('cloud', 'cost_lines', Calendar::told($day).'|'.$key, $this->moment($day + 1, 3), [
            'on_day' => Calendar::told($day), 'service' => $service, 'project_key' => $resource === 'srv-old' ? null : $this->project(), 'resource_key' => $resource, 'category' => $category, 'region' => 'gulf-1', 'amount' => Money::told($cents, 'USD'), 'currency' => 'USD', 'kind' => $kind, 'is_estimate' => false, 'bill' => 'SAHAB '.$month,
        ]);
    }

    private function isWatched(Chance $chance, int $day): void
    {
        $told = Calendar::told($day);

        foreach (['checkout' => 180, 'api' => 95, 'admin' => 240] as $service => $middle) {
            $isDown = $service === 'checkout' && $day === $this->ago(Stories::WAS_DOWN);
            $isUnseen = $service === 'api' && $day === $this->ago(Stories::NOT_WATCHED);
            $watched = $isUnseen ? 61_200 : 86_400;
            $down = $isDown ? 2_820 : ($chance->hits(300) ? 60 * $chance->between(1, 4) : 0);
            $middle += $chance->between(-15, 25);
            $calls = $middle * 40 + $chance->between(0, 900);
            $this->tell('watch', 'service_checks', "{$told}|{$service}", $this->moment($day + 1, 1), ['on_day' => $told, 'service_key' => $service, 'name' => $service.'.marsa.example', 'project_key' => $this->project(), 'watched_seconds' => $watched, 'up_seconds' => $watched - $down, 'down_seconds' => $down, 'checks' => intdiv($watched, 60), 'failed' => intdiv($down, 60),
                'p50_ms' => $middle, 'p95_ms' => $middle * 3 + $chance->between(0, 90), 'errors' => intdiv($calls, 400) + ($isDown ? 212 : 0), 'calls' => $calls]);

            if ($down > 0) {
                $at = $this->moment($day, 13, $chance->between(0, 3_000));
                $this->tell('watch', 'incidents', "out-{$told}-{$service}", $at + $down, ['service_key' => $service, 'project_key' => $this->project(), 'kind' => 'outage', 'severity' => $isDown ? 'critical' : 'low', 'state' => 'closed', 'opened_at' => self::at($at, $this->end), 'closed_at' => self::at($at + $down, $this->end), 'count' => 1, 'code' => 'http_503']);
                $isDown && $this->stories->tell('service_down', [$day], 'watch', 'incidents', ["out-{$told}-{$service}"], ['minutes' => '47']);
            }

            $isUnseen && $this->stories->tell('not_watched', [$day], 'watch', 'service_checks', ["{$told}|{$service}"], ['hours_unseen' => '7', 'minutes_down' => (string) intdiv($down, 60)]);
        }
    }

    /** What was asked for, changed, tried and published. Nobody is named in it. */
    private function isBuilt(Chance $chance, int $day): void
    {
        if (Calendar::isWeekend($day)) {
            return;
        }

        for ($left = $chance->about(0.8); $left > 0; $left--) {
            $number = $this->next('issue');
            [$at, $closed] = [$this->moment($day, 9, $chance->between(0, 25_000)), $this->moment($day + $chance->between(1, 24), 14)];
            $isDone = $closed <= $this->end;
            $this->tell('code', 'work_items', 'iss-'.$number, $isDone ? $closed : $at, ['project_key' => $this->project(), 'kind' => 'issue', 'number' => (string) $number, 'title' => $chance->one(['The basket forgets a coupon' => 1, 'Page of an article opens slowly' => 1, 'Wrong word on the invoice' => 1, 'A report leaves out a day' => 1]), 'parent_key' => $number % 5 === 0 ? 'mls-2' : null, 'state' => $isDone ? 'closed' : 'open', 'labels' => [$number % 3 === 0 ? 'fault' : 'wish'], 'made_at' => self::at($at, $this->end), 'closed_at' => self::at($closed, $this->end)]);
        }

        for ($left = $chance->about(1.1); $left > 0; $left--) {
            $number = $this->next('change');
            [$at, $merged] = [$this->moment($day, 10, $chance->between(0, 20_000)), $this->moment($day + $chance->between(0, 5), 16, $chance->between(0, 5_000))];
            $isDone = $merged <= $this->end;
            $this->tell('code', 'work_items', 'chn-'.$number, $isDone ? $merged : $at, ['project_key' => $this->project(), 'kind' => 'change', 'number' => (string) $number, 'state' => $isDone ? 'merged' : 'open', 'made_at' => self::at($at, $this->end), 'merged_at' => self::at($merged, $this->end), 'closed_at' => self::at($merged, $this->end)]);
            $isRed = $chance->hits(1_300);
            $this->tell('code', 'work_items', 'run-'.$number, $at + 900, ['project_key' => $this->project(), 'kind' => 'run', 'number' => (string) $number, 'parent_key' => 'chn-'.$number, 'state' => $isRed ? 'failed' : 'passed', 'made_at' => self::at($at + 300, $this->end), 'closed_at' => self::at($at + 900, $this->end)]);
        }

        if ($day % 14 === 5) {
            $number = $this->next('release');
            $this->tell('code', 'work_items', 'rel-'.$number, $this->moment($day, 17), ['project_key' => $this->project(), 'kind' => 'release', 'number' => (string) $number, 'state' => 'published', 'made_at' => self::at($this->moment($day, 17), $this->end), 'version' => '4.'.$number.'.0', 'is_prerelease' => false]);
        }
    }
}
