<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Models\InsightDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An owner's decision about one finding - V3 §39's dismiss, save and follow-up.
 *
 * Every part of the finding's identity is validated rather than taken on trust, because the client
 * sends the identity and the server stores it. Three checks matter:
 *
 * - **the kind against the registered detectors**, so a decision cannot be filed against a finding
 *   nothing produces. Without it the table fills with keys no screen will ever match, and a
 *   dismissal that matches nothing looks exactly like a dismissal that did not save;
 * - **the companies against the resolved scope**, so a reader cannot file a decision naming a
 *   company they were not shown. It changes nothing they can see either way, which is precisely
 *   why it would be the sort of check nobody adds until a stored company id turns up in a log;
 * - **the period as plain dates**, because it is part of the fingerprint and a loose format would
 *   make two spellings of one day two different findings.
 */
final class InsightDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(app(InsightEngine::class)->keys())],
            'subject' => ['sometimes', 'nullable', 'string', 'max:190'],
            'state' => ['required', Rule::in(InsightDecision::STATES)],

            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],

            'companies' => ['required', 'array', 'min:1'],
            'companies.*' => ['integer', Rule::in(app(CompanyContext::class)->ids())],

            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            // Only meaningful on a follow-up, and `DecisionBook::record` drops it otherwise rather
            // than refusing the request: a client that sends a date with a dismissal has made a
            // harmless mistake, and the stored row is what has to be right.
            'follow_up_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'kind.in' => 'That is not a check this platform runs, so there is no finding to decide about.',
            'companies.*.in' => 'That company is not in the scope this answer was computed for.',
        ];
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('companies')));
    }

    /** @return array{start: string, end: string} */
    public function period(): array
    {
        return [
            'start' => (string) $this->validated('period_start'),
            'end' => (string) $this->validated('period_end'),
        ];
    }
}
