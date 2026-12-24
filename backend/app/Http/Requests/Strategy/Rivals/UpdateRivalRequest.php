<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Models\StrategyRival;
use App\Models\StrategyRivalPrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateRivalRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // Null leaves the kind to what is worked out.
            'kind' => ['sometimes', 'nullable', Rule::in(StrategyRival::KINDS)],
            'because' => [Rule::requiredIf(fn (): bool => $this->input('kind') !== null), 'nullable', 'string', 'min:3', 'max:1000'],
            'tax' => ['sometimes', Rule::in(StrategyRivalPrice::TAXES)],
            'shipping' => ['sometimes', Rule::in(StrategyRivalPrice::SHIPPINGS)],
            'scope' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
