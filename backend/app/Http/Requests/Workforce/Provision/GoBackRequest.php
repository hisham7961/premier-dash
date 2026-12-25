<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** Back to an earlier version, by somebody who has seen the last one. */
final class GoBackRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
