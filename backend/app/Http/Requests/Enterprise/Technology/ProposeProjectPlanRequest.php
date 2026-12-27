<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Technology;

use App\Domain\Intelligence\Technology\PlannedItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A plan of a project, item by item, with what would show each. */
final class ProposeProjectPlanRequest extends FormRequest
{
    private const int ITEMS = 200;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'project' => ['required', 'integer', 'min:1'], 'name' => ['required', 'string', 'min:3', 'max:160'], 'why' => ['required', 'string', 'min:10', 'max:500'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.self::ITEMS], 'items.*.code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', 'distinct:ignore_case'], 'items.*.title' => ['required', 'string', 'min:3', 'max:240'],
            'items.*.weight' => ['nullable', 'integer', 'between:1,100'], 'items.*.needs' => ['required', 'string', Rule::in(PlannedItem::STEPS)],
            'items.*.shown_by' => ['nullable', 'array', 'list', 'max:20'], 'items.*.shown_by.*' => ['required', 'string', 'max:120', 'regex:/^(change|run|release|feature):\S.*$/'],
        ];
    }

    /** @return array{project: int, name: string, why: string, items: non-empty-list<array{code: string, title: string, weight: int, needs: string, shown_by: list<string>}>} */
    public function said(): array
    {
        $given = $this->validated();

        return ['project' => (int) $given['project'], 'name' => $given['name'], 'why' => $given['why'], 'items' => array_map(static fn (array $one): array => [
            'code' => $one['code'], 'title' => $one['title'], 'weight' => (int) ($one['weight'] ?? 1), 'needs' => $one['needs'], 'shown_by' => array_values(array_unique($one['shown_by'] ?? [])),
        ], $given['items'])];
    }
}
