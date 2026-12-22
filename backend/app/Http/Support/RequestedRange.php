<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Analytics\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * One definition of "this month" for the record lists as well as the figures.
 *
 * The analytics endpoints take a preset by name and resolve it with `DateRange`, in the
 * business timezone, on the server. The record lists took only explicit `from` and `to`, so
 * every client had to work the preset out for itself — and the phone did, from the handset's
 * clock, in `AppFilters.window()` (ARC-05). That is a second definition of a calendar month
 * living on a device the business does not control, and a list opened from a figure could
 * hold a different set of days from the figure.
 *
 * Both are still accepted, because explicit dates are the honest shape for a URL somebody
 * typed and for `custom`. `range` wins where both are sent, and the resolved dates are merged
 * onto the request before validation, so every `$request->filled('from')` downstream keeps
 * reading exactly what it read before.
 */
final class RequestedRange
{
    /**
     * Rules for a list endpoint that accepts either shape.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'range' => ['sometimes', 'string', Rule::in([...DateRange::presets(), 'custom'])],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ];
    }

    /**
     * Resolve `range` into `from` and `to` on the request, if one was sent.
     *
     * Call before validating. `custom` means "use the dates I sent". The figures call those two
     * `start` and `end`, and are answered here in the same words: a file asked for with them would
     * otherwise cover everything there is.
     */
    public static function resolve(Request $request): void
    {
        $preset = (string) $request->string('range');

        if ($preset === 'custom') {
            $request->mergeIfMissing(array_filter(['from' => $request->input('start'), 'to' => $request->input('end')]));
        }

        if ($preset === '' || $preset === 'custom' || ! in_array($preset, DateRange::presets(), true)) {
            return;
        }

        $range = DateRange::preset($preset);

        $request->merge([
            'from' => $range->start->toDateString(),
            'to' => $range->end->toDateString(),
        ]);
    }
}
