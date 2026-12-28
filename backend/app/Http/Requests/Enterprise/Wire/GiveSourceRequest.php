<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;

/** Whose a source is from now on, and by which zone its days are counted. */
final class GiveSourceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'min:1'],
            'zone' => ['required', 'string', 'max:64'],
            'currency' => ['nullable', 'string', new CurrencyInUse],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            // They were shown one that looks like it and say that it is not.
            'is_another' => ['sometimes', 'boolean'],
            // Or that it is the very one that was read before, by its id.
            'goes_on_from' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
