<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use App\Domain\Research\Limits\RunAllowance;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\AiProvider;
use App\Models\WorkforceBudget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody asks an office to be allowed to spend, and for whom in it. */
final class AskForOfficeBudgetRequest extends FormRequest
{
    /** Nothing is an amount as well: it keeps a part of the office from paid work. */
    private const MONEY = 'regex:/^\d{1,9}(\.\d{1,3})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $sources = [RunAllowance::PAID_SEARCH, ...AiProvider::query()->where('kind', '<>', AiProvider::KIND_MOCK)->pluck('key')->all()];
        $rules = [
            'scope' => ['required', 'string', Rule::in(WorkforceBudget::SCOPES)],
            // The number of a department, an employee or a project here, or the key of a kind of work.
            'target' => ['prohibited_if:scope,'.WorkforceBudget::OFFICE, 'required_unless:scope,'.WorkforceBudget::OFFICE, 'nullable', ...$this->input('scope') === WorkforceBudget::ROLE ? ['string', 'max:80'] : ['integer', 'min:1']],
            'provider' => ['nullable', 'string', Rule::in($sources)],
            'currency' => ['required', 'string', new CurrencyInUse],
            'month_money' => ['required', 'string', self::MONEY],
            'day_money' => ['nullable', 'string', self::MONEY],
            'run_money' => ['nullable', 'string', self::MONEY],
            'paid_sources' => ['present', 'array', 'max:40'],
            'paid_sources.*' => ['string', 'distinct', Rule::in($sources)],
            'limits' => ['present', 'array:'.implode(',', [...array_keys(WorkforceBudget::UNITS), 'at_once'])],
            'limits.at_once' => ['integer', 'between:1,500'],
            'when_near' => ['required', 'string', Rule::in(WorkforceBudget::WHEN_NEAR)],
            'until' => ['nullable', 'date_format:Y-m-d'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];

        foreach (WorkforceBudget::UNITS as $unit => $windows) {
            $rules['limits.'.$unit] = ['array:'.implode(',', $windows)];
            $rules['limits.'.$unit.'.*'] = ['integer', 'min:0', 'max:1000000000'];
        }

        return $rules;
    }

    /** @return array<string, mixed> as the desk takes it */
    public function says(): array
    {
        $said = $this->validated();
        $said['limits'] = array_filter(array_map(static fn (mixed $one): mixed => is_array($one) ? array_map(intval(...), $one) : (int) $one, $said['limits']), static fn (mixed $one): bool => $one !== []);
        $said['paid_sources'] = array_values($said['paid_sources']);
        $said['currency'] = strtoupper($said['currency']);

        return $said;
    }
}
