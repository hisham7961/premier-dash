<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** Terms of a version, over those it begins with. The desk checks every word of them. */
final class WriteTermsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'terms' => ['present', 'array', 'max:30'],
        ];
    }
}
