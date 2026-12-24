<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** A catalogue, a product sheet or a guide to a brand. */
final class BringPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:51200'],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
