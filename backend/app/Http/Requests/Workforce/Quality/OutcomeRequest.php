<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What came of a piece of work, in the words of the person who followed it. */
final class OutcomeRequest extends FormRequest
{
    use IsAboutARecord;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'verdict' => ['required', Rule::in(WorkforceReview::VERDICTS[WorkforceReview::OUTCOME])],
            'note' => ['required', 'string', 'max:4000'],
        ];
    }

    protected function record(): array
    {
        return [WorkforceOrder::class, 'order'];
    }
}
