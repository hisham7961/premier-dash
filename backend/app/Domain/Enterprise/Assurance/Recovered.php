<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * What came in of money after somebody could say it was missing. What was only on its way brings nothing back when it comes,
 * and what was let go or is not owed any more was not recovered.
 */
final class Recovered
{
    /**
     * Each case once, whoever found it: from the first time nothing explained it, to what is seen now. One about an invoice that
     * was not written is no money that came in when it is written.
     *
     * @param  list<int>  $cases
     * @return array<int, array{was: string, came: string, currency: string}>
     */
    public function ofCases(int $company, array $cases): array
    {
        $tooMuch = LeakKinds::TOO_MUCH;
        $rows = $cases === [] ? [] : DB::select('select x.id, x.currency, abs(coalesce(s.expected, 0) - coalesce(s.observed, 0)) as was, x.kind, case when x.kind in (?, ?) then coalesce(s.observed, 0) - coalesce(x.observed, 0) else coalesce(x.observed, 0) - coalesce(s.observed, 0) end as came
            from fabric_cases x join lateral (select * from fabric_case_steps s where s.fabric_case_id = x.id and s.reason = \'discrepancy\' and s.state in (\'open\', \'reopened\') order by s.id limit 1) s on true
            where x.legal_entity_id = ? and x.kind <> \'order_invoice\' and x.id = any(?::bigint[])', [...$tooMuch, $company, '{'.implode(',', array_map(intval(...), $cases)).'}']);

        return array_combine(array_map(static fn (object $one): int => (int) $one->id, $rows), array_map(static fn (object $one): array => ['was' => $one->was, 'came' => (string) self::within(BigDecimal::of($one->came), BigDecimal::of($one->was)), 'currency' => trim($one->currency)], $rows));
    }

    /** What came in of one case or leak up to now. */
    public function soFar(int $company, string $kind, int $id): string
    {
        return ($kind === EnterpriseImprovementLink::LEAK ? EnterpriseLeak::query()->where('legal_entity_id', $company)->find($id)?->recovered : $this->ofCases($company, [$id])[$id]['came'] ?? null) ?? '0';
    }

    /** @return array{amount: string, currency: string, of: list<array{kind: string, id: int, before: string}>}|null none where it holds no money */
    public function of(EnterpriseImprovement $one): ?array
    {
        $of = $one->links()->where('holds', true)->whereIn('kind', EnterpriseImprovementLink::MONEY)->orderBy('id')->get()->map(static fn (EnterpriseImprovementLink $its): array => ['kind' => $its->kind, 'id' => (int) $its->record_id, 'before' => $its->came_before ?? '0'])->all();
        $currency = $one->currency === null ? $this->currencyOf((int) $one->legal_entity_id, $of) : trim($one->currency);
        $amount = $currency === null ? null : $this->amongThese((int) $one->legal_entity_id, $of, $currency);

        return $amount === null ? null : ['amount' => $amount, 'currency' => $currency, 'of' => $of];
    }

    /**
     * What came in of these since each was taken hold of. A payment that two of them tell of is in it once.
     *
     * @param  list<array{kind: string, id: int, before?: string}>  $of
     * @return string|null nothing where one of them is in another currency: then they have no sum
     */
    public function amongThese(int $company, array $of, string $currency): ?string
    {
        $before = array_combine(array_map(static fn (array $one): string => $one['kind'].':'.$one['id'], $of), array_map(static fn (array $one): string => $one['before'] ?? '0', $of));
        $ids = static fn (string $kind): array => array_column(array_filter($of, static fn (array $one): bool => $one['kind'] === $kind), 'id');
        $came = [];

        foreach (EnterpriseLeak::query()->where('legal_entity_id', $company)->whereKey($ids(EnterpriseImprovementLink::LEAK))->orderBy('id')->get() as $one) {
            $came['leak:'.$one->id] = ['by' => $one->came_by ?? [], 'came' => $one->recovered ?? '0', 'currency' => $one->money(), 'sales' => []];
        }

        $sales = SalesBehind::ofCases($company, $ids(EnterpriseImprovementLink::CASE));

        foreach ($this->ofCases($company, $ids(EnterpriseImprovementLink::CASE)) as $id => $one) {
            $came['case:'.$id] = ['by' => [], 'came' => $one['came'], 'currency' => $one['currency'], 'sales' => $sales[$id] ?? []];
        }

        if ($came === [] || array_any($came, static fn (array $one): bool => $one['currency'] !== $currency)) {
            return null;
        }

        $since = [];

        foreach ($came as $at => $one) {
            $since[$at] = ['by' => self::less($one['by'], $before[$at]), 'came' => (string) self::within(BigDecimal::of($one['came'])->minus($before[$at]), BigDecimal::of($one['came']))] + $one;
        }

        return (string) array_reduce(CameOnce::among($since), static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero())->toScale(6);
    }

    /**
     * @param  array<string, string>  $by
     * @return array<string, string> without as much as was there before, whichever sale it was of
     */
    private static function less(array $by, string $before): array
    {
        $left = BigDecimal::of($before);

        foreach ($by as $sale => $amount) {
            $cut = BigDecimal::min($left, $amount);
            $by[$sale] = (string) BigDecimal::of($amount)->minus($cut)->toScale(6);
            $left = $left->minus($cut);
        }

        return $by;
    }

    /** @param  list<array{kind: string, id: int}>  $of */
    private function currencyOf(int $company, array $of): ?string
    {
        $case = array_find($of, static fn (array $one): bool => $one['kind'] === EnterpriseImprovementLink::CASE);
        $leak = array_find($of, static fn (array $one): bool => $one['kind'] === EnterpriseImprovementLink::LEAK);
        $found = $case !== null ? FabricCase::query()->where('legal_entity_id', $company)->find($case['id'])?->currency : EnterpriseLeak::query()->where('legal_entity_id', $company)->find($leak['id'] ?? 0)?->currency;

        return $found === null ? null : trim($found);
    }

    private static function within(BigDecimal $came, BigDecimal $was): BigDecimal
    {
        return $came->isNegative() ? BigDecimal::zero() : ($came->isGreaterThan($was) ? $was : $came);
    }
}
