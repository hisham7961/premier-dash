<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use Illuminate\Foundation\Http\FormRequest;

/** A piece of work of the plan in force, given to somebody or left for whoever takes it. */
final class GivePlanTaskRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'initiative' => ['required', 'string', 'max:40'],
            'detail' => ['nullable', 'string', 'max:2000'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
            'for' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
