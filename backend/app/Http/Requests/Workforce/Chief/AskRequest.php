<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Chief;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody wants in their own words, and what they say beside it. What it means is said by the planner. */
final class AskRequest extends FormRequest
{
    private const EMPLOYEE = 'regex:/^d[1-9][0-9]{0,14}$/D';

    private const PERSON = 'regex:/^u[1-9][0-9]{0,14}$/D';

    private const STEP = 'regex:/^[a-z][a-z0-9_]{0,59}$/D';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['request' => ['required', 'string', 'min:3', 'max:2000'], ...self::known()] + ($this->routeIs('*.ask') ? [] : [
            'title' => ['nullable', 'string', 'max:200'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:yesterday'],
            'look_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:yesterday'],
            'expected_outcome' => ['nullable', 'string', 'max:1000'],
            'responsible' => ['nullable', self::PERSON],
            'priority' => ['sometimes', Rule::in(WorkforceOrder::PRIORITIES)],
            // It begins at once where every step is routine and the Chief of Staff may begin plans.
            'begins' => ['sometimes', 'boolean'],
        ]);
    }

    /** @return array<string, list<mixed>> what is said beside a request, the same when it is asked and when its plan changes */
    public static function known(): array
    {
        return [
            'known' => ['sometimes', 'array:'.implode(',', ProjectDesk::KNOWN)],
            'known.playbook' => ['nullable', 'string', 'max:80'],
            'known.subject' => ['nullable', 'string', 'min:3', 'max:160'],
            'known.country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'known.countries' => ['sometimes', 'list', 'max:4'],
            'known.countries.*' => ['string', 'regex:/^[A-Z]{2}$/D', 'distinct'],
            'known.document' => ['nullable', 'integer', 'min:1'],
            'known.company' => ['nullable', 'integer', 'min:1'],
            'known.period' => ['nullable', 'array:range,from,to'],
            'known.period.range' => ['nullable', Rule::in(DateRange::presets()), 'prohibits:known.period.from,known.period.to'],
            'known.period.from' => ['nullable', 'date_format:Y-m-d', 'required_with:known.period.to'],
            'known.period.to' => ['nullable', 'date_format:Y-m-d', 'required_with:known.period.from', 'after_or_equal:known.period.from'],
            'known.chief' => ['nullable', self::EMPLOYEE],
            'known.reviewer' => ['nullable', self::PERSON],
            'known.take_instead' => ['sometimes', 'boolean'],
            'known.model' => ['sometimes', 'boolean'],
            // What a model read out of the same words before, as `understood.known` gave it.
            'known.proposed' => ['sometimes', 'array:by,playbook,methods,subject,country,countries'],
            'known.proposed.by' => ['required_with:known.proposed', 'string', 'max:160'],
            'known.proposed.playbook' => ['nullable', 'string', 'max:80'],
            'known.proposed.methods' => ['sometimes', 'list', 'max:4'],
            'known.proposed.methods.*' => ['string', 'max:80', 'distinct'],
            'known.proposed.subject' => ['nullable', 'string', 'min:3', 'max:160'],
            'known.proposed.country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'known.proposed.countries' => ['sometimes', 'list', 'max:4'],
            'known.proposed.countries.*' => ['string', 'regex:/^[A-Z]{2}$/D', 'distinct'],
            'known.who' => ['sometimes', 'array', 'max:20'],
            'known.who.*' => ['string', self::EMPLOYEE],
            'known.without' => ['sometimes', 'list', 'max:20'],
            'known.without.*' => ['string', self::STEP, 'distinct'],
            // What a kind of work asks for one step, by its fields. The skill holds it to its own form.
            'known.fields' => ['sometimes', 'array', 'max:20'],
            'known.fields.*' => ['array', 'max:20'],
            'known.add' => ['sometimes', 'list', 'max:12'],
            'known.add.*' => ['array:key,title,method,role,after,risk,may_be_missing,with'],
            'known.add.*.key' => ['required', 'string', self::STEP],
            'known.add.*.title' => ['nullable', 'string', 'max:200'],
            'known.add.*.method' => ['required', 'string', 'max:80'],
            'known.add.*.role' => ['nullable', 'string', 'max:80'],
            'known.add.*.after' => ['sometimes', 'list', 'max:12'],
            'known.add.*.after.*' => ['string', self::STEP],
            'known.add.*.risk' => ['sometimes', Rule::in(WorkforceOrder::RISKS)],
            'known.add.*.may_be_missing' => ['sometimes', 'boolean'],
            'known.add.*.with' => ['sometimes', 'array', 'max:20'],
        ];
    }

    /** @return array<string, mixed> what was said, without what was left empty */
    public function said(): array
    {
        return array_filter($this->validated('known') ?? [], static fn (mixed $one): bool => $one !== null);
    }
}
