<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CompareRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'offers' => ['sometimes', 'array', 'min:1', 'max:50'],
            'offers.*' => ['string', 'distinct', 'max:200'],
            'rivals' => ['sometimes', 'array', 'min:1', 'max:8'],
            'rivals.*' => ['integer', 'distinct', 'min:1'],
            'kind' => ['sometimes', Rule::in(StrategyRivalItem::KINDS)],
            'price' => ['sometimes', Rule::in([StrategyRivalPrice::LIST, StrategyRivalPrice::OFFER])],
            'months' => ['sometimes', 'integer', 'min:1', 'max:36'],
        ];
    }
}
