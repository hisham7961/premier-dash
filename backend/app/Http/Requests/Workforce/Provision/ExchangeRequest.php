<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** Two who exchange their desks, by their keys in the layout. */
final class ExchangeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'who' => ['required', 'string', 'regex:/^[du][1-9]\d{0,17}$/D'],
            'with' => ['required', 'string', 'regex:/^[du][1-9]\d{0,17}$/D', 'different:who'],
        ];
    }
}
