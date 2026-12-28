<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** That what a page showed is right, and whether the account is a trial of the provider or a real one. */
final class ConfirmRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'change' => ['required', 'integer', 'min:1'],
            'is_trial' => ['required', 'boolean'],
        ];
    }
}
