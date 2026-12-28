<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** A campaign of Amazon. One that runs in several markets has a number, a state and a budget in each, and its days are told by those: it is several. */
final class AmazonAds implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        $markets = array_values(array_filter((array) ($told['marketplaceConfigurations'] ?? []), is_array(...)));

        if ($markets === []) {
            $alone = count((array) ($told['marketplaces'] ?? [])) === 1 ? ((array) $told['marketplaces'])[0] : null;

            return [self::one($told, $told['campaignId'] ?? null, is_string($alone) ? $alone : null, [])];
        }

        return array_map(static fn (array $market): array => self::one($told, $market['campaignId'] ?? null, is_string($market['marketplace'] ?? null) ? $market['marketplace'] : null, (array) ($market['overrides'] ?? [])), $markets);
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, mixed>  $own  what is otherwise in this market
     * @return array<string, mixed>
     */
    private static function one(array $told, mixed $key, ?string $market, array $own): array
    {
        $budgets = [];

        foreach ((array) ($told['budgets'] ?? []) as $budget) {
            $value = (array) ($budget['budgetValue']['monetaryBudgetValue'] ?? []);
            $here = array_values(array_filter((array) ($value['marketplaceSettings'] ?? []), static fn (mixed $one): bool => is_array($one) && ($one['marketplace'] ?? null) === $market));
            $budgets[(string) ($budget['recurrenceTimePeriod'] ?? '')] ??= $here[0]['monetaryBudget'] ?? $value['monetaryBudget'] ?? null;
        }

        return [
            '@key' => $key, '@markets' => $market === null ? [] : [$market], '@name' => $own['name'] ?? $told['name'] ?? null, '@state' => $own['state'] ?? $told['state'] ?? null,
            '@from' => $own['startDateTime'] ?? $told['startDateTime'] ?? null, '@to' => $own['endDateTime'] ?? $told['endDateTime'] ?? null, '@day' => $budgets['DAILY']['value'] ?? null, '@all' => $budgets['LIFETIME']['value'] ?? null,
            '@currency' => $budgets['DAILY']['currencyCode'] ?? $budgets['LIFETIME']['currencyCode'] ?? $budgets['MONTHLY']['currencyCode'] ?? null,
            '@bidding' => $own['optimizations']['bidSettings']['bidStrategy'] ?? $told['optimizations']['bidSettings']['bidStrategy'] ?? null,
        ] + $told;
    }
}
