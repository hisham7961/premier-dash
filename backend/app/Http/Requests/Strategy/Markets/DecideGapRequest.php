<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Models\StrategyMarketGap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A gap that is real, or one that is left with a reason. */
final class DecideGapRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([StrategyMarketGap::CONFIRMED, StrategyMarketGap::SET_ASIDE])],
            'because' => ['nullable', 'required_if:decision,'.StrategyMarketGap::SET_ASIDE, 'string', 'min:3', 'max:1000'],
        ];
    }
}
