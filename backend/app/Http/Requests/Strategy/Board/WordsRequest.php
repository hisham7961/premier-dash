<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Strategy\Board\Voices;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WordsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'voice' => ['sometimes', 'nullable', Rule::in(array_keys(Voices::ANSWERS_FOR))],
            'language' => ['required', Rule::in(['en', 'ar'])],
        ];
    }
}
