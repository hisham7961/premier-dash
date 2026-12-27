<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** Which page to ask for. Nothing said, and it is one that costs nothing. */
final class TryRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'source_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'dataset' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
