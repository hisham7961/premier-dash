<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarView;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What falls on which day, read off the records that say so. */
final class LegalCalendarController extends Controller
{
    /** Long enough for a year's renewals, short enough to answer at once. */
    private const LONGEST_DAYS = 366;

    private const USUAL_DAYS = 90;

    public function index(Request $request, LegalCalendar $calendar, CalendarView $view, CompanyContext $companies): JsonResponse
    {
        $asked = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'entity' => ['sometimes', 'nullable', 'integer'],
            'company' => ['sometimes', 'nullable', 'integer'],
            'kinds' => ['sometimes', 'array'],
            'kinds.*' => ['string', Rule::in($calendar->kinds())],
            'with_settled' => ['sometimes', 'boolean'],
        ]);

        $from = isset($asked['from']) ? CarbonImmutable::parse($asked['from']) : CarbonImmutable::parse(BusinessTime::today()->toDateString());
        $to = isset($asked['to']) ? CarbonImmutable::parse($asked['to']) : $from->addDays(self::USUAL_DAYS);

        if ($to->lt($from) || $from->diffInDays($to) > self::LONGEST_DAYS) {
            return response()->json([
                'message' => __('monitoring.calendar_span'),
                'errors' => ['to' => [__('monitoring.calendar_span')]],
            ], 422);
        }

        $entity = isset($asked['entity']) ? LegalEntity::query()->find((int) $asked['entity']) : null;

        // Somebody else's entity and one that does not exist are the same answer.
        if (isset($asked['entity']) && ! $entity instanceof LegalEntity) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        $company = isset($asked['company']) ? (int) $asked['company'] : null;

        if ($company !== null && ! in_array($company, $companies->ids(), true)) {
            return response()->json(['message' => __('monitoring.company_out_of_reach')], 404);
        }

        return response()->json($view->answer(
            $from,
            $to,
            $entity,
            $company,
            isset($asked['kinds']) && $asked['kinds'] !== [] ? array_values($asked['kinds']) : null,
            $request->boolean('with_settled'),
            $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
        ));
    }
}
