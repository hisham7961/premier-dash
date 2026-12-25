<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use App\Domain\Workforce\Quality\Issues;
use App\Domain\Workforce\Quality\Severity;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a person says about a result they have read. `seen` and `digest` are the ones they read. */
final class GiveReviewRequest extends FormRequest
{
    use IsAboutARecord;

    public const MOST_FINDINGS = 20;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'verdict' => ['required', Rule::in(array_values(array_unique(array_merge(...array_values(WorkforceReview::VERDICTS)))))],
            'seen' => ['required', 'integer', 'min:0'],
            'digest' => ['required', 'string', 'size:64'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:200'],
            'findings' => ['sometimes', 'array', 'list', 'max:'.self::MOST_FINDINGS],
            'findings.*' => ['array:issue,severity,said,task'],
            'findings.*.issue' => ['required', Rule::in(Issues::ALL)],
            'findings.*.severity' => ['required', Rule::enum(Severity::class)],
            'findings.*.said' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'findings.*.task' => ['sometimes', 'boolean'],
        ];
    }

    protected function record(): array
    {
        return [WorkforceReview::class, 'review'];
    }
}
