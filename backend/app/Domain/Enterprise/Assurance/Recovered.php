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
     * Each case once, whoever found it: from the first time nothing explained it, to what is seen now.
     *
     * @param  list<int>  $cases
     * @return array<int, array{was: string, came: string, currency: string}>
     */
    public function ofCases(int $company, array $cases): array
    {
        $tooMuch = LeakKinds::TOO_MUCH;
        $rows = $cases === [] ? [] : DB::select('select x.id, x.currency, abs(coalesce(s.expected, 0) - coalesce(s.observed, 0)) as was, case when x.kind in (?, ?) then coalesce(s.observed, 0) - coalesce(x.observed, 0) else coalesce(x.observed, 0) - coalesce(s.observed, 0) end as came
            from fabric_cases x join lateral (select * from fabric_case_steps s where s.fabric_case_id = x.id and s.reason = \'discrepancy\' and s.state in (\'open\', \'reopened\') order by s.id limit 1) s on true
            where x.legal_entity_id = ? and x.id = any(?::bigint[])', [...$tooMuch, $company, '{'.implode(',', array_map(intval(...), $cases)).'}']);

        return array_combine(array_map(static fn (object $one): int => (int) $one->id, $rows), array_map(static fn (object $one): array => ['was' => $one->was, 'came' => (string) self::within(BigDecimal::of($one->came), BigDecimal::of($one->was)), 'currency' => trim($one->currency)], $rows));
    }

    /** @return array{amount: string, currency: string, of: list<array{kind: string, id: int}>}|null none where it holds no money */
    public function of(EnterpriseImprovement $one): ?array
    {
        $of = $one->links()->where('holds', true)->whereIn('kind', EnterpriseImprovementLink::MONEY)->get()->map(static fn (EnterpriseImprovementLink $its): array => ['kind' => $its->kind, 'id' => (int) $its->record_id])->all();
        $currency = $one->currency === null ? $this->currencyOf((int) $one->legal_entity_id, $of) : trim($one->currency);
        $amount = $currency === null ? null : $this->amongThese((int) $one->legal_entity_id, $of, $currency);

        return $amount === null ? null : ['amount' => $amount, 'currency' => $currency, 'of' => $of];
    }

    /**
     * @param  list<array{kind: string, id: int}>  $of
     * @return string|null nothing where one of them is in another currency: then they have no sum
     */
    public function amongThese(int $company, array $of, string $currency): ?string
    {
        $ids = static fn (string $kind): array => array_column(array_filter($of, static fn (array $one): bool => $one['kind'] === $kind), 'id');
        $came = [...array_values($this->ofCases($company, $ids(EnterpriseImprovementLink::CASE))), ...EnterpriseLeak::query()->where('legal_entity_id', $company)->whereKey($ids(EnterpriseImprovementLink::LEAK))->get()->map(static fn (EnterpriseLeak $one): array => ['came' => $one->recovered ?? '0', 'currency' => $one->money()])->all()];

        if ($of === [] || array_any($came, static fn (array $one): bool => $one['currency'] !== $currency)) {
            return null;
        }

        return (string) array_reduce($came, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one['came']), BigDecimal::zero())->toScale(6);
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
