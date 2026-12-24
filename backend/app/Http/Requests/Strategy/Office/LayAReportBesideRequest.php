<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use Illuminate\Foundation\Http\FormRequest;

final class LayAReportBesideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'export_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
