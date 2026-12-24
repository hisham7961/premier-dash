<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Strategy\Chances\FollowUp;
use App\Models\StrategyOpportunityReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody concludes from how it went. */
final class ReviewOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'kind' => ['required', Rule::in([StrategyOpportunityReview::PROGRESS, StrategyOpportunityReview::OUTCOME])],
            'reasons' => ['required', 'array', 'min:1', 'max:20'],
            'reasons.*' => ['string', 'min:3', 'max:1000'],
            'chosen' => ['required', Rule::in(FollowUp::WAYS)],
            'outcome' => ['sometimes', 'nullable', Rule::in(StrategyOpportunityReview::OUTCOMES)],
            'lesson' => ['sometimes', 'nullable', 'string', 'min:3', 'max:2000'],
            'next_review_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'evidence_ids' => ['sometimes', 'array', 'max:30'],
            'evidence_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
