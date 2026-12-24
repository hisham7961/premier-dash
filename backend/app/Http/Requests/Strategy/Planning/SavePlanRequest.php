<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\LegalEntity;
use App\Models\StrategyKeyResult;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What is written on a draft. A part that is sent takes the place of that part, row by row by its key; a part that is not sent stays. */
final class SavePlanRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'name' => ['sometimes', 'string', 'min:3', 'max:200'],
            'language' => ['sometimes', Rule::in(['en', 'ar'])],
            ...self::same(),
        ];
    }

    /** @return array<string, list<mixed>> what a plan is begun with and written with alike */
    public static function same(): array
    {
        $key = ['sometimes', 'string', 'regex:/^[a-z0-9_-]{3,40}$/'];
        $keys = ['string', 'regex:/^[a-z0-9_-]{3,40}$/'];
        $company = request()->route('entity');
        $here = null;
        // Somebody who does not reach the company is as somebody who is not there.
        $person = ['nullable', 'integer', Rule::exists('users', 'id')->where(static function (Builder $of) use ($company, &$here): void {
            $of->whereIn('id', $here ??= CompaniesInReach::people((int) ($company instanceof LegalEntity ? $company->id : $company)));
        })];
        $day = ['nullable', 'date_format:Y-m-d'];
        $amount = ['regex:/^\d{1,14}(\.\d{1,4})?$/'];
        $number = ['regex:/^-?\d{1,14}(\.\d{1,6})?$/'];
        $basis = Rule::in(AmountBasis::ALL);

        return [
            'summary' => ['nullable', 'string', 'max:4000'],
            'starts_on' => $day, 'ends_on' => $day, 'owner_id' => $person,
            'countries' => ['sometimes', 'array', 'max:30'], 'countries.*' => ['string', 'regex:/^[A-Z]{2}$/', 'distinct'],
            'segment_keys' => ['sometimes', 'array', 'max:50'], 'segment_keys.*' => ['string', 'max:80'],
            'offer_keys' => ['sometimes', 'array', 'max:50'], 'offer_keys.*' => ['string', 'max:80'],
            'because' => ['nullable', 'string', 'max:4000'], 'trade_off' => ['nullable', 'string', 'max:4000'],

            'themes' => ['sometimes', 'array', 'max:12'],
            'themes.*.key' => $key, 'themes.*.name' => ['required', 'string', 'max:200'], 'themes.*.why' => ['nullable', 'string', 'max:2000'], 'themes.*.priority' => ['sometimes', 'integer', 'between:1,5'],

            'assumptions' => ['sometimes', 'array', 'max:40'],
            'assumptions.*.key' => $key, 'assumptions.*.text' => ['required', 'string', 'max:1000'], 'assumptions.*.basis' => ['sometimes', $basis], 'assumptions.*.source' => ['nullable', 'string', 'max:300'],
            'assumptions.*.evidence_ids' => ['sometimes', 'array', 'max:10'], 'assumptions.*.evidence_ids.*' => ['integer', 'min:1'],
            'assumptions.*.metric' => ['nullable', 'string', 'max:80'], 'assumptions.*.over' => ['required_with:assumptions.*.metric', Rule::in(GoalSpan::ALL)],
            'assumptions.*.expected' => ['nullable', 'required_with:assumptions.*.metric', 'string', ...$number], 'assumptions.*.tolerance' => ['nullable', 'required_with:assumptions.*.metric', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],

            'risks' => ['sometimes', 'array', 'max:40'],
            'risks.*.key' => $key, 'risks.*.text' => ['required', 'string', 'max:1000'], 'risks.*.likelihood' => ['nullable', Rule::in(['low', 'medium', 'high'])], 'risks.*.effect' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'risks.*.answer' => ['nullable', 'string', 'max:1000'], 'risks.*.person_id' => $person,

            'objectives' => ['sometimes', 'array', 'max:20'],
            'objectives.*.key' => $key, 'objectives.*.name' => ['required', 'string', 'max:300'], 'objectives.*.theme_key' => ['nullable', ...$keys], 'objectives.*.why' => ['nullable', 'string', 'max:2000'],
            'objectives.*.due_on' => $day, 'objectives.*.person_id' => $person,
            'objectives.*.key_results' => ['sometimes', 'array', 'max:8'],
            'objectives.*.key_results.*.key' => $key, 'objectives.*.key_results.*.name' => ['required', 'string', 'max:300'],
            'objectives.*.key_results.*.measure' => ['required', Rule::in([StrategyKeyResult::METRIC, StrategyKeyResult::COUNTED])],
            'objectives.*.key_results.*.metric' => ['required_if:objectives.*.key_results.*.measure,metric', 'nullable', 'string', 'max:80'],
            'objectives.*.key_results.*.over' => ['required_if:objectives.*.key_results.*.measure,metric', 'nullable', Rule::in(GoalSpan::ALL)],
            'objectives.*.key_results.*.unit' => ['required_if:objectives.*.key_results.*.measure,counted', 'nullable', 'string', 'max:40'],
            'objectives.*.key_results.*.currency' => ['nullable', 'string', new CurrencyInUse], 'objectives.*.key_results.*.better' => ['sometimes', Rule::in([StrategyKeyResult::UP, StrategyKeyResult::DOWN])],
            'objectives.*.key_results.*.baseline' => ['nullable', 'string', ...$number], 'objectives.*.key_results.*.baseline_on' => $day,
            'objectives.*.key_results.*.target' => ['required', 'string', ...$number], 'objectives.*.key_results.*.target_on' => ['required', 'date_format:Y-m-d'],
            'objectives.*.key_results.*.person_id' => $person, 'objectives.*.key_results.*.note' => ['nullable', 'string', 'max:1000'],

            'initiatives' => ['sometimes', 'array', 'max:40'],
            'initiatives.*.key' => $key, 'initiatives.*.name' => ['required', 'string', 'max:300'], 'initiatives.*.what' => ['nullable', 'string', 'max:4000'], 'initiatives.*.theme_key' => ['nullable', ...$keys],
            'initiatives.*.objective_keys' => ['sometimes', 'array', 'max:20'], 'initiatives.*.objective_keys.*' => $keys, 'initiatives.*.person_id' => $person,
            'initiatives.*.starts_on' => $day, 'initiatives.*.due_on' => $day, 'initiatives.*.country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'initiatives.*.budget' => ['nullable', 'array:amount,currency,basis,source'], 'initiatives.*.budget.amount' => ['required_with:initiatives.*.budget', 'string', ...$amount],
            'initiatives.*.budget.currency' => ['required_with:initiatives.*.budget', 'string', new CurrencyInUse], 'initiatives.*.budget.basis' => ['required_with:initiatives.*.budget', $basis], 'initiatives.*.budget.source' => ['nullable', 'string', 'max:300'],
            'initiatives.*.budget_id' => ['nullable', 'integer', 'min:1'], 'initiatives.*.means' => ['sometimes', 'array', 'max:20'], 'initiatives.*.means.*' => ['string', 'max:200'],
            'initiatives.*.waits_for' => ['sometimes', 'array', 'max:20'], 'initiatives.*.waits_for.*' => $keys,
            'initiatives.*.milestones' => ['sometimes', 'array', 'max:24'], 'initiatives.*.milestones.*.key' => $key, 'initiatives.*.milestones.*.name' => ['required', 'string', 'max:300'], 'initiatives.*.milestones.*.on' => ['required', 'date_format:Y-m-d'],
            // What a calculation takes is asked by the engine that does it, which answers field by field.
            'initiatives.*.project' => ['nullable', 'array'],
        ];
    }
}
