<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Support\Reading\AmountsInText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Prices there and what one piece costs us, to see what would be left. */
final class TryMarginsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'offer_key' => ['required', 'string', 'max:160'],
            'currency' => ['nullable', 'required_with:prices', 'string', 'size:3', Rule::in(AmountsInText::inUse())],
            'prices' => ['array', 'max:8'],
            'prices.*' => ['string', 'distinct', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
            'costs' => ['required', 'array', 'min:1', 'max:12'],
            'costs.*.name' => ['required', 'string', 'max:120'],
            'costs.*.amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
            'costs.*.currency' => ['required', 'string', 'size:3', Rule::in(AmountsInText::inUse())],
            'costs.*.basis' => ['required', Rule::in(['verified', 'quoted', 'observed', 'assumed'])],
            'costs.*.source' => ['nullable', 'required_unless:costs.*.basis,assumed', 'string', 'max:300'],
        ];
    }
}
