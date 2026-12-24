<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\EntryDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A paper on going into a market. An ask that is settled or not needed says why. */
final class BeginEntryRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'market_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'min:3', 'max:200'],
            ...self::same(),
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function same(): array
    {
        return [
            ...(new TryEntryRequest)->rules(),
            'activity' => ['nullable', 'string', 'max:200'],
            'offer_keys' => ['array', 'max:50'],
            'offer_keys.*' => ['string', 'distinct', 'max:160'],
            'asks' => ['array', 'max:20'],
            'asks.*.key' => ['required', 'distinct', Rule::in(EntryDesk::ASKS)],
            'asks.*.state' => ['required', Rule::in(EntryDesk::STATES_OF_AN_ASK)],
            'asks.*.note' => ['nullable', 'required_unless:asks.*.state,open', 'string', 'max:1000'],
            'stops' => ['array', 'max:20'],
            'stops.*' => ['string', 'min:3', 'max:500'],
            'note' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
