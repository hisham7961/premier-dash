<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Group\Performance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The days several companies are looked at over: the same for all of them, and twelve whole months unless somebody says others. */
final class GroupDaysRequest extends FormRequest
{
    private const LONGEST = 1100;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'required_with:to', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['sometimes', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.($this->date('from', 'Y-m-d')?->addDays(self::LONGEST)->toDateString() ?? '2100-01-01')],
            'figure' => ['sometimes', Rule::in(Performance::AHEAD)],
            'months' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ];
    }

    /** @param  string  $lastDayOver  the last day that is over for every one of the companies */
    public function days(string $lastDayOver): DateRange
    {
        if ($this->validated('from') !== null) {
            return DateRange::of($this->validated('from'), $this->validated('to'));
        }

        $end = CarbonImmutable::parse($lastDayOver)->addDay()->startOfMonth()->subDay();

        return DateRange::of($end->startOfMonth()->subMonthsNoOverflow(11), $end);
    }
}
