<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\People;

use Illuminate\Foundation\Http\FormRequest;

final class HandOverRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'to' => ['nullable', 'regex:/^[du][1-9][0-9]{0,14}$/D'],
            // Who answers from now on for what a colleague answered for.
            'answers' => ['nullable', 'integer', 'min:1'],
            // Who reviews from now on what somebody was to review. Left out, it is whoever answers or has the rest.
            'reviews' => ['nullable', 'regex:/^[du][1-9][0-9]{0,14}$/D'],
            // Only these of what it has in hand. Left out, it is all of it.
            'orders' => ['nullable', 'array', 'min:1', 'max:200'],
            'orders.*' => ['integer', 'min:1', 'distinct'],
            'done' => ['required', 'string', 'max:4000'],
            'open' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
