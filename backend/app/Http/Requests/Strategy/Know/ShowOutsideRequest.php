<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** Whether something may be named in a search anybody can see. */
final class ShowOutsideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'is_public' => ['required', 'boolean'],
        ];
    }
}
