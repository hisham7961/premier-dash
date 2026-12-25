<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use Illuminate\Foundation\Http\FormRequest;

/** What a provider charged for one call after all, in the dollars it charges in, and where that can be found again. */
final class RecordBillRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['amount' => ['required', 'string', 'regex:/^\d{1,6}(\.\d{1,6})?$/'], 'receipt' => ['required', 'string', 'min:2', 'max:160']];
    }
}
