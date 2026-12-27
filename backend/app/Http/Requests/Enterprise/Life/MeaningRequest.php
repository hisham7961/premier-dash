<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** What a word of a source means here. */
final class MeaningRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['means' => ['required', 'string', 'max:64']];
    }
}
