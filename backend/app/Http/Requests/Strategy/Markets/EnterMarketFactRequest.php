<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\MarketTopic;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One fact about a market, with its source, what it counts and its days. */
final class EnterMarketFactRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'measure' => ['nullable', Rule::in(array_keys(MarketTopic::MEASURES))],
            'topic' => ['required_without:measure', 'prohibits:measure', Rule::in(MarketTopic::ALL)],
            'offer_key' => ['nullable', 'string', 'max:160'],
            'definition' => ['nullable', 'string', 'max:1000'],
            'text' => ['nullable', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'regex:/^[a-z]{2,3}$/'],
            'names' => ['array', 'max:30'],
            'names.*' => ['string', 'distinct', 'max:200'],
            'value' => ['nullable', 'string', 'regex:/^-?\d{1,20}(\.\d{1,6})?$/'],
            'value_to' => ['nullable', 'string', 'regex:/^-?\d{1,20}(\.\d{1,6})?$/'],
            'unit' => ['nullable', 'string', 'regex:/^[a-z_]{1,24}$/'],
            'currency' => ['nullable', 'string', new CurrencyInUse],
            'basis' => ['required', Rule::in(MarketFacts::BASES)],
            'nature' => ['nullable', Rule::in(MarketFacts::NATURES)],
            'about_from' => ['nullable', 'date_format:Y-m-d'],
            'about_to' => ['nullable', 'required_with:about_from', 'date_format:Y-m-d', 'after_or_equal:about_from'],
            'published_on' => ['nullable', 'date_format:Y-m-d'],
            'seen_on' => ['required', 'date_format:Y-m-d'],
            'source_name' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:2048', new PublicPage],
            'evidence_id' => ['nullable', 'integer', 'min:1'],
            'instead_of' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
