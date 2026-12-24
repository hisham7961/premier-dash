<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Domain\Business\Profiles\ActivityRegistry;
use App\Models\StrategyAsset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** An address or a word of the company, or what is changed of one. Its address and its kind are what it is, and are not changed. */
final class AssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isNew = ! $this->isMethod('PATCH');

        return [
            'kind' => [$isNew ? 'sometimes' : 'prohibited', 'nullable', 'string', Rule::in(StrategyAsset::KINDS)],
            'address' => [$isNew ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:2048'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'strategy_brand_id' => ['sometimes', 'nullable', 'integer', $this->ours('strategy_brands')],
            'strategy_offer_id' => ['sometimes', 'nullable', 'integer', $this->ours('strategy_offers')],
            'activity' => ['sometimes', 'nullable', 'string', Rule::in(ActivityRegistry::keys())],
            'role' => ['sometimes', Rule::in([StrategyAsset::OFFICIAL, StrategyAsset::RESELLER])],
            'country' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'language' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z]{2}$/'],
            'audience' => ['sometimes', 'nullable', Rule::in(StrategyAsset::AUDIENCES)],
            'looked_every' => ['sometimes', Rule::in(StrategyAsset::HOW_OFTEN)],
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
