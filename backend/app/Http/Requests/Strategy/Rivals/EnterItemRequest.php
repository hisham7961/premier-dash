<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Http\Requests\Strategy\PublicPage;
use App\Models\StrategyRivalItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EnterItemRequest extends FormRequest
{
    /** For how long a price is paid. */
    private const PERIODS = ['once', 'day', 'week', 'month', 'quarter', 'year'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen_on' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(StrategyRivalItem::KINDS)],
            'name' => ['required', 'string', 'min:2', 'max:300'],
            'name_ar' => ['nullable', 'string', 'max:300'],
            'brand' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:200'],
            'identifiers' => ['sometimes', 'array:gtin,mpn,sku'],
            'identifiers.*' => ['string', 'max:64'],
            'size' => ['nullable', 'string', 'max:64'],
            'period' => ['nullable', Rule::in(self::PERIODS)],
            'features' => ['sometimes', 'array', 'max:60'],
            'features.*' => ['string', 'max:300'],
            'limits' => ['sometimes', 'array', 'max:60'],
            'limits.*' => ['string', 'max:300'],
            'address' => ['nullable', 'string', 'max:2000', new PublicPage],
        ];
    }
}
