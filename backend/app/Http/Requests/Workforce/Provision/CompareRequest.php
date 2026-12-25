<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** Two versions of the house. */
final class CompareRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'to' => ['required', 'integer', 'min:1', 'max:2147483647', 'different:from'],
        ];
    }
}
