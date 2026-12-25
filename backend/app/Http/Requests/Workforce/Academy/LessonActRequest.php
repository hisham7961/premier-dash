<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Models\WorkforceLesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody does with a lesson: look at it, hand it on, end it, or offer it to every office. */
final class LessonActRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'act' => ['required', 'string', 'in:review,propose,end,offer_to_all'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'cause' => ['nullable', 'required_if:act,review', 'string', Rule::in(WorkforceLesson::CAUSES)],
            'cause_note' => ['nullable', 'string', 'max:1000'],
            'better' => ['nullable', 'required_if:act,review', 'string', 'max:4000'],
            'note' => ['nullable', 'required_if:act,end', 'string', 'max:1000'],
            'title_en' => ['nullable', 'required_if:act,offer_to_all', 'string', 'max:200'],
            'title_ar' => ['nullable', 'required_if:act,offer_to_all', 'string', 'max:200'],
            'text_en' => ['nullable', 'required_if:act,offer_to_all', 'string', 'max:4000'],
            'text_ar' => ['nullable', 'required_if:act,offer_to_all', 'string', 'max:4000'],
        ];
    }
}
