<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use Illuminate\Foundation\Http\FormRequest;

/** What the page of a provider sent the person back with. Without a code they said no there. */
final class ConsentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['state' => ['required', 'string', 'max:255'], 'code' => ['nullable', 'string', 'max:4096']];
    }
}
