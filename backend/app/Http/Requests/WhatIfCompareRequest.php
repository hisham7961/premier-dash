<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\WhatIf\ScenarioLibrary;
use App\Domain\Reporting\Definition\ReportDefinition;
use Illuminate\Validation\Rule;

/**
 * Which saved scenarios to put side by side, and — when exporting — in what file.
 *
 * The count is capped because each scenario runs the whole profit chain, and because a comparison of
 * a dozen columns is a wall rather than a comparison. `format` is only read by the export route.
 */
class WhatIfCompareRequest extends AnalyticsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'ids' => ['required', 'array', 'min:1', 'max:'.ScenarioLibrary::COMPARISON_LIMIT],
            'ids.*' => ['integer', 'min:1'],
            'format' => ['sometimes', Rule::in(ReportDefinition::TABLE_FORMATS)],
        ]);
    }

    /**
     * @return array<int, int>
     */
    public function scenarioIds(): array
    {
        /** @var array<int, mixed> $ids */
        $ids = (array) $this->validated('ids', []);

        return array_values(array_unique(array_map(static fn ($id): int => (int) $id, $ids)));
    }

    public function fileFormat(): string
    {
        return (string) $this->input('format');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'ids.max' => (string) __('requests.comparison_limit', ['count' => ScenarioLibrary::COMPARISON_LIMIT]),
            'ids.required' => (string) __('requests.comparison_needs_scenarios'),
        ]);
    }
}
