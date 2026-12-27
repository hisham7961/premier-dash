<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Technology;

use App\Models\EnterpriseCostRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whose a cost is (`label`), or by what a shared one is divided (`driver`). */
final class ProposeCostRuleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isLabel = $this->input('kind') !== EnterpriseCostRule::DRIVER;
        $by = $this->input('divided_by');

        return [
            'kind' => ['required', 'string', Rule::in([EnterpriseCostRule::LABEL, EnterpriseCostRule::DRIVER])],
            'project' => $isLabel ? ['required', 'integer', 'min:1'] : ['prohibited'],
            // A mark as it was offered: its name, a new line and its value.
            'label' => $isLabel ? ['required_without:service', 'nullable', 'string', 'max:621', 'regex:/^[^\n]{1,120}\n.{1,500}$/su'] : ['prohibited'],
            'service' => $isLabel ? ['prohibits:label', 'nullable', 'string', 'max:500'] : ['nullable', 'string', 'max:500'],
            'category' => $isLabel ? ['prohibited'] : ['prohibits:service', 'nullable', 'string', 'max:24'],
            'grows' => $isLabel ? ['nullable', 'string', Rule::in(EnterpriseCostRule::GROWS)] : ['prohibited'],
            'divided_by' => $isLabel ? ['prohibited'] : ['required', 'string', Rule::in(EnterpriseCostRule::DIVIDED_BY)],
            'measure' => ! $isLabel && $by === 'use' ? ['required', 'string', 'max:120'] : ['prohibited'],
            'shares' => ! $isLabel && $by === 'named' ? ['required', 'array', 'list', 'min:1', 'max:50'] : ['prohibited'],
            'shares.*.project' => ['required', 'integer', 'min:1', 'distinct'], 'shares.*.weight' => ['required', 'decimal:0,4', 'gt:0', 'max:1000000'],
            'from_day' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'], 'why' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /** @return array{kind: string, project: ?int, tag: ?string, value: ?string, service: ?string, category: ?string, grows: ?string, divided_by: ?string, measure: ?string, shares: ?array<int, string>, from_day: string, why: string} */
    public function said(): array
    {
        $given = $this->validated();
        [$tag, $value] = isset($given['label']) ? explode("\n", $given['label'], 2) : [null, null];

        return ['kind' => $given['kind'], 'project' => isset($given['project']) ? (int) $given['project'] : null, 'tag' => $tag, 'value' => $value, 'service' => $given['service'] ?? null, 'category' => $given['category'] ?? null, 'grows' => $given['grows'] ?? null, 'divided_by' => $given['divided_by'] ?? null, 'measure' => $given['measure'] ?? null,
            'shares' => isset($given['shares']) ? array_map(strval(...), array_column($given['shares'], 'weight', 'project')) : null, 'from_day' => $given['from_day'], 'why' => $given['why']];
    }
}
