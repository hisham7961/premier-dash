<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Officer;

use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Terms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the officer of a company is to be allowed. Every duty and every limit is named, so that nothing holds unsaid. */
final class ProposeMandateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $duties = [];
        $limits = [];

        foreach (Duties::ALL as $duty) {
            $duties['duties.'.$duty] = ['required', 'string', Rule::in(Terms::MODES)];
        }

        foreach (Terms::LIMITS as $limit => [$least, $most]) {
            $limits['limits.'.$limit] = ['required', 'integer', 'between:'.$least.','.$most];
        }

        return [
            'duties' => ['required', 'array:'.implode(',', Duties::ALL)], ...$duties,
            'limits' => ['required', 'array:'.implode(',', array_keys(Terms::LIMITS))], ...$limits,
            'quiet' => ['present', 'nullable', 'array:from,to'],
            'quiet.from' => ['required_with:quiet', 'date_format:H:i'],
            'quiet.to' => ['required_with:quiet', 'date_format:H:i', 'different:quiet.from'],
            'hears' => ['present', 'array', 'max:20'],
            'hears.*' => ['integer', 'distinct'],
            'responsible_id' => ['required', 'integer'],
            'until' => ['nullable', 'date_format:Y-m-d'],
            'because' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return array{duties: array<string, string>, limits: array<string, int>, quiet: array{from: string, to: string}|null, hears: list<int>} */
    public function terms(): array
    {
        return ['duties' => $this->validated('duties'), 'limits' => $this->validated('limits'), 'quiet' => $this->validated('quiet'), 'hears' => $this->validated('hears')];
    }
}
