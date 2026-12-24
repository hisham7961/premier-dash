<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Domain\Support\Reading\AmountsInText;
use App\Http\Requests\Strategy\PublicPage;
use App\Models\StrategyRivalPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EnterPriceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen_on' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(StrategyRivalPrice::KINDS)],
            'amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,6})?$/'],
            'currency' => ['required', 'string', 'size:3', Rule::in(AmountsInText::inUse())],
            'place' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'seller' => ['nullable', 'string', 'max:200'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'tax' => ['sometimes', Rule::in(StrategyRivalPrice::TAXES)],
            'shipping' => ['sometimes', Rule::in(StrategyRivalPrice::SHIPPINGS)],
            'shipping_amount' => ['prohibited_unless:shipping,extra', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,6})?$/'],
            'address' => ['nullable', 'string', 'max:2000', new PublicPage],
        ];
    }
}
