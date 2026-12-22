<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Models\SavedAnalysis;
use Illuminate\Validation\Rule;

/**
 * Saving a question.
 *
 * Laravel checks the envelope — a name, a kind, a share flag and a definition object.
 * `AnalysisDefinition` checks the question inside it, and the controller proves it answers
 * before the row is written.
 */
class SavedAnalysisRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            // Each kind has a page of its own that writes it. One written here as a report would hold
            // no report, and only the reports page would list it.
            'kind' => ['sometimes', Rule::in([SavedAnalysis::KIND_ANALYSIS])],
            'shared' => ['sometimes', 'boolean'],
            'definition' => ['required', 'array'],
        ];
    }

    public function kind(): string
    {
        return (string) $this->input('kind', SavedAnalysis::KIND_ANALYSIS);
    }

    /** @throws InvalidAnalyticsQuery */
    public function definition(): AnalysisDefinition
    {
        $definition = $this->input('definition');

        return AnalysisDefinition::fromArray(is_array($definition) ? $definition : []);
    }
}
