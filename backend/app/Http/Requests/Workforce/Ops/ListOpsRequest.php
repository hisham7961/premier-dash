<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use Illuminate\Foundation\Http\FormRequest;

/** One page of a list. */
final class ListOpsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'state' => ['nullable', 'string', 'max:20', 'regex:/^[a-z_]+$/D'],
            'days' => ['nullable', 'integer', 'min:1', 'max:14'],
        ];
    }
}
