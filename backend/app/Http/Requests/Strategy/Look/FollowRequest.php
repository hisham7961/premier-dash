<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use App\Models\StrategyParty;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Something new to follow, or how something that is followed is to be followed. What it is does not change any more. */
final class FollowRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $what = $this->isMethod('put') ? ['prohibited'] : ['nullable'];

        return [
            'kind' => [$this->isMethod('put') ? 'prohibited' : 'required', 'string', Rule::in(StrategyWatchItem::KINDS)],
            'name' => ['required', 'string', 'min:2', 'max:300'],
            'address' => [...$what, 'string', 'max:2000'],
            'words' => [...$what, 'string', 'max:300'],
            'country' => [...$what, 'string', 'regex:/^[A-Z]{2}$/'],
            'language' => [...$what, Rule::in(['ar', 'en'])],
            'only' => [...$what, 'string', 'max:300'],
            'party_id' => [...$what, 'integer', 'min:1'],
            'priority' => ['nullable', Rule::in(StrategyWatchlist::PRIORITIES)],
            'threshold' => ['nullable', 'string', 'regex:/^(?!0+(\.0+)?$)\d{1,3}(\.\d{1,2})?$/'],
            'asked_hours' => ['nullable', 'integer', 'min:6', 'max:720'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> as the columns have it */
    public function says(): array
    {
        $said = $this->validated();

        if (array_key_exists('party_id', $said)) {
            $said['strategy_party_id'] = $said['party_id'] === null ? null : StrategyParty::whichCountsFor((int) $said['party_id']);
        }

        unset($said['party_id']);

        return $this->isMethod('put') ? [...['priority' => null, 'threshold' => null, 'asked_hours' => null], ...$said] : $said;
    }
}
