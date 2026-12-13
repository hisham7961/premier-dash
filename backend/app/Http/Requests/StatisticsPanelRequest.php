<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\TaxPresentation;
use Illuminate\Validation\Rule;

/**
 * Running a statistics panel, or an ad-hoc question from the Data Explorer.
 *
 * Everything here is an override of a declared panel, or — for the explorer — the whole
 * question. Either way the identifiers are checked against the registries by
 * `AnalysisDefinition` and `AnalyticsQuery` before any SQL is assembled.
 */
class StatisticsPanelRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'grain' => ['sometimes', 'nullable', Rule::in(Grain::all())],
            'tax' => ['sometimes', Rule::in(TaxPresentation::all())],
            'sort' => ['sometimes', 'nullable', 'string', 'max:64'],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.AnalyticsQuery::MAX_LIMIT],
            'filters' => ['sometimes', 'array'],
            'compare' => ['sometimes', Rule::in(ComparisonMode::all())],
            'compare_start' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d'],
            'compare_end' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:compare_start'],
            'definition' => ['sometimes', 'array'],
            'definition.visualisation' => ['sometimes', Rule::in(AnalysisDefinition::VISUALISATIONS)],
        ];
    }
}
