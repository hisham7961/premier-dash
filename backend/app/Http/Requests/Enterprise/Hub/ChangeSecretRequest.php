<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeSecretRequest extends FormRequest
{
    /** @var list<string> never given back with an answer or a fault */
    protected $dontFlash = ['secret'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'secret' => ['nullable', 'string', 'max:500'],
            // The one before ends at once instead of holding on for the messages under way.
            'is_known_to_others' => ['required', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
