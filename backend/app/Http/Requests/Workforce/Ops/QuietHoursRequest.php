<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use Illuminate\Foundation\Http\FormRequest;

/** From when until when nothing begins by itself. Both, or neither. */
final class QuietHoursRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'from' => ['present', 'nullable', 'date_format:H:i', 'required_with:until'],
            'until' => ['present', 'nullable', 'date_format:H:i', 'different:from', 'required_with:from'],
        ];
    }
}
