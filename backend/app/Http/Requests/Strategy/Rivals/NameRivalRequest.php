<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Http\Requests\Strategy\PublicPage;
use App\Models\StrategyRival;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class NameRivalRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:2000', new PublicPage],
            'markets' => ['sometimes', 'array', 'max:60'],
            'markets.*' => ['string', 'distinct', 'regex:/^[A-Z]{2}$/'],
            'kind' => ['nullable', Rule::in(StrategyRival::KINDS)],
            'scope' => ['nullable', 'string', 'max:500'],
            'because' => ['nullable', 'required_with:kind', 'string', 'min:3', 'max:1000'],
        ];
    }
}
