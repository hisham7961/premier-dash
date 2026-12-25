<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use Illuminate\Foundation\Http\FormRequest;

final class ReadTrailRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['nullable', 'string', 'max:80'],
            'person' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
