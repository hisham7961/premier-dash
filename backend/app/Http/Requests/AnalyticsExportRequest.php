<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Reporting\Definition\ReportDefinition;
use Illuminate\Validation\Rule;

/**
 * The question a screen is asking, plus what file to turn the answer into.
 *
 * Everything about the question itself is inherited, deliberately: an export that revalidated
 * its metrics and dimensions through a second set of rules is an export that can disagree with
 * the screen it came from.
 */
final class AnalyticsExportRequest extends AnalyticsQueryRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
            // The page in front of the reader, or every group behind it. Default is the page,
            // because that is the view they are looking at and asked for.
            'scope' => ['sometimes', Rule::in(['page', 'all'])],
        ];
    }

    public function wholeSet(): bool
    {
        return $this->input('scope') === 'all';
    }

    public function fileFormat(): string
    {
        return (string) $this->input('format');
    }
}
