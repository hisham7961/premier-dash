<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\HolidayLists;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalHoliday;
use App\Models\LegalHolidayYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A jurisdiction's official holidays, year by year, each with where it was read. */
class LegalHolidayController extends Controller
{
    use SaysWhyRefused;

    public function __construct(
        private readonly HolidayLists $lists,
        private readonly ReEvaluation $again,
        private readonly CorrespondenceThread $letters,
    ) {}

    public function index(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $request->validate(['year' => ['sometimes', 'integer', 'between:1990,2100']]);
        $year = (int) $request->integer('year', BusinessTime::today()->year);

        return response()->json($this->answer($jurisdiction, $year));
    }

    public function record(Request $request, Jurisdiction $jurisdiction, int $year): JsonResponse
    {
        $data = $request->validate([
            'is_complete' => ['required', 'boolean'],
            'source_reference' => ['required', 'string', 'max:255'],
            'legal_source_version_id' => ['nullable', 'integer'],
            'days' => ['present', 'array', 'max:120'],
            'days.*.on' => ['required', 'date_format:Y-m-d'],
            'days.*.name' => ['required', 'string', 'max:255'],
            'days.*.name_ar' => ['required', 'string', 'max:255'],
            'days.*.source_reference' => ['nullable', 'string', 'max:255'],
        ]);

        [$list, $problems] = $this->lists->record(
            $jurisdiction,
            $year,
            (bool) $data['is_complete'],
            (string) $data['source_reference'],
            isset($data['legal_source_version_id']) ? (int) $data['legal_source_version_id'] : null,
            array_values($data['days']),
            $request->user(),
        );

        return $list === null ? $this->refused($problems) : $this->recorded($request, $jurisdiction, $year);
    }

    public function weekend(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $data = $request->validate([
            'days' => ['present', 'nullable', 'array', 'max:6'],
            'days.*' => ['integer', 'between:1,7'],
            'source_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $problems = $this->lists->recordWeekend($jurisdiction, $data['days'], $data['source_reference'] ?? null, $request->user());

        return $problems !== []
            ? $this->refused($problems)
            : $this->recorded($request, $jurisdiction->refresh(), BusinessTime::today()->year);
    }

    /** What is on record now, and how many entities have their dates worked out again because of it. */
    private function recorded(Request $request, Jurisdiction $jurisdiction, int $year): JsonResponse
    {
        $answer = $this->answer($jurisdiction, $year);
        $answer['meta']['entities_asked_again'] = $this->again->afterDaysOff($jurisdiction, $request->user());
        $this->letters->daysOffChanged($jurisdiction, $request->user());

        return response()->json($answer);
    }

    /** @return array<string, mixed> */
    private function answer(Jurisdiction $jurisdiction, int $year): array
    {
        $list = LegalHolidayYear::query()->with(['holidays', 'recorder:id,name'])
            ->where('jurisdiction_id', $jurisdiction->id)->where('year', $year)->first();

        return [
            'data' => [
                'jurisdiction' => $jurisdiction->only(['id', 'code', 'level', 'name', 'name_ar']),
                'year' => $year,
                // Null is "nobody recorded this year", which no client may draw as a year without holidays.
                'is_complete' => $list?->is_complete,
                'source_reference' => $list?->source_reference,
                'legal_source_version_id' => $list?->legal_source_version_id,
                'recorded_by' => $list?->recorder?->name,
                'recorded_at' => $list?->updated_at?->toIso8601String(),
                'days' => $list?->holidays->map(static fn (LegalHoliday $day): array => [
                    'on' => $day->observed_on->toDateString(),
                    'name' => $day->name,
                    'name_ar' => $day->name_ar,
                    'source_reference' => $day->source_reference,
                ])->all() ?? [],
                'weekend' => [
                    'days' => $jurisdiction->weekend_days,
                    'source_reference' => $jurisdiction->weekend_reference,
                ],
            ],
            'meta' => [
                'years' => LegalHolidayYear::query()->where('jurisdiction_id', $jurisdiction->id)->orderBy('year')->pluck('year')->all(),
            ],
        ];
    }
}
