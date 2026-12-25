<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** A draft, from the version that holds or from an earlier one. */
final class BeginDraftRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ];
    }
}
