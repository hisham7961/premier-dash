<?php

declare(strict_types=1);

/*
 * Two companies that report as one: what the group rests on, each paper written by one person and
 * agreed to by another, a report of a whole quarter with its two sides beside each other, and an
 * entry and a policy that are still being written.
 *
 * Every share, policy and amount here is made up.
 */

use App\Jobs\RunConsolidation;
use App\Models\Company;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    $world->afterwards[] = static function () use ($world): void {
        [$head, $other] = Company::query()->orderBy('id')->get()->all();
        /** A call by somebody who has just typed their password. */
        $as = static fn (User $who): Closure => static function (string $path, array $body = []) use ($world, $who): array {
            $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
            $token?->forceFill(['reauth_confirmed_at' => now()])->save();

            return $world->call($who->withAccessToken($token), 'POST', '/finance/consolidation/groups'.$path, $body)['data'];
        };
        [$writes, $agrees] = [$as($world->owner), $as($world->second())];

        $group = $writes('', [
            'name' => 'Cedarline group (example)', 'name_ar' => 'مجموعة خط الأرز (مثال)', 'head_company_id' => $head->id, 'company_ids' => [$other->id],
        ])['id'];
        $agreed = static function (string $papers, array $said) use ($writes, $agrees, $group): array {
            $paper = $writes("/{$group}/{$papers}", $said)['id'];
            $waits = $writes("/{$group}/{$papers}/{$paper}/put-up");

            return $agrees("/{$group}/{$papers}/{$paper}/approve", ['seen_digest' => $waits['approval']['digest']]);
        };
        $policy = [
            'effective_from' => '2024-01-01', 'currency_code' => $head->currency_code, 'flows_rate' => ConsolidationPolicy::MONTHLY_AVERAGE,
            'equity_rate' => ConsolidationPolicy::TRANSACTION_DATE, 'rate_source' => ConsolidationPolicy::OWN_RATES,
            'period_alignment' => ConsolidationPolicy::SAME_DATES, 'minority_method' => ConsolidationPolicy::SHARE_OF_NET_ASSETS,
        ];

        $agreed('structures', ['effective_from' => '2024-01-01', 'members' => [
            ['company_id' => $head->id, 'ownership' => '100', 'control' => ConsolidationMember::HEAD, 'method' => ConsolidationMember::FULL],
            ['company_id' => $other->id, 'ownership' => '80', 'control' => ConsolidationMember::CONTROLLED, 'method' => ConsolidationMember::FULL, 'investment' => ConsolidationMember::NOT_CARRIED],
        ]]);
        $agreed('policies', $policy);
        $chart = $agreed('charts', ['effective_from' => '2024-01-01', 'start' => 'types']);
        $writes("/{$group}/policies", [...$policy, 'effective_from' => CarbonImmutable::now()->addYear()->startOfYear()->toDateString(), 'flows_rate' => ConsolidationPolicy::TRANSACTION_DATE]);

        $quarter = CarbonImmutable::now()->subQuarterNoOverflow();
        $days = ['from' => $quarter->startOfQuarter()->toDateString(), 'to' => $quarter->endOfQuarter()->toDateString()];
        $codes = array_column($chart['accounts'], 'code');
        $entry = static fn (string $why, string $amount): array => [
            'kind' => 'reclassification', 'effective_on' => $days['to'], 'reason' => $why, 'evidence' => 'A working paper of the finance department (example)',
            'lines' => [
                ['account_code' => $codes[0], 'company_id' => $other->id, 'debit' => $amount, 'credit' => '0'],
                ['account_code' => $codes[1], 'company_id' => $other->id, 'debit' => '0', 'credit' => $amount],
            ],
        ];
        $agreed('entries', $entry('Two accounts that the group states together', '1000'));
        $writes("/{$group}/entries", $entry('The same for the quarter after it', '1500'));
        $writes("/{$group}/matches/find", $days);

        foreach ([ConsolidationRun::FORMAL, ConsolidationRun::COMBINED] as $kind) {
            // Queued in the product; there is no worker behind a demo.
            $run = $writes("/{$group}/reports", ['kind' => $kind, 'reach' => ConsolidationRun::WHOLE_GROUP, ...$days]);
            app()->call([new RunConsolidation((int) $run['id']), 'handle']);
        }
    };
};
