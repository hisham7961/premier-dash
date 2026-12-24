<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Calendar\CalendarView;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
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

    public function index(Request $request, LegalCalendar $calendar, CalendarView $view, EngagementInForce $engagements): JsonResponse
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

        $entityId = isset($asked['entity']) ? (int) $asked['entity'] : null;
        $entity = $entityId === null ? null : LegalEntity::query()->find($entityId);
        // Several entities can be on different days, and one answer over all of them starts on the business's.
        $today = $entity === null ? BusinessTime::today() : (new EntityClock)->today($entity);
        $from = CarbonImmutable::parse($asked['from'] ?? $today->toDateString());
        $to = isset($asked['to']) ? CarbonImmutable::parse($asked['to']) : $from->addDays(self::USUAL_DAYS);

        if ($to->lt($from) || $from->diffInDays($to) > self::LONGEST_DAYS) {
            return response()->json([
                'message' => __('monitoring.calendar_span'),
                'errors' => ['to' => [__('monitoring.calendar_span')]],
            ], 422);
        }

        $company = isset($asked['company']) ? (int) $asked['company'] : null;

        if ($refusal = $this->outOfReach($entityId, $company)) {
            return $refusal;
        }

        $kinds = isset($asked['kinds']) && $asked['kinds'] !== [] ? array_values($asked['kinds']) : null;
        $theirs = $this->openTo($request->user(), $engagements);

        $answer = $view->answer(
            $from,
            $to,
            $entity,
            $company,
            $theirs === null ? $kinds : array_values(array_intersect($kinds ?? $theirs, $theirs)),
            $request->boolean('with_settled'),
            $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null,
            RegistrationDisclosure::visibleTo($request->user()),
            $request->user()->hasPermission(Permissions::LEGAL_VIEW_ADVERSE_EVENTS),
            WorkIsAbout::to($request->user()),
        );

        if ($theirs !== null) {
            $answer['meta']['kinds'] = Worded::all('calendar_kind', $theirs);
        }

        return response()->json($answer);
    }

    /**
     * The kinds of day somebody from outside is given. Which days of them is for the records themselves to
     * say: one that was not assigned to them has none.
     *
     * @return list<string>|null null for whoever works here
     */
    private function openTo(User $reader, EngagementInForce $engagements): ?array
    {
        return $reader->isFromOutside()
            ? app(AdviserAssignments::class)->daysFor($reader, $engagements->current($reader)?->areas ?? [])
            : null;
    }
}
