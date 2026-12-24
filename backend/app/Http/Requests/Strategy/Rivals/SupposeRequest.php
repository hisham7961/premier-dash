<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use Illuminate\Foundation\Http\FormRequest;

final class SupposeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'suppose' => ['sometimes', 'array', 'min:1', 'max:6'],
            'suppose.*' => ['array:volume,price'],
            // Percent, by which our own sales or our own price would move. Suppositions, and nothing is set.
            'suppose.*.volume' => ['required', 'integer', 'min:-100', 'max:200'],
            'suppose.*.price' => ['sometimes', 'integer', 'min:-90', 'max:200'],
        ];
    }
}
