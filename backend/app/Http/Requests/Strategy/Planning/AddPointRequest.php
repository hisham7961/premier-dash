<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Strategy\Planning\AnalysisDesk;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One point of an analysis: where it stands, what it says, on which day and with what behind it. */
final class AddPointRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'place' => ['required', 'string', 'max:20'],
            'text' => ['required', 'string', 'min:3', 'max:1000'],
            'language' => ['required', Rule::in(['en', 'ar'])],
            'weight' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'on' => ['nullable', 'date_format:Y-m-d'],
            'instead_of' => ['nullable', 'integer', 'min:1'],
            'evidence_ids' => ['sometimes', 'array', 'max:10'], 'evidence_ids.*' => ['integer', 'min:1'],
            'source_name' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500', new PublicPage],
            'says' => ['sometimes', 'array:'.implode(',', self::NUMBERS)],
            'says.basis' => ['nullable', Rule::in([AnalysisDesk::PUBLISHED, AnalysisDesk::PROXY, ...AmountBasis::ALL])],
            'says.definition' => ['nullable', 'string', 'max:500'], 'says.stands_for' => ['nullable', 'string', 'max:500'], 'says.quote' => ['nullable', 'string', 'max:500'], 'says.year' => ['nullable', 'integer', 'between:1990,2100'],
            'says.growth' => ['nullable', 'string', 'regex:/^-?\d{1,4}(\.\d{1,2})?$/'],
            'says.our_share' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,3})?$/'], 'says.largest_rival_share' => ['nullable', 'string', 'regex:/^(?!0+(\.0+)?$)\d{1,3}(\.\d{1,3})?$/'],
            'says.offer_key' => ['nullable', 'string', 'max:80'],
            'says.party_id' => ['nullable', 'integer', 'min:1'], 'says.x' => ['nullable', 'string', 'regex:/^(100|\d{1,2})(\.\d)?$/'], 'says.y' => ['nullable', 'string', 'regex:/^(100|\d{1,2})(\.\d)?$/'],
            'says.levers' => ['nullable', 'array', 'max:5'], 'says.levers.*' => ['array:lever,percent'], 'says.levers.*.lever' => ['required', 'distinct', Rule::in(Lever::MODELLED)], 'says.levers.*.percent' => ['required', 'string', 'regex:/^-?\d{1,3}(\.\d{1,2})?$/'],
            'says.use' => ['nullable', Rule::in(self::USES)], 'says.amount' => ['nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,4})?$/'], 'says.currency' => ['nullable', 'string', new CurrencyInUse], 'says.source' => ['nullable', 'string', 'max:300'],
            'says.plan_id' => ['nullable', 'integer', 'min:1'], 'says.initiative_key' => ['nullable', 'string', 'max:40'], 'says.project' => ['nullable', 'array'],
        ];
    }

    /** What a use of money can be. */
    public const USES = ['product', 'marketing', 'inventory', 'technology', 'expansion', 'partnership', 'other'];

    /** What a point can say beside its words. Which of them it takes is asked by the kind of analysis. */
    private const NUMBERS = ['basis', 'definition', 'stands_for', 'quote', 'year', 'growth', 'our_share', 'largest_rival_share', 'offer_key', 'party_id', 'x', 'y', 'levers', 'use', 'amount', 'currency', 'source', 'plan_id', 'initiative_key', 'project'];
}
