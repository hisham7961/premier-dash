<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Models\StrategyOffer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Something the company offers, or what is changed of it. */
final class OfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $is = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'kind' => [$is, 'string', Rule::in(StrategyOffer::KINDS)],
            'name' => [$is, 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'strategy_brand_id' => ['sometimes', 'nullable', 'integer', $this->ours('strategy_brands')],
            'family' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:96'],
            'gtin' => ['sometimes', 'nullable', 'string', 'max:20'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:48'],
            'pack' => ['sometimes', 'nullable', 'string', 'max:96'],
            'period_every' => ['sometimes', 'nullable', 'required_with:period_unit', 'integer', 'min:1', 'max:366'],
            'period_unit' => ['sometimes', 'nullable', 'required_with:period_every', Rule::in(StrategyOffer::PERIODS)],
            'features' => ['sometimes', 'array', 'max:60'],
            'features.*' => ['required', 'string', 'max:255'],
            'limits' => ['sometimes', 'array', 'max:60'],
            'limits.*' => ['required', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    /** Of this company. Another's is told in the same words as one that is not there. */
    private function ours(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('legal_entity_id', (int) $this->route('entity')->id);
    }
}
