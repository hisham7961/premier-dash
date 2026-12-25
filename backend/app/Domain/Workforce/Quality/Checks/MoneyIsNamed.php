<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Skills\Figure;

/** Every amount of money names its currency. One in a currency the books are not kept in is shown with its rate or named as such. */
final readonly class MoneyIsNamed implements Check
{
    public function key(): string
    {
        return 'money_is_named';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        $money = array_filter($result->figures(), static fn (Figure $one): bool => $one->value !== null && ($one->currency !== null || in_array($one->unit, ['money', 'currency', 'amount'], true)));

        if ($money === []) {
            return Found::nothingToCheck('no_money_in_it');
        }

        $bare = array_filter($money, static fn (Figure $one): bool => preg_match('/^[A-Z]{3}$/', (string) $one->currency) !== 1);

        if ($bare !== []) {
            return Found::failed('money_without_a_currency', ['amounts' => count($money), 'without' => count($bare)]);
        }

        $others = array_diff(array_unique(array_map(static fn (Figure $one): string => (string) $one->currency, $money)), $result->currencies);
        $rates = array_any($result->pieces, static fn ($one): bool => array_any($one->result->sources, static fn (array $source): bool => str_contains((string) $source['kind'], 'rate') && $source['as_of'] !== null));

        return $result->currencies !== [] && $others !== [] && ! $rates
            ? Found::noted('money_of_another_currency', ['amounts' => count($money), 'currencies' => array_values($others)])
            : Found::passed(['amounts' => count($money)]);
    }
}
