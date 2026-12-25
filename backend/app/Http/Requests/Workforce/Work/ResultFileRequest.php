<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Work;

use App\Domain\Reporting\Definition\ReportDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ResultFileRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
            // One table with its own columns, by the `id` it has in the result. Without it the whole result.
            'table' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }
}
