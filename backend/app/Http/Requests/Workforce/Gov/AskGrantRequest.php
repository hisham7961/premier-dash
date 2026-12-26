<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use Illuminate\Foundation\Http\FormRequest;

final class AskGrantRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array', 'min:1', 'max:20'],
            'permissions.*' => ['string', 'max:80'],
            'acts' => ['nullable', 'array', 'max:30'],
            'acts.*' => ['string', 'max:32'],
            'fields' => ['nullable', 'array', 'max:10'],
            'fields.*' => ['string', 'max:16'],
            'purpose' => ['required', 'string', 'max:300'],
            'because' => ['required', 'string', 'max:1000'],
            'days' => ['required', 'integer', 'min:1', 'max:366'],
            'order' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
