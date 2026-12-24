<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Models\StrategyMarketEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A paper that somebody can decide on, one that needs more work, or one that is left with a reason: said of the version in front of them. */
final class DecideEntryRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(StrategyMarketEntry::STATES)],
            'on_version' => ['required', 'integer', 'min:1'],
            'because' => ['nullable', 'required_if:decision,'.StrategyMarketEntry::SET_ASIDE, 'string', 'min:3', 'max:1000'],
        ];
    }
}
