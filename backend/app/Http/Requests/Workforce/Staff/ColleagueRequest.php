<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use App\Models\WorkforcePerson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A person of the platform as a colleague of an office. What is not named stays. */
final class ColleagueRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // The number of the colleague as they were read.
            'lock_version' => [$this->isMethod('put') ? 'required' : 'exclude', 'integer', 'min:1'],
            'user_id' => [$this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'part' => ['sometimes', Rule::in(WorkforcePerson::PARTS)],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'manager_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'from_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'until_on' => [$this->isMethod('post') ? 'sometimes' : 'prohibited', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
