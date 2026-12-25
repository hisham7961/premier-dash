<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** The number of another version of the same employee. Without one it is the version in force, or else the one before. */
final class CompareVersionsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'with' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
