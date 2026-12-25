<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Board;

use App\Domain\Workforce\Orders\OrderDraft;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Work somebody gives. What it says is checked here for its shape, and by `DraftRules` for whether it can be. */
final class GiveOrderRequest extends FormRequest
{
    private const SOMEBODY = 'regex:/^[du][1-9][0-9]{0,14}$/D';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required_without:task', 'nullable', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'max:2000'],
            'detail' => ['nullable', 'string', 'max:5000'],
            'to' => ['nullable', self::SOMEBODY],
            'department' => ['nullable', 'integer', 'min:1'],
            // The rest of the kinds come from a clock, an event, a review or an employee, and from nobody's hand.
            'kind' => ['sometimes', Rule::in(['direct', 'collaborative', 'review', 'follow_up'])],
            'task' => ['nullable', 'integer', 'min:1'],
            'parent' => ['nullable', 'integer', 'min:1'],
            'project' => ['nullable', 'integer', 'min:1'],
            'responsible' => ['nullable', 'integer', 'min:1'],
            'reviewer' => ['nullable', self::SOMEBODY],
            'skill' => ['nullable', 'string', 'max:80'],
            'playbook' => ['nullable', 'string', 'max:80'],
            ...self::aim(),
            'expects.result' => ['required', 'string', 'max:1000'],
            'limits' => ['sometimes', 'array', 'max:20'],
            'after' => ['sometimes', 'list', 'max:20'],
            'after.*' => ['integer', 'min:1', 'distinct'],
            'results_of' => ['sometimes', 'list', 'max:20'],
            'results_of.*' => ['integer', 'min:1', 'distinct'],
            'priority' => ['sometimes', Rule::in(WorkforceOrder::PRIORITIES)],
            'risk' => ['sometimes', Rule::in(WorkforceOrder::RISKS)],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'expected_outcome' => ['nullable', 'string', 'max:1000'],
            'look_on' => ['nullable', 'date_format:Y-m-d'],
            'needs_permissions' => ['sometimes', 'list', 'max:10'],
            'needs_permissions.*' => ['string', 'max:80', 'distinct'],
            'key' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.:-]+$/D'],
            'begins' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, list<mixed>> what it is worked on with, the same when it is given and when that changes */
    public static function aim(): array
    {
        return [
            'input' => ['sometimes', 'array:'.implode(',', OrderDraft::INPUT)],
            'input.question' => ['nullable', 'string', 'max:4000'],
            'input.instructions' => ['nullable', 'string', 'max:8000'],
            'input.period' => ['nullable', 'array:from,to'],
            'input.period.*' => ['nullable', 'date_format:Y-m-d'],
            'input.companies' => ['sometimes', 'list', 'max:50'],
            'input.companies.*' => ['integer', 'min:1', 'distinct'],
            'input.activity' => ['nullable', 'string', 'max:80'],
            'input.records' => ['sometimes', 'list', 'max:50'],
            'input.records.*' => ['array:type,id'],
            'input.choices' => ['sometimes', 'list', 'max:20'],
            'input.choices.*' => ['string', 'max:300'],
            'input.method' => ['nullable', 'string', 'max:80'],
            'input.skill' => ['sometimes', 'array', 'max:40'],
            'expects' => ['sometimes', 'array:'.implode(',', OrderDraft::EXPECTS)],
            'expects.result' => ['string', 'max:1000'],
            'expects.form' => ['sometimes', Rule::in(OrderDraft::FORMS)],
            'expects.parts' => ['sometimes', 'list', 'max:20'],
            'expects.parts.*' => ['string', 'max:300'],
            'expects.evidence' => ['sometimes', 'string', 'max:300'],
            // Whether a model puts the finished result into words as well. Said by whoever gives the work, and by nobody else.
            'expects.words' => ['sometimes', 'boolean'],
            'expects.language' => ['sometimes', Rule::in(['ar', 'en', 'both'])],
            'sources' => ['sometimes', 'list', 'max:50'],
            'sources.*' => ['array:type,id,version'],
            'sources.*.type' => ['required', 'string', 'max:60'],
            'sources.*.id' => ['required'],
        ];
    }
}
