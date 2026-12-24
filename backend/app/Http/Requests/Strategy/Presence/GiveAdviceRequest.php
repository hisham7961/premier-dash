<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use Illuminate\Foundation\Http\FormRequest;

final class GiveAdviceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'until' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
