<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** Work for somebody who can find out what is right. */
final class AskToCorrectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:3', 'max:1000'],
            'to' => ['sometimes', 'nullable', 'integer'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
