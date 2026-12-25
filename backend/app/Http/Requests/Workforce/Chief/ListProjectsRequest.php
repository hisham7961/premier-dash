<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Chief;

use App\Models\WorkforceProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which projects of an office are looked at. */
final class ListProjectsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in(['open', 'over', ...WorkforceProject::STATES])],
            'who' => ['sometimes', Rule::in(['me'])],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
