<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarView;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What falls on which day, read off the records that say so. */
final class LegalCalendarController extends Controller
{
    use ReachesWhatIsNamed;

    /** Long enough for a year's renewals, short enough to answer at once. */
    private const LONGEST_DAYS = 366;

    private const USUAL_DAYS = 90;

    public function index(Request $request, LegalCalendar $calendar, CalendarView $view): JsonResponse
    {
        $asked = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'entity' => ['sometimes', 'nullable', 'integer'],
            'company' => ['sometimes', 'nullable', 'integer'],
            'kinds' => ['sometimes', 'array'],
            'kinds.*' => ['string', Rule::in($calendar->kinds())],
            'with_settled' => ['sometimes', 'boolean'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $from = isset($asked['from']) ? CarbonImmutable::parse($asked['from']) : CarbonImmutable::parse(BusinessTime::today()->toDateString());
        $to = isset($asked['to']) ? CarbonImmutable::parse($asked['to']) : $from->addDays(self::USUAL_DAYS);

        if ($to->lt($from) || $from->diffInDays($to) > self::LONGEST_DAYS) {
            return response()->json([
                'message' => __('monitoring.calendar_span'),
                'errors' => ['to' => [__('monitoring.calendar_span')]],
            ], 422);
        }

        $entityId = isset($asked['entity']) ? (int) $asked['entity'] : null;
        $company = isset($asked['company']) ? (int) $asked['company'] : null;

        if ($refusal = $this->outOfReach($entityId, $company)) {
            return $refusal;
        }

        return response()->json($view->answer(
            $from,
            $to,
            $entityId === null ? null : LegalEntity::query()->find($entityId),
            $company,
            isset($asked['kinds']) && $asked['kinds'] !== [] ? array_values($asked['kinds']) : null,
            $request->boolean('with_settled'),
            $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null,
        ));
    }
}
