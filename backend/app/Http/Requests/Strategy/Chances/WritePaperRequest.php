<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Strategy\Chances\WhatAPaperShows;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A whole version of a feasibility paper. The project engine names whatever is wrong with a plan. */
final class WritePaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = ['string', 'min:3', 'max:2000'];
        $plan = 'content.alternatives.*.plan';

        return [
            // The version it was written on. A first one has none before it.
            'after_version' => [Rule::requiredIf($this->route('paper') !== null), 'integer', 'min:1'],
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'content' => ['required', 'array:summary,alternatives,evidence_ids,capacity,tax,roadmap,criteria,risks,stops,measures,responsible_id,budget,until'],
            'content.summary' => ['required', 'string', 'min:3', 'max:8000'],
            'content.alternatives' => ['required', 'array', 'min:1', 'max:8'],
            'content.alternatives.*' => ['array:key,title,what,is_chosen,plan'],
            'content.alternatives.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9_]{1,40}$/D'],
            'content.alternatives.*.title' => ['required', 'string', 'min:2', 'max:200'],
            'content.alternatives.*.what' => ['required', ...$text],
            'content.alternatives.*.is_chosen' => ['required', 'boolean'],
            $plan => ['sometimes', 'nullable', 'array:currency,starts_on,months,rates_on,discount_rate,lines,cases'],
            $plan.'.lines' => ["required_with:{$plan}", 'array', 'min:1', 'max:60'],
            $plan.'.lines.*' => ['array'],
            $plan.'.lines.*.key' => ['required', 'string', 'regex:/^[a-z0-9_-]{1,40}$/D'],
            $plan.'.lines.*.basis' => ['required', Rule::in(AmountBasis::ALL)],
            'content.evidence_ids' => ['sometimes', 'array', 'max:60'],
            'content.evidence_ids.*' => ['integer', 'min:1', 'distinct'],
            'content.capacity' => ['sometimes', 'array', 'max:20'],
            'content.capacity.*' => ['array:what,has,needs,is_enough'],
            'content.capacity.*.what' => ['required', 'string', 'min:2', 'max:200'],
            'content.capacity.*.has' => ['sometimes', 'nullable', 'string', 'max:200'],
            'content.capacity.*.needs' => ['sometimes', 'nullable', 'string', 'max:200'],
            'content.capacity.*.is_enough' => ['sometimes', 'nullable', 'boolean'],
            'content.tax' => ['sometimes', 'nullable', 'array:is_settled,text'],
            'content.tax.is_settled' => ['required_with:content.tax', 'nullable', 'boolean'],
            'content.tax.text' => ['required_with:content.tax', ...$text],
            'content.roadmap' => ['sometimes', 'array', 'max:40'],
            'content.roadmap.*' => ['array:what,starts_on,ends_on,person_id,done_when'],
            'content.roadmap.*.what' => ['required', 'string', 'min:3', 'max:500'],
            'content.roadmap.*.starts_on' => ['required', 'string', 'date_format:Y-m-d'],
            'content.roadmap.*.ends_on' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:content.roadmap.*.starts_on'],
            'content.roadmap.*.person_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'content.roadmap.*.done_when' => ['required', 'string', 'min:3', 'max:500'],
            'content.criteria' => ['sometimes', 'array', 'max:10'],
            'content.criteria.*' => ['array:measure,at_least,at_most'],
            'content.criteria.*.measure' => ['required', 'distinct', Rule::in(WhatAPaperShows::CRITERIA)],
            'content.criteria.*.at_least' => ['required_without:content.criteria.*.at_most', 'nullable', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'content.criteria.*.at_most' => ['required_without:content.criteria.*.at_least', 'nullable', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'content.risks' => ['sometimes', 'array', 'max:20'],
            'content.risks.*' => ['array:what,level,answer'],
            'content.risks.*.what' => ['required', 'string', 'min:3', 'max:500'],
            'content.risks.*.level' => ['required', Rule::in(['low', 'medium', 'high'])],
            'content.risks.*.answer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'content.stops' => ['sometimes', 'array', 'max:10'],
            'content.stops.*' => $text,
            'content.measures' => ['sometimes', 'array', 'max:10'],
            'content.measures.*' => ['array:key,name,metric,currency,over_days,is_better,checkpoints'],
            'content.measures.*.key' => ['required', 'string', 'distinct', 'regex:/^[a-z0-9_]{1,40}$/D'],
            'content.measures.*.name' => ['required', 'string', 'min:2', 'max:200'],
            'content.measures.*.metric' => ['sometimes', 'nullable', 'string', 'max:80'],
            'content.measures.*.currency' => ['sometimes', 'nullable', 'string', new CurrencyInUse],
            'content.measures.*.over_days' => ['required', 'integer', 'min:1', 'max:366'],
            'content.measures.*.is_better' => ['required', Rule::in(['up', 'down'])],
            'content.measures.*.checkpoints' => ['required', 'array', 'min:1', 'max:24'],
            'content.measures.*.checkpoints.*' => ['array:on,expected,low,high'],
            'content.measures.*.checkpoints.*.on' => ['required', 'string', 'date_format:Y-m-d'],
            'content.measures.*.checkpoints.*.expected' => ['required', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'content.measures.*.checkpoints.*.low' => ['required', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'content.measures.*.checkpoints.*.high' => ['required', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'content.responsible_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'content.budget' => ['sometimes', 'nullable', 'array:amount,currency'],
            'content.budget.amount' => ['required_with:content.budget', 'string', 'regex:/^\d{1,15}(\.\d{1,3})?$/D'],
            'content.budget.currency' => ['required_with:content.budget', 'string', new CurrencyInUse],
            'content.until' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    /** The least, the expected and the most of a day come in that order. */
    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($validator->validated()['content']['measures'] ?? [] as $at => $measure) {
                foreach ($measure['checkpoints'] as $on => $one) {
                    if (bccomp($one['low'], $one['expected'], 3) > 0 || bccomp($one['expected'], $one['high'], 3) > 0) {
                        $validator->errors()->add("content.measures.{$at}.checkpoints.{$on}.expected", (string) __('strategy_chances.problems.not_in_order'));
                    }
                }
            }
        }];
    }
}
