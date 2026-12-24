<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Models\StrategyMarket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A place, or a part of one, somebody wants to look at. */
final class NameMarketRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(StrategyMarket::KINDS)],
            'country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'jurisdiction_id' => ['nullable', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['nullable', 'string', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'countries' => ['array', 'max:60'],
            'countries.*' => ['string', 'distinct', 'regex:/^[A-Z]{2}$/'],
            ...self::same(),
        ];
    }

    public const MODELS = ['sells_goods', 'services', 'subscriptions', 'licences', 'projects', 'commission', 'advertising', 'rent'];

    /** @return array<string, list<mixed>> what can be said again later as well */
    public static function same(): array
    {
        return [
            'about' => ['nullable', 'string', 'max:2000'],
            'buyers' => ['nullable', Rule::in(StrategyMarket::BUYERS)],
            'models' => ['array', 'max:8'],
            'models.*' => ['string', 'distinct', Rule::in(self::MODELS)],
            'offer_keys' => ['array', 'max:50'],
            'offer_keys.*' => ['string', 'distinct', 'max:160'],
        ];
    }
}
