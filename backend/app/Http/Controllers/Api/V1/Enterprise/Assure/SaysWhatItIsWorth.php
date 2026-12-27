<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Assure;

use App\Domain\Enterprise\Value\Amount;
use App\Http\Requests\Strategy\CurrencyInUse;

/** An amount as a person types it: from and to, in one currency, before what it costs. A cost that is left empty is not known. */
trait SaysWhatItIsWorth
{
    private const array MONEY = ['decimal:0,6', 'min:-9999999999999', 'max:9999999999999'];

    /** @return array<string, list<mixed>> */
    private static function worth(): array
    {
        return [
            'worth' => ['required', 'array:from,to,currency,cost,beside,note'], 'worth.from' => ['required', ...self::MONEY], 'worth.to' => ['required', ...self::MONEY], 'worth.currency' => ['required', 'string', new CurrencyInUse],
            'worth.cost' => ['sometimes', 'nullable', 'decimal:0,6', 'min:0', 'max:9999999999999'], 'worth.beside' => ['sometimes', 'nullable', 'string', 'max:1000'], 'worth.note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, list<mixed>> */
    private static function worthIfAny(): array
    {
        return ['worth' => ['sometimes', 'nullable', 'array:from,to,currency,cost,beside,note']] + array_map(static fn (array $one): array => $one[0] === 'required' ? ['required_with:worth', ...array_slice($one, 1)] : $one, self::worth());
    }

    /** @param  array<string, mixed>  $said */
    private static function amount(array $said, string $from, string $until): Amount
    {
        return new Amount((string) $said['from'], (string) $said['to'], $said['currency'], isset($said['cost']) ? (string) $said['cost'] : null, $from, $until, beside: $said['beside'] ?? null, note: $said['note'] ?? null);
    }
}
