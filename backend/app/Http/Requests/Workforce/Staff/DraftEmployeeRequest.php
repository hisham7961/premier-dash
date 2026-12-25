<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use App\Domain\Workforce\Staff\StaffPlaces;
use App\Models\WorkforceEmployee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An employee out of a role, out of nothing, or a shared one taken into this office. The desk checks the terms. */
final class DraftEmployeeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'max:64'],
            'kind' => ['nullable', Rule::in(WorkforceEmployee::KINDS)],
            'shared_employee_id' => ['nullable', 'integer', 'min:1'],
            // A template of the office or another employee of it. Which of the four it begins from is said once.
            'template_id' => ['nullable', 'integer', 'min:1'],
            'copy_of_deployment_id' => ['nullable', 'integer', 'min:1'],
            // The proposal it answers, by its key.
            'proposal' => ['nullable', 'string', 'max:120'],
            'for_user_id' => ['nullable', 'integer', 'min:1'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'about_ar' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'look' => ['sometimes', 'nullable', 'array:cast,cloth,accent'],
            'look.*' => ['string', 'max:24'],
            'place' => ['sometimes', 'array:'.implode(',', StaffPlaces::KEYS)],
            'place.*_id' => ['nullable', 'integer', 'min:1'],
            'place.from_on' => ['nullable', 'date_format:Y-m-d'],
            'place.until_on' => ['nullable', 'date_format:Y-m-d'],
            'terms' => ['sometimes', 'array', 'max:30'],
        ];
    }
}
