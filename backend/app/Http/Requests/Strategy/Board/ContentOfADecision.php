<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\DecisionWriting;
use App\Domain\Strategy\Board\Measures;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Validation\Rule;

/** What a version of a decision may hold, the same for one that is opened and one that is written on. */
final class ContentOfADecision
{
    private const A_NUMBER = 'regex:/^\d{1,15}(\.\d{1,6})?$/';

    private const A_SIGNED_NUMBER = 'regex:/^-?\d{1,15}(\.\d{1,6})?$/';

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $day = ['string', 'date_format:Y-m-d'];

        return [
            'question' => ['sometimes', 'string', 'max:300'],
            'scope' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'baseline' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'options' => ['sometimes', 'array', 'list', 'max:'.DecisionWriting::MOST_OPTIONS],
            'options.*' => ['array:key,name,what,is_nothing,countries,serves,ability,reaction,risks,levers,cost,project,evidence_ids'],
            'options.*.key' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z0-9_]{1,40}$/', 'distinct'],
            'options.*.name' => ['required', 'string', 'max:160'],
            'options.*.what' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'options.*.is_nothing' => ['sometimes', 'boolean'],
            'options.*.countries' => ['sometimes', 'array', 'list', 'max:20'],
            'options.*.countries.*' => ['string', 'regex:/^[A-Z]{2}$/'],
            'options.*.serves' => ['sometimes', 'array', 'list', 'max:50'],
            'options.*.serves.*' => ['string', 'max:120'],
            'options.*.ability' => ['sometimes', 'nullable', 'array:state,because'],
            'options.*.ability.state' => ['required_with:options.*.ability', Rule::in(['enough', 'tight', 'not_enough', 'unknown'])],
            'options.*.ability.because' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'options.*.reaction' => ['sometimes', 'nullable', 'array:state,because'],
            'options.*.reaction.state' => ['required_with:options.*.reaction', Rule::in(['none', 'mild', 'strong', 'unknown'])],
            'options.*.reaction.because' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'options.*.risks' => ['sometimes', 'array', 'list', 'max:20'],
            'options.*.risks.*' => ['array:text,likelihood,effect,answer'],
            'options.*.risks.*.text' => ['required', 'string', 'max:500'],
            'options.*.risks.*.likelihood' => ['required', Rule::in(['low', 'medium', 'high'])],
            'options.*.risks.*.effect' => ['required', Rule::in(['low', 'medium', 'high'])],
            'options.*.risks.*.answer' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'options.*.levers' => ['sometimes', 'array', 'list', 'max:'.count(Lever::MODELLED)],
            'options.*.levers.*' => ['array:lever,percent'],
            'options.*.levers.*.lever' => ['required', Rule::in(Lever::MODELLED)],
            'options.*.levers.*.percent' => ['required', 'string', 'regex:/^-?\d{1,3}(\.\d{1,2})?$/'],
            'options.*.cost' => ['sometimes', 'nullable', 'array:amount,currency,basis'],
            'options.*.cost.amount' => ['required_with:options.*.cost', 'string', self::A_NUMBER],
            'options.*.cost.currency' => ['required_with:options.*.cost', 'string', new CurrencyInUse],
            'options.*.cost.basis' => ['required_with:options.*.cost', Rule::in(['quoted', 'assumed'])],
            // The engine of projects checks its own plan, and names the field that is wrong.
            'options.*.project' => ['sometimes', 'nullable', 'array:currency,starts_on,months,rates_on,discount_rate,lines,cases'],
            'options.*.evidence_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'options.*.evidence_ids.*' => ['integer', 'min:1'],
            'weights' => ['sometimes', 'array:'.implode(',', Criteria::ALL)],
            'weights.*' => ['string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'weights_because' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'assumptions' => ['sometimes', 'array', 'list', 'max:50'],
            'assumptions.*' => ['array:text,basis,source,evidence_ids'],
            'assumptions.*.text' => ['required', 'string', 'max:500'],
            'assumptions.*.basis' => ['required', Rule::in(['verified', 'quoted', 'observed', 'assumed'])],
            'assumptions.*.source' => ['sometimes', 'nullable', 'string', 'max:500'],
            'assumptions.*.evidence_ids' => ['sometimes', 'array', 'list', 'max:50'],
            'assumptions.*.evidence_ids.*' => ['integer', 'min:1'],
            'chosen' => ['sometimes', 'nullable', 'string', 'max:40'],
            'because' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'responsible_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'holds_until' => ['sometimes', 'nullable', ...$day],
            'measure' => ['sometimes', 'nullable', 'array:metric,name,unit,expected,higher_is_better,tolerance,from,to'],
            'measure.metric' => ['required_with:measure', 'string', 'max:64'],
            'measure.name' => ['required_if:measure.metric,'.Measures::OWN, 'nullable', 'string', 'max:160'],
            'measure.unit' => ['sometimes', 'nullable', 'string', 'max:40'],
            'measure.expected' => ['required_with:measure', 'string', self::A_SIGNED_NUMBER],
            'measure.higher_is_better' => ['required_with:measure', 'boolean'],
            'measure.tolerance' => ['sometimes', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'measure.from' => ['required_with:measure', ...$day],
            'measure.to' => ['required_with:measure', ...$day, 'after_or_equal:measure.from'],
        ];
    }
}
