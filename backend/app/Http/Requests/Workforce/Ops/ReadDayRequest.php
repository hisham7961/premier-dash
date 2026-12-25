<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use Illuminate\Foundation\Http\FormRequest;

/** Which day, on the clock of the office. */
final class ReadDayRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
