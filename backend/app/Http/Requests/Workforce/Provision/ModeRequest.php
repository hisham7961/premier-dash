<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** What is kept by hand from now on, or goes on by itself. */
final class ModeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'scope' => ['required', 'string', 'in:office,floor,room'],
            'id' => ['required_unless:scope,office', 'prohibited_if:scope,office', 'nullable', 'string', 'max:24'],
            'by_hand' => ['required', 'boolean'],
            'seen' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }
}
