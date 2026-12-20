<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\WhatIf\ScenarioDefinition;

/**
 * Saving a supposition, checked by exactly the rules that run one.
 *
 * Extends {@see WhatIfRequest} rather than repeating its rules, so a scenario cannot be saved in a
 * shape the simulator would refuse: the levers must be modelled, each may appear once, and a price
 * or discount assumption must say what it supposes about volume. A library of scenarios that cannot
 * be run is worse than no library, because each one looks like a question somebody could ask again.
 */
class WhatIfScenarioRequest extends WhatIfRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],
        ]);
    }

    public function scenarioName(): string
    {
        return trim((string) $this->validated('name'));
    }

    public function scenarioDescription(): ?string
    {
        $description = $this->validated('description');

        return is_string($description) && trim($description) !== '' ? trim($description) : null;
    }

    public function isShared(): bool
    {
        return $this->boolean('shared');
    }

    /** The question as it will be stored: the levers, the period and the reporting currency. */
    public function definition(): ScenarioDefinition
    {
        $context = $this->metricContext();

        return ScenarioDefinition::of(
            $this->assumptions(),
            $this->input('range') === 'custom' || $this->filled('start')
                ? ['start' => $context->range->start->toDateString(), 'end' => $context->range->end->toDateString()]
                : ['preset' => (string) ($this->input('range') ?? ScenarioDefinition::DEFAULT_PRESET)],
            $this->filled('currency') ? strtoupper((string) $this->input('currency')) : null,
        );
    }
}
