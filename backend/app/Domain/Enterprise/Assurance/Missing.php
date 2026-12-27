<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\FabricCase;
use Illuminate\Support\Facades\DB;

/**
 * Everything that seems to be missing, whoever found it: the cases of the money and what is looked for here, each thing
 * once. What is explained stands apart from what is suspected. Money that came and is only not written down yet is none.
 */
final class Missing
{
    /** How old it is, in days since somebody could say so. */
    public const array AGES = [30, 90, 180];

    private const string ALL = <<<'SQL'
        with missing as (
            select 'leak' as what, k.id, k.legal_entity_id as company, k.kind, k.about_key, k.currency, k.exposure, k.reason, k.state = 'open' as is_suspected, coalesce(k.suspected_at, k.opened_at) as since, k.approval_id is not null as is_asked from enterprise_leaks k
            where k.legal_entity_id = any(:companies::bigint[]) and k.kind = any(:kinds::text[]) and k.state in ('open', 'explained')
            union all
            select 'case', x.id, x.legal_entity_id, x.kind, x.about_key, x.currency, abs(x.difference), case when x.reason = 'not_enough_evidence' then 'too_little_evidence' else x.reason end, x.reason = 'discrepancy' and x.state in ('open', 'reopened'), x.opened_at, x.approval_id is not null from fabric_cases x
            where x.legal_entity_id = any(:companies::bigint[]) and x.kind = any(:kinds::text[]) and x.kind = any(:cases::text[]) and x.state in ('open', 'reopened', 'explained') and x.reason in ('discrepancy', 'not_enough_evidence') and x.difference is not null
                and case when x.kind = any(:taken::text[]) then coalesce(x.observed, 0) > coalesce(x.expected, 0) else coalesce(x.expected, 0) > coalesce(x.observed, 0) end
                and not (x.kind = 'invoice_payment' and x.about_kind = 'invoice' and x.about_origin like 'odoo:%') and not (x.kind = 'payout_bank' and x.about_kind = 'movement')
        ), told as (
            select m.*, l.enterprise_improvement_id as followed, i.stage from missing m left join enterprise_improvement_links l on l.legal_entity_id = m.company and l.kind = m.what and l.record_id = m.id and l.holds left join enterprise_improvements i on i.id = l.enterprise_improvement_id
        )
        SQL;

    /** The same question asked of one case. */
    public static function isSuspected(FabricCase $one): bool
    {
        return in_array($one->state, [FabricCase::OPEN, FabricCase::REOPENED], true) && $one->reason === 'discrepancy' && in_array($one->kind, LeakKinds::CASES, true)
            && (in_array($one->kind, LeakKinds::TOO_MUCH, true) ? bccomp((string) ($one->observed ?? '0'), (string) ($one->expected ?? '0'), 6) : bccomp((string) ($one->expected ?? '0'), (string) ($one->observed ?? '0'), 6)) === 1
            && ! ($one->kind === FabricCase::INVOICE_PAYMENT && $one->about_kind === 'invoice' && str_starts_with($one->about_origin, 'odoo:')) && ! ($one->kind === FabricCase::PAYOUT_BANK && $one->about_kind === 'movement');
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $kinds
     * @return list<object{company: int, kind: string, currency: string, reason: string, is_suspected: bool, age: int, many: int, followed: int, exposure: string}> added up by what it is and how old
     */
    public static function sums(array $companies, array $kinds, string $today): array
    {
        [$first, $second, $third] = self::AGES;

        return DB::select(self::ALL."select company, kind, trim(currency) as currency, reason, is_suspected, case when d.days <= {$first} then 0 when d.days <= {$second} then 1 when d.days <= {$third} then 2 else 3 end as age, count(*) as many, count(followed) as followed, sum(exposure) as exposure
            from told cross join lateral (select :today::date - (since at time zone :zone)::date as days) d group by 1, 2, 3, 4, 5, 6 order by 1, 2, 3", self::with($companies, $kinds) + ['today' => $today, 'zone' => BusinessTime::zone()]);
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $kinds
     * @return array{rows: list<object>, all: int} what is suspected, the oldest first
     */
    public static function suspected(array $companies, array $kinds, int $page, int $size): array
    {
        $with = self::with($companies, $kinds);

        return [
            'rows' => DB::select(self::ALL.'select * from told where is_suspected order by since, what, id limit '.$size.' offset '.(($page - 1) * $size), $with),
            'all' => (int) DB::selectOne(self::ALL.'select count(*) as many from told where is_suspected', $with)->many,
        ];
    }

    /**
     * What came back over some days of what was suspected, by where it was missing. A payment two of them tell of is counted
     * at the first of them.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $kinds
     * @return list<object{company: int, kind: string, currency: string, amount: string}>
     */
    public static function cameBack(array $companies, array $kinds, string $from, string $until): array
    {
        $rows = DB::select("select 'leak' as what, k.id, k.legal_entity_id as company, k.kind, trim(k.currency) as currency, k.recovered as amount, k.came_by from enterprise_leaks k where k.legal_entity_id = any(:companies::bigint[]) and k.kind = any(:kinds::text[]) and k.recovered > 0 and (k.recovered_at at time zone :zone)::date between :from and :until
            union all
            select 'case', x.id, x.legal_entity_id, x.kind, trim(x.currency), least(abs(coalesce(s.expected, 0) - coalesce(s.observed, 0)), greatest(0, case when x.kind = any(:taken::text[]) then coalesce(s.observed, 0) - coalesce(x.observed, 0) else coalesce(x.observed, 0) - coalesce(s.observed, 0) end)), '{}'
            from fabric_cases x join lateral (select * from fabric_case_steps s where s.fabric_case_id = x.id and s.reason = 'discrepancy' and s.state in ('open', 'reopened') order by s.id limit 1) s on true
            where x.legal_entity_id = any(:companies::bigint[]) and x.kind = any(:kinds::text[]) and x.kind = any(:cases::text[]) and x.kind <> 'order_invoice' and x.state = 'settled' and (x.moved_at at time zone :zone)::date between :from and :until order by what desc, id", self::with($companies, $kinds) + ['from' => $from, 'until' => $until, 'zone' => BusinessTime::zone()]);
        [$apart, $sums] = [[], []];

        foreach ($rows as $one) {
            bccomp((string) $one->amount, '0', 6) === 1 && $apart[$one->company.'|'.$one->currency][] = $one;
        }

        foreach ($apart as $some) {
            $sales = SalesBehind::ofCases((int) $some[0]->company, array_values(array_map(static fn (object $one): int => (int) $one->id, array_filter($some, static fn (object $one): bool => $one->what === 'case'))));
            $counts = CameOnce::among(array_map(static fn (object $one): array => ['by' => json_decode((string) $one->came_by, true), 'came' => (string) $one->amount, 'sales' => $one->what === 'case' ? $sales[(int) $one->id] ?? [] : []], $some));

            foreach ($some as $at => $one) {
                $sum = $sums[$one->company.'|'.$one->kind.'|'.$one->currency] ??= (object) ['company' => (int) $one->company, 'kind' => $one->kind, 'currency' => $one->currency, 'amount' => '0'];
                $sum->amount = bcadd($sum->amount, $counts[$at], 6);
            }
        }

        return array_values(array_filter($sums, static fn (object $one): bool => bccomp($one->amount, '0', 6) === 1));
    }

    /** @return array<string, string> */
    private static function with(array $companies, array $kinds): array
    {
        $list = static fn (array $some): string => '{'.implode(',', $some).'}';

        return ['companies' => $list(array_map(intval(...), $companies)), 'kinds' => $list($kinds), 'cases' => $list(LeakKinds::CASES), 'taken' => $list(LeakKinds::TOO_MUCH)];
    }
}
