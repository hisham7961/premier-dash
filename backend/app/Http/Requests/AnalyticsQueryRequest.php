<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\TaxPresentation;
use Illuminate\Validation\Rule;

/**
 * The shape of an analytical question as it arrives over HTTP.
 *
 * Laravel checks the shape; `AnalyticsQuery` checks the meaning. Nothing from here reaches SQL —
 * the names are looked up in the registries and the expressions come from the registries alone.
 */
class AnalyticsQueryRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'metrics' => ['required'],
            'metrics.*' => ['string', 'max:64'],
            'dimensions' => ['sometimes'],
            'dimensions.*' => ['string', 'max:64'],
            'grain' => ['sometimes', 'nullable', Rule::in(Grain::all())],
            'tax' => ['sometimes', Rule::in(TaxPresentation::all())],
            'sort' => ['sometimes', 'nullable', 'string', 'max:64'],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.AnalyticsQuery::MAX_LIMIT],
            'offset' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'totals' => ['sometimes', 'boolean'],
            'filters' => ['sometimes', 'array'],
            'compare' => ['sometimes', Rule::in(ComparisonMode::all())],
            'compare_start' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d'],
            'compare_end' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:compare_start'],
        ];
    }

    /**
     * The validated question.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function analyticsQuery(): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(
            $this->only(['metrics', 'dimensions', 'grain', 'tax', 'sort', 'direction', 'limit', 'offset', 'totals', 'filters']),
            $this->user(),
            $this->dateRange(),
        );
    }

    public function comparison(): string
    {
        return (string) $this->input('compare', ComparisonMode::NONE);
    }
}
