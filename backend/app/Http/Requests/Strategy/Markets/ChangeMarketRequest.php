<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use Illuminate\Foundation\Http\FormRequest;

/** What is said of a market itself. Which place it is, is never changed: that would be another market. */
final class ChangeMarketRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name_ar' => ['nullable', 'string', 'max:200'],
            ...NameMarketRequest::same(),
        ];
    }
}
