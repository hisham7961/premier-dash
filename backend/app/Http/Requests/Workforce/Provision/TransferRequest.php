<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** An employee ends here and begins in the office of another company. */
final class TransferRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'office_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'successor_deployment_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
