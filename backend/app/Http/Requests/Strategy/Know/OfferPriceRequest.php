<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;

/** What the company itself asks for an offer, in one country or everywhere. */
final class OfferPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'price' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'currency' => ['required', 'string', new CurrencyInUse],
            'per' => ['sometimes', 'nullable', 'string', 'max:48'],
            'country' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'address' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'instead_of' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
