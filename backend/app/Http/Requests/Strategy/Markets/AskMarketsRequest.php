<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\MarketBook;
use App\Models\StrategyMarket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which markets: every way they can be narrowed, on the list and in the comparison. */
final class AskMarketsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(StrategyMarket::KINDS)],
            'state' => ['nullable', Rule::in(StrategyMarket::STATES)],
            'relation' => ['nullable', Rule::in(MarketBook::RELATIONS)],
            'region' => ['nullable', 'string', 'max:32'],
            'buyers' => ['nullable', Rule::in(['consumers', 'businesses'])],
            'model' => ['nullable', Rule::in(NameMarketRequest::MODELS)],
            'offer' => ['nullable', 'string', 'max:160'],
            'offer_kind' => ['nullable', 'string', 'max:24'],
            'segment' => ['nullable', 'string', 'max:200'],
            'words' => ['nullable', 'string', 'max:120'],
            'markets' => ['array', 'max:12'],
            'markets.*' => ['integer', 'distinct', 'min:1'],
        ];
    }
}
