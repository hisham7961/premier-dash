<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Spend;

use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\AiProvider;
use App\Models\ResearchBudget;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a company may take and pay for its research, as somebody asks for it. Money comes as text. */
final class AskForBudgetRequest extends FormRequest
{
    private const MONEY = 'regex:/^(?!0+(\.0+)?$)\d{1,9}(\.\d{1,3})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $sources = [RunAllowance::PAID_SEARCH, ...AiProvider::query()->where('kind', '<>', AiProvider::KIND_MOCK)->pluck('key')->all()];
        $lists = StrategyWatchlist::query()->where('legal_entity_id', $this->route('entity')->id)->whereNot('state', StrategyWatchlist::STOPPED)->pluck('id')->all();
        $rules = [
            // One list is a part of the work on lists, so a budget for it is one for that work.
            'module' => ['nullable', 'required_with:watchlist_id', 'string', Rule::in($this->filled('watchlist_id') ? [ResearchModule::WATCHLISTS] : ResearchModule::ALL)],
            'watchlist_id' => ['nullable', 'integer', 'prohibits:provider', Rule::in($lists)],
            'provider' => ['nullable', 'string', Rule::in($sources)],
            'currency' => ['nullable', 'required_with:month_money', 'string', new CurrencyInUse],
            'month_money' => ['nullable', 'string', self::MONEY],
            'day_money' => ['nullable', 'string', self::MONEY],
            'run_money' => ['nullable', 'string', self::MONEY],
            'paid_sources' => ['present', 'array', 'max:40'],
            'paid_sources.*' => ['string', 'distinct', Rule::in($sources)],
            'limits' => ['present', 'array:'.implode(',', [...Unit::IN_KIND, Unit::TOKENS])],
            'max_age_seconds' => ['nullable', 'integer', 'min:0', 'max:31536000'],
            'priority' => ['nullable', 'integer', 'between:1,9'],
            'from_hour' => ['nullable', 'required_with:until_hour', 'integer', 'between:0,23'],
            'until_hour' => ['nullable', 'required_with:from_hour', 'integer', 'between:0,23', 'different:from_hour'],
            'when_used_up' => ['required', Rule::in(ResearchBudget::WHEN_USED_UP)],
            'until' => ['nullable', 'date_format:Y-m-d'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];

        foreach ([...Unit::IN_KIND, Unit::TOKENS] as $unit) {
            $rules['limits.'.$unit] = ['array:'.implode(',', Unit::WINDOWS)];
            $rules['limits.'.$unit.'.*'] = ['integer', 'min:0', 'max:1000000000000'];
        }

        return $rules;
    }

    /** @return array<string, mixed> as the columns have it */
    public function says(): array
    {
        $said = $this->validated();
        $said['limits'] = array_filter(array_map(static fn (array $windows): array => array_map(intval(...), $windows), $said['limits']));
        $said['paid_sources'] = array_values($said['paid_sources']);
        $said['currency'] ??= 'USD';
        $said['priority'] ??= 5;

        return $said;
    }
}
