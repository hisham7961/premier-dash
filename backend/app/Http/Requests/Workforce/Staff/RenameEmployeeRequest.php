<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** What an employee is called and looks like. What is not named stays. */
final class RenameEmployeeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'about_ar' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'look' => ['sometimes', 'nullable', 'array:cast,cloth,accent'],
            'look.*' => ['string', 'max:24'],
        ];
    }
}
