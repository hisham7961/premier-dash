<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** The days, by their two ends or as so many until today, the version and the other one a measure is asked for. */
final class PerformanceRequest extends FormRequest
{
    /** Longer than two years nobody asks at once. */
    public const MOST_DAYS = 731;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'from' => ['required_with:until', 'date_format:Y-m-d'],
            'until' => ['required_with:from', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : []), function (string $field, mixed $said, Closure $refuse): void {
                rescue(fn (): bool => CarbonImmutable::parse((string) $this->input('from'))->diffInDays((string) $said) > self::MOST_DAYS && $refuse('validation.max.numeric')->translate(['max' => self::MOST_DAYS]), report: false);
            }],
            'days' => ['prohibits:from,until', 'integer', 'min:7', 'max:'.self::MOST_DAYS],
            'department' => ['sometimes', 'integer', 'min:1'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'with' => ['sometimes', 'regex:/^d[1-9][0-9]{0,14}$/D'],
            'with_version' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
