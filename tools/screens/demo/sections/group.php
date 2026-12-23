<?php

declare(strict_types=1);

/*
 * Two companies that report as one: what the group rests on, each paper written by one person and
 * agreed to by another, what one sold to the other, a report of a whole quarter with its two sides
 * beside each other, one of the quarter before in which nothing was sold, and an entry and a policy
 * that are still being written.
 *
 * Every share, policy and amount here is made up.
 */

use App\Jobs\RunConsolidation;
use App\Models\Company;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\MirroredBooks;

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
        $quarter = CarbonImmutable::now()->subQuarterNoOverflow()->startOfQuarter();
        $span = static fn (CarbonImmutable $first): array => ['from' => $first->toDateString(), 'to' => $first->endOfQuarter()->toDateString()];
        $days = $span($quarter);
        /** Books that write into the accounts and journals the demo already has. */
        $booksOf = static function (Company $company, int $firstOdooId): array {
            $has = DB::table('accounting_accounts')->where('company_id', $company->id)->get()->mapWithKeys(static fn (object $row): array => [
                (string) $row->code => (object) ['id' => (int) $row->id, 'odoo_id' => (int) $row->odoo_id, 'code' => (string) $row->code, 'name' => (string) $row->name, 'type' => (string) $row->account_type],
            ])->all();
            $books = new MirroredBooks($company, $firstOdooId);

            Closure::bind(function () use ($has, $company): void {
                $this->accounts = ['asset_receivable|Fixture customers' => $has['1100'], 'liability_payable|Fixture suppliers' => $has['2100']];
                $this->journals = DB::table('journals')->where('company_id', $company->id)->pluck('odoo_id', 'type')->map(static fn (mixed $id): int => (int) $id)->all();
            }, $books, MirroredBooks::class)();

            return [$books, $has];
        };

        /*
         * What the first sold to the other in that quarter, in the books of both. About the second sale the
         * two do not agree. The bill of the third is with a contact that may be the first company and may
         * not, and the last sale has nothing on the other side.
         */
        [[$sells, $ours], [$buys, $theirs]] = [$booksOf($head, 9_800_000), $booksOf($other, 9_900_000)];
        [$buyer, $seller, $perhaps] = [$sells->partner($other->name), $buys->partner($head->name), $buys->partner($head->name.' Co.')];

        foreach ([['5600', '5600', $seller], ['3480', '3408', $seller], ['2240', '2240', $perhaps], ['1875', null, null]] as $index => [$sold, $bought, $from]) {
            [$on, $number] = [$quarter->addDays(9 + 20 * $index)->toDateString(), 'INV/GR/'.(101 + $index)];
            $sells->invoice($number, $on, ['untaxed' => $sold, 'partner' => $buyer, 'account' => $ours['4000']]);

            if ($bought !== null) {
                $buys->bill('BILL/GR/'.(101 + $index), $on, [
                    'untaxed' => $bought, 'partner' => $from, 'ref' => $number, 'account' => $theirs['5000'], 'currency_code' => $head->currency_code, 'rate' => '11.95',
                ]);
            }
        }
        DB::table('invoice_items')->where('name', 'Fixture product')->update(['name' => 'Goods for the other company']);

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
        // One pair is verified. The others and the contact go on waiting for a person.
        $writes("/{$group}/matches/find", ['from' => $days['from'], 'to' => $world->today()]);
        $pairs = $world->call($world->owner, 'GET', "/finance/consolidation/groups/{$group}/matches")['data'];
        $first = collect($pairs)->firstWhere('sold.name', 'INV/GR/101');
        $writes("/{$group}/matches/{$first['id']}/decision", ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $first['digest']]);

        $before = $span($quarter->subQuarterNoOverflow());

        foreach ([[ConsolidationRun::FORMAL, $before], [ConsolidationRun::COMBINED, $days], [ConsolidationRun::FORMAL, $days]] as [$kind, $of]) {
            // Queued in the product; there is no worker behind a demo.
            $run = $writes("/{$group}/reports", ['kind' => $kind, 'reach' => ConsolidationRun::WHOLE_GROUP, ...$of]);
            app()->call([new RunConsolidation((int) $run['id']), 'handle']);
        }
    };
};
