<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Models\WorkforceFeedback;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody says of a result. */
final class GiveFeedbackRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'verdict' => ['required', 'string', Rule::in(WorkforceFeedback::VERDICTS)],
            'reason' => ['nullable', 'string', 'max:2000'],
            'right_answer' => ['nullable', 'string', 'max:4000'],
            'deliverable' => ['nullable', 'integer', 'min:1'],
            'step' => ['nullable', 'string', 'max:64'],
        ];
    }
}
