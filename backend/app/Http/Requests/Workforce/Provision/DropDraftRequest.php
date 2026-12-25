<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** The draft is dropped as it was seen. */
final class DropDraftRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
