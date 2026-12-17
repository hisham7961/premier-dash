<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\TaxPresentation;
use Illuminate\Validation\Rule;

/**
 * A question about concentration: one figure, one kind of entity, over one period.
 *
 * Narrower than an analytics query on purpose. Two figures would be two rankings — an entity
 * that is class A by revenue may be class C by gross profit, and the useful thing is to see
 * both letters rather than a blend of them. A time grain would be a different question again:
 * which months account for most of the year is a perfectly good question and the ordinary
 * query answers it.
 */
class AbcRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'metric' => ['required', 'string', 'max:64'],
            'dimension' => ['required', 'string', 'max:64'],
            // Accepted so it can be refused with its reason. Dropping it silently would leave a
            // client author believing ABC-by-month works and reading a ranking of entities as one.
            'grain' => ['sometimes', 'nullable', Rule::in(Grain::all())],
            'tax' => ['sometimes', Rule::in(TaxPresentation::all())],
            'threshold_a' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'threshold_b' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.AnalyticsQuery::MAX_LIMIT],
            'offset' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'filters' => ['sometimes', 'array'],
            'compare' => ['sometimes', Rule::in(ComparisonMode::all())],
            'compare_start' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d'],
            'compare_end' => ['required_if:compare,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:compare_start'],
        ];
    }

    /**
     * The question whose answer is ranked.
     *
     * Totals are forced on, not offered: the engine refuses to classify a figure it has no total
     * for, so a request that asked for no total would be refused for the wrong reason. The sort
     * is the metric itself, descending, which is also what the ranking needs — stated here so a
     * reader of the served query sees the order the classes were taken in.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function analyticsQuery(): AnalyticsQuery
    {
        return AnalyticsQuery::fromArray(
            [
                'metrics' => [$this->string('metric')->toString()],
                'dimensions' => [$this->string('dimension')->toString()],
                'grain' => $this->input('grain'),
                'tax' => $this->input('tax'),
                'filters' => $this->input('filters', []),
                'sort' => $this->string('metric')->toString(),
                'direction' => 'desc',
                'limit' => (int) $this->input('limit', 50),
                'offset' => (int) $this->input('offset', 0),
                'totals' => true,
            ],
            $this->user(),
            $this->dateRange(),
        );
    }

    public function comparison(): string
    {
        return (string) $this->input('compare', ComparisonMode::NONE);
    }

    /** @throws InvalidAnalyticsQuery */
    public function thresholds(): AbcThresholds
    {
        return AbcThresholds::of(
            $this->filled('threshold_a') ? (string) $this->input('threshold_a') : null,
            $this->filled('threshold_b') ? (string) $this->input('threshold_b') : null,
        );
    }
}
