<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Let something rest, pause it, stop it or go on. A pause says why, so that nobody takes silence for calm. */
final class TurnWatchedRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isItem = $this->route('item') !== null;

        return [
            'state' => ['required', Rule::in($isItem ? array_values(array_diff(StrategyWatchItem::STATES, [StrategyWatchItem::SUGGESTED])) : StrategyWatchlist::STATES)],
            'until' => $isItem ? ['nullable', 'required_if:state,'.StrategyWatchItem::SNOOZED, 'date_format:Y-m-d'] : ['prohibited'],
            'because' => ['nullable', 'required_if:state,paused', 'string', 'min:3', 'max:500'],
        ];
    }
}
