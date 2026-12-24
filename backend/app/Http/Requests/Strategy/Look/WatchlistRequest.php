<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use App\Models\StrategyParty;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A list as a whole. To change it, the version that was read goes with it. */
final class WatchlistRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'about' => ['required', 'string', Rule::in(StrategyWatchlist::ABOUT)],
            // The statement of the profile it is about, `brand:12`.
            'about_key' => ['nullable', 'required_if:about,brand,category,product,market', 'string', 'max:120'],
            'party_id' => ['nullable', 'required_if:about,party', 'integer', 'min:1'],
            'priority' => ['required', Rule::in(StrategyWatchlist::PRIORITIES)],
            'tells_from' => ['required', Rule::in(StrategyWatchlist::TELLS_FROM)],
            'threshold' => ['required', 'string', 'regex:/^(?!0+(\.0+)?$)\d{1,3}(\.\d{1,2})?$/'],
            'pages_a_month' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'countries' => ['present', 'array', 'max:20'],
            'countries.*' => ['string', 'regex:/^[A-Z]{2}$/', 'distinct'],
            'languages' => ['required', 'array', 'min:1', 'max:2'],
            'languages.*' => ['string', Rule::in(['ar', 'en']), 'distinct'],
            // Sites this list never opens.
            'left_out' => ['present', 'array', 'max:100'],
            'left_out.*' => ['string', 'max:253', 'regex:/^(?!-)([a-z0-9-]+\.)+[a-z]{2,}$/', 'distinct'],
            'follows_suggestions' => ['required', 'boolean'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'version' => [$this->isMethod('put') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> as the columns have it */
    public function says(): array
    {
        $said = $this->validated();
        $its = in_array($said['about'], ['company', 'party'], true) ? null : $said['about_key'];

        return [...array_diff_key($said, ['party_id' => 1, 'version' => 1]), 'about_key' => $its, 'strategy_party_id' => $said['about'] === 'party' ? StrategyParty::whichCountsFor((int) $said['party_id']) : null, 'owner_id' => $said['owner_id'] ?? null];
    }
}
