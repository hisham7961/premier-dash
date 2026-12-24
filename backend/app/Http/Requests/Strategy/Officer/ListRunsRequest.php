<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Officer;

use Illuminate\Foundation\Http\FormRequest;

/** Which days of the officer are looked at. */
final class ListRunsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'per_page' => ['nullable', 'integer', 'between:5,50']];
    }
}
