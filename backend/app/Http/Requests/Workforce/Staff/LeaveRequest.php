<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** Who takes over from somebody who goes. */
final class LeaveRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'successor_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
