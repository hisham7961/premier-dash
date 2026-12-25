<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use Illuminate\Foundation\Http\FormRequest;

final class SayWhyRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'why' => ['required', 'string', 'max:1000'],
        ];
    }
}
