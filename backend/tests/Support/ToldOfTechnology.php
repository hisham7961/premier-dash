<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One of everything that services tell, for a class that uses `EnterpriseWorld`: every block about technology has something to say. */
trait ToldOfTechnology
{
    /** What one service tells of the project Lantern up to today. */
    private function everythingOfTechnology(LegalEntity $company, ConnectSource $from): void
    {
        $at = static fn (int $days, int $hour = 6): string => CarbonImmutable::now('UTC')->subDays($days)->setTime($hour, 0)->toIso8601ZuluString();
        $day = static fn (int $days): string => now()->subDays($days)->toDateString();
        $all = static fn (string $key, int $days, array $told): array => $told + ['key' => $key, 'seen_at' => $at($days), 'project_key' => 'Lantern'];
        $who = fn (string $one): string => $this->unattended($company, fn (): string => app(Persons::class)->digest((int) $company->id, 'customer', $one));
        $told = [
            'plans' => [$all('small', 90, ['name' => 'Invented small', 'price' => '10', 'currency' => 'USD', 'every' => 'month', 'every_count' => 1, 'state' => 'on'])],
            'subscriptions' => array_map(static fn (int $n, string $state): array => $all("sub-{$n}", 80, ['customer' => $who("c-{$n}"), 'plan_key' => 'small', 'state' => $state, 'started_at' => $at(80), 'price' => '10', 'currency' => 'USD', 'every' => 'month', 'every_count' => 1, 'to_at' => $at(-20)]), [1, 2, 3], ['active', 'overdue', 'ending']),
            'bills' => [$all('bill-1', 5, ['issued_at' => $at(5), 'subscription_key' => 'sub-1', 'number' => 'I-1', 'state' => 'paid', 'total' => '10', 'paid' => '10', 'currency' => 'USD'])],
            'cost_lines' => [
                ...array_map(static fn (int $n): array => $all("use-{$n}", $n, ['on_day' => $day($n), 'service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => '2', 'currency' => 'USD']), range(1, 40)),
                ['project_key' => null] + $all('shared', 3, ['on_day' => $day(3), 'service' => 'Invented network', 'category' => 'network', 'kind' => 'fixed', 'amount' => '7', 'currency' => 'USD', 'tags' => ['team' => 'web']]),
                $all('model', 3, ['on_day' => $day(3), 'service' => 'invented-large-1', 'category' => 'ai', 'kind' => 'usage', 'amount' => '4', 'currency' => 'USD', 'is_estimate' => true]),
            ],
            'usage_days' => [
                ...array_map(static fn (int $n): array => $all("cpu-{$n}", $n, ['on_day' => $day($n), 'measure' => 'cpu', 'value' => '1', 'resource_key' => 'srv-1']), range(1, 20)),
                $all('calls', 2, ['on_day' => $day(2), 'measure' => 'calls', 'value' => '900', 'limit' => '1000']), $all('people', 2, ['on_day' => $day(2), 'measure' => 'active_people', 'value' => '40', 'platform' => 'ios']), $all('people-before', 35, ['on_day' => $day(35), 'measure' => 'active_people', 'value' => '80', 'platform' => 'ios']),
                $all('installs', 2, ['on_day' => $day(2), 'measure' => 'installs', 'value' => '12', 'platform' => 'ios']), $all('feature', 2, ['on_day' => $day(2), 'measure' => 'feature:reports', 'value' => '30']),
            ],
            'service_checks' => [$all('check-1', 1, ['on_day' => $day(1), 'service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 80_000, 'up_seconds' => 79_400, 'down_seconds' => 600, 'calls' => 500, 'errors' => 5, 'p50_ms' => 40, 'p95_ms' => 300])],
            'incidents' => [
                $all('down', 1, ['service_key' => 'api', 'kind' => 'outage', 'severity' => 'high', 'state' => 'closed', 'opened_at' => $at(1, 1), 'closed_at' => $at(1, 2)]),
                $all('hole', 9, ['kind' => 'security', 'severity' => 'critical', 'state' => 'open', 'opened_at' => $at(9), 'count' => 2, 'code' => 'INVENTED-1']),
            ],
            'resources' => [
                $all('srv-1', 1, ['kind' => 'server', 'name' => 'Invented server 1', 'state' => 'on', 'cpu' => '2', 'disk_gb' => 80, 'price_month' => '96', 'currency' => 'USD']),
                $all('lic-1', 1, ['kind' => 'seat_plan', 'name' => 'Invented drawing tool', 'state' => 'on', 'seats' => 25, 'seats_used' => 9, 'price_month' => '300', 'currency' => 'USD', 'renews_on' => $day(-9)]),
            ],
            'work_items' => [
                $all('ch-1', 6, ['kind' => 'change', 'number' => '1', 'state' => 'merged', 'made_at' => $at(6), 'merged_at' => $at(5)]), $all('run-1', 5, ['kind' => 'run', 'number' => '1', 'parent_key' => 'ch-1', 'state' => 'passed', 'made_at' => $at(5)]),
                $all('iss-1', 6, ['kind' => 'issue', 'number' => '7', 'state' => 'open', 'made_at' => $at(6)]), $all('rel-1', 4, ['kind' => 'release', 'number' => '1', 'version' => 'v1.0', 'state' => 'published', 'made_at' => $at(4)]),
            ],
        ];

        foreach ($told as $dataset => $rows) {
            self::assertSame([], $this->takeIn($from, $dataset, $rows)->refused, $dataset);
        }
    }
}
