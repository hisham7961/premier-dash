<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Workforce\Costs\OfficeLedger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One month of costs as a file: the month and the way it is told apart are those of the page. */
final class CostFileRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
            'month' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'by' => ['sometimes', 'nullable', Rule::in(array_keys(OfficeLedger::BY))],
        ];
    }
}
