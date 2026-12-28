<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Keep;

use Illuminate\Foundation\Http\FormRequest;

/** What a version of a plan says. For a new plan also what it is for and who answers for it. */
final class PlanRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isNew = $this->routeIs('*.plans.store');

        return ($isNew ? ['name' => ['required', 'string', 'max:200'], 'essential_id' => ['required', 'integer', 'min:1'], 'owner_id' => ['required', 'integer', 'min:1']] : []) + [
            'lock_version' => [$this->isMethod('PUT') ? 'required' : 'exclude', 'integer', 'min:1'], 'because' => ['required', 'string', 'max:500'], 'says' => ['nullable', 'string', 'max:4000'],
            'steps' => ['required', 'array', 'min:1', 'max:60'], 'steps.*.text' => ['required', 'string', 'max:500'], 'steps.*.who' => ['nullable', 'string', 'max:120'], 'steps.*.within_minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'],
            'papers' => ['sometimes', 'array', 'max:20'], 'papers.*' => ['integer', 'min:1', 'distinct'], 'back_within_minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'], 'loses_at_most_minutes' => ['nullable', 'integer', 'min:0', 'max:5256000'],
        ];
    }

    /** @return array{because: string, says: ?string, steps: list<array{text: string, who: ?string, within_minutes: ?int}>, papers: list<int>, back_within_minutes: ?int, loses_at_most_minutes: ?int} */
    public function said(): array
    {
        $given = $this->validated();
        $number = static fn (string $key): ?int => isset($given[$key]) ? (int) $given[$key] : null;

        return [
            'because' => $given['because'], 'says' => $given['says'] ?? null, 'steps' => array_values(array_map(static fn (array $one): array => ['text' => $one['text'], 'who' => $one['who'] ?? null, 'within_minutes' => isset($one['within_minutes']) ? (int) $one['within_minutes'] : null], $given['steps'])),
            'papers' => array_map(intval(...), array_values($given['papers'] ?? [])), 'back_within_minutes' => $number('back_within_minutes'), 'loses_at_most_minutes' => $number('loses_at_most_minutes'),
        ];
    }
}
