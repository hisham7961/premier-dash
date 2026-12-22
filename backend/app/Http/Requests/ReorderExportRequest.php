<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Reporting\Definition\ReportDefinition;
use Illuminate\Validation\Rule;

/**
 * The reorder list as a file.
 *
 * Everything about which products and which risks is inherited from {@see ReorderRequest}, so a file
 * is the question the screen asked and not a second specification of it. Only the format is new.
 */
final class ReorderExportRequest extends ReorderRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
        ];
    }

    public function fileFormat(): string
    {
        return (string) $this->input('format');
    }
}
