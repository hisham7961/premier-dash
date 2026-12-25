<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which lines of the ledger, by the month, the state and one thing they were for. */
final class ListCostEntriesRequest extends FormRequest
{
    /** @var list<string> */
    private const NUMBERS = ['department', 'deployment', 'project', 'order', 'run', 'model'];

    /** @var list<string> */
    private const KEYS = ['role', 'provider', 'skill', 'source', 'purpose'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'month' => ['sometimes', 'date_format:Y-m'], 'state' => ['sometimes', Rule::in(['charged', 'estimated', 'held'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'between:1,100'],
            ...array_fill_keys(self::NUMBERS, ['sometimes', 'integer', 'min:1']), ...array_fill_keys(self::KEYS, ['sometimes', 'string', 'max:80']),
        ];
    }

    /** @return array<string, int|string> what the ledger is told apart by, and what it has to be */
    public function narrowedBy(): array
    {
        $by = [];

        foreach (array_intersect_key($this->validated(), array_flip([...self::NUMBERS, ...self::KEYS])) as $what => $value) {
            $by[$what] = in_array($what, self::NUMBERS, true) ? (int) $value : (string) $value;
        }

        return $by;
    }
}
