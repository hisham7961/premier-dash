<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Intelligence\WhatIf\Lever;
use App\Domain\Intelligence\WhatIf\ScenarioDefinition;

/**
 * Editing a saved supposition: a rename, a sharing change, or a different set of levers.
 *
 * Every field is optional and only what arrives changes, but a set of assumptions that arrives is
 * held to the same rules as a new one — {@see WhatIfRequest} does that, including §36's rule about
 * volume. Editing is not a way around a rule that saving enforces.
 */
class WhatIfScenarioUpdateRequest extends WhatIfRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        // The one difference from saving: a request that only renames carries no levers at all.
        $rules['assumptions'] = ['sometimes', 'array', 'min:1', 'max:'.count(Lever::MODELLED)];

        return array_merge($rules, [
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],
        ]);
    }

    public function changesAssumptions(): bool
    {
        return $this->has('assumptions');
    }

    /**
     * Only the fields that arrived, so a rename cannot blank a description by omission.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('name')) {
            $changes['name'] = trim((string) $this->validated('name'));
        }

        if ($this->has('description')) {
            $description = $this->validated('description');
            $changes['description'] = is_string($description) && trim($description) !== '' ? trim($description) : null;
        }

        if ($this->has('shared')) {
            $changes['shared'] = $this->boolean('shared');
        }

        return $changes;
    }

    /** The replacement question, when one was sent. */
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
