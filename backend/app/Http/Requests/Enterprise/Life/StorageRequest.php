<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** Whether reports may be fetched from a storage, with the name that was shown. Who may say so is on the route. */
final class StorageRequest extends FormRequest
{
    /** One that another account met is not there, whatever else is typed. */
    public function authorize(): bool
    {
        abort_unless((int) $this->route('storage')->connect_account_id === (int) $this->route('account')->id, 404);

        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['approve' => ['required', 'boolean'], 'host' => ['required', 'string', 'max:253']];
    }
}
