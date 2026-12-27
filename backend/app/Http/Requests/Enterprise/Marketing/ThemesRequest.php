<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Marketing;

use Illuminate\Foundation\Http\FormRequest;

/** One theme for some creatives of an account. Without a word they have none again. */
final class ThemesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['source' => ['required', 'integer', 'min:1'], 'creatives' => ['required', 'array', 'list', 'min:1', 'max:100'], 'creatives.*' => ['required', 'string', 'max:190', 'distinct'], 'theme' => ['present', 'nullable', 'string', 'max:60']];
    }
}
