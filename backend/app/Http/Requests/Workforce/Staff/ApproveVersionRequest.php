<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** The approval of one version: by its digest, so that what is approved is what was read. */
final class ApproveVersionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'digest' => ['required', 'string', 'size:64'],
        ];
    }
}
