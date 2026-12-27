<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Terms;

use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A credit the other side gave: one out of the books by its number there, or one that a person names. */
final class CreditTermRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isOfTheBooks = $this->filled('origin');
        $own = static fn (mixed ...$rules): array => $isOfTheBooks ? ['prohibited'] : ['required', ...$rules];

        return [
            'for' => ['required', 'date_format:Y-m-d'], 'origin' => ['nullable', 'string', 'max:24'], 'key' => $isOfTheBooks ? ['required', 'string', 'max:40'] : ['prohibited'],
            'on' => $own('date_format:Y-m-d'), 'amount' => $own('decimal:0,6', 'gt:0', 'max:9999999999'), 'currency' => $own('string', new CurrencyInUse), 'tax' => $isOfTheBooks ? ['prohibited'] : ['nullable', Rule::in(['net', 'gross'])], 'number' => $own('string', 'max:120'),
        ];
    }

    /** @return array{on: ?string, for: string, amount: ?string, currency: ?string, tax: ?string, number: ?string, origin: ?string, key: ?string} */
    public function said(): array
    {
        $given = $this->validated();
        $words = static fn (string $key): ?string => isset($given[$key]) ? trim((string) $given[$key]) : null;

        return ['on' => $words('on'), 'for' => (string) $given['for'], 'amount' => $words('amount'), 'currency' => $words('currency'), 'tax' => $words('tax'), 'number' => $words('number'), 'origin' => $words('origin'), 'key' => $words('key')];
    }
}
