<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** A proposal is put aside with a reason, by its key. */
final class PutAsideRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:120'],
            'because' => ['required', 'string', 'max:1000'],
        ];
    }
}
