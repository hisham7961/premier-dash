<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Models\StrategyMarket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Follow a market, or leave it with a reason. */
final class DecideMarketRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([StrategyMarket::FOLLOWED, StrategyMarket::SET_ASIDE])],
            'because' => ['nullable', 'required_if:decision,'.StrategyMarket::SET_ASIDE, 'string', 'min:3', 'max:1000'],
        ];
    }
}
