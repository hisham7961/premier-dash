<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use App\Models\WorkforceReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Narrows the list of reviews. */
final class ReviewsRequest extends FormRequest
{
    public const MOST_ROWS = 50;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in([WorkforceReview::WAITING, WorkforceReview::GIVEN, WorkforceReview::WITHDRAWN])],
            'kind' => ['sometimes', Rule::in(array_keys(WorkforceReview::VERDICTS))],
            'verdict' => ['sometimes', Rule::in(array_values(array_unique(array_merge(...array_values(WorkforceReview::VERDICTS)))))],
            'reviewer' => ['sometimes', 'regex:/^(me|[du][1-9][0-9]{0,14})$/D'],
            'made_by' => ['sometimes', 'regex:/^d[1-9][0-9]{0,14}$/D'],
            'order' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MOST_ROWS],
        ];
    }
}
