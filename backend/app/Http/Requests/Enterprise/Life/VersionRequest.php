<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** Going over to another version. `digest` stands for what was shown. */
final class VersionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'digest' => ['required', 'string', 'size:64'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
