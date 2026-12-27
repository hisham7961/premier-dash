<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Marketing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What was counted in each group, and what it does not show. */
final class ReadExperimentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'groups' => ['required', 'array', 'list', 'min:1', 'max:2'], 'groups.*' => ['required', 'array:key,name,people,results'], 'groups.*.key' => ['required', 'distinct', Rule::in(['shown', 'left_out'])], 'groups.*.name' => ['required', 'string', 'max:120'],
            'groups.*.people' => ['required', 'integer', 'between:0,1000000000'], 'groups.*.results' => ['required', 'integer', 'between:0,1000000000'],
            'conclusion' => ['nullable', 'string', 'max:2000'], 'limits' => ['required', 'string', 'max:2000'], 'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return list<array{key: string, name: string, people: int, results: int}> */
    public function groups(): array
    {
        return array_map(static fn (array $one): array => ['key' => $one['key'], 'name' => $one['name'], 'people' => (int) $one['people'], 'results' => (int) $one['results']], $this->validated('groups'));
    }
}
