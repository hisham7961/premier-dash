<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Told\ToldSources as S;
use App\Domain\Intelligence\ValueType;

/** The figures `Intelligence\Economics` works out of others. A page shows them; the engine does not answer them alone. */
final class OfTheEngines implements TellsItsFigures
{
    /** By figure: unit, permissions beside those of the center, what it rests on and the version of its rule. */
    private const FIGURES = [
        'contribution' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT], [S::STORE_ORDERS, S::STORE_LINES, S::CHARGES, S::PARCELS, S::AD_DAYS], 1],
        'contribution_share' => [ValueType::PERCENT, [P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT], [S::STORE_ORDERS, S::STORE_LINES, S::CHARGES, S::PARCELS, S::AD_DAYS], 1],
        'break_even_return' => [ValueType::DECIMAL, [P::ENTERPRISE_VIEW_MARKETING, P::FINANCE_VIEW_PROFIT], [S::STORE_LINES], 1],
        'claims_overlap' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE], [S::AD_CLAIMS, S::STORE_ORDERS], 1],
        'expected_payout' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_TREASURY], [S::CHARGES, S::CHARGE_REFUNDS, S::PAYOUT_ITEMS], 1],
        'payout_difference' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES], [S::CHARGES, S::PAYOUTS, S::MOVEMENTS], 1],
        'landed_cost' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_SUPPLY, P::INVENTORY_VIEW_VALUATION], ['freights'], 1],
        'shared_cost' => [ValueType::MONEY, [P::ENTERPRISE_VIEW_TECHNOLOGY], [S::COST_LINES], 1],
    ];

    public function figures(): array
    {
        $said = static fn (string $figure, string $what, string $locale): string => (string) __("enterprise_metrics.engines.{$figure}.{$what}", [], $locale);
        $basis = static fn (string $locale): string => (string) __('enterprise_metrics.of_its_parts', [], $locale);

        return array_map(static fn (string $id, array $one): Figure => new Figure(
            $id, $said($id, 'name', 'en'), $said($id, 'name', 'ar'), $said($id, 'about', 'en'), $said($id, 'about', 'ar'), $said($id, 'formula', 'en'), $said($id, 'formula', 'ar'),
            $basis('en'), $basis('ar'), $one[0], [P::ENTERPRISE_VIEW, ...$one[1]], 'rule-'.$one[3], $one[2], 'worked_out', false,
        ), array_keys(self::FIGURES), array_values(self::FIGURES));
    }
}
