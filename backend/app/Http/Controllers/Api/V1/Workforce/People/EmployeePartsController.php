<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Staff\EmployeeHistory;
use App\Domain\Workforce\Staff\Handover;
use App\Domain\Workforce\Staff\PromotionOfAnEmployee;
use App\Http\Controllers\Api\V1\Workforce\Base\TellsTheStaff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\People\HandOverRequest;
use App\Http\Requests\Workforce\People\PromoteRequest;
use App\Http\Resources\Workforce\OfficerPart;
use App\Http\Resources\Workforce\PeopleAnswer;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Parts of the page of an employee, each asked for by itself, and the acts that touch more than one record. */
final class EmployeePartsController extends Controller
{
    use TellsTheStaff;

    private const EVENTS = 20;

    public function history(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $asked = $request->validate(['before' => ['sometimes', 'integer', 'min:1']]);
        $told = EmployeeHistory::of($deployment, isset($asked['before']) ? (int) $asked['before'] : null, self::EVENTS);

        return response()->json(['data' => array_map(PeopleAnswer::happened(...), $told['rows']), 'meta' => ['more' => $told['more']]]);
    }

    /** Of an officer: what its own center says of it. */
    public function officer(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment, OfficerPart $part): JsonResponse
    {
        $officer = $deployment->employee?->officer;

        return $officer === null ? $this->refused(['this_is_no_officer']) : response()->json(['data' => $part->of($officer, $office, $request->user())]);
    }

    public function promote(PromoteRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment, PromotionOfAnEmployee $promotion, StaffAnswer $answer): JsonResponse
    {
        [, $problems] = $promotion->give($this->asSeen($deployment, (int) $request->validated('lock_version')), $request->to(), $request->validated('reason'), $request->user());

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $answer->whole($deployment->refresh(), $office, $request->user())]);
    }

    /** All open work of an employee goes to somebody else, as before it retires. */
    public function handOver(HandOverRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment, Handover $handover): JsonResponse
    {
        return $this->handed($request, $office, $deployment, $handover);
    }

    /** The same for a colleague, with what they answer for. */
    public function handOverOfPerson(HandOverRequest $request, WorkforceOffice $office, WorkforcePerson $person, Handover $handover): JsonResponse
    {
        return $this->handed($request, $office, $person, $handover);
    }

    private function handed(HandOverRequest $request, WorkforceOffice $office, WorkforceDeployment|WorkforcePerson $from, Handover $handover): JsonResponse
    {
        $asked = $request->validated();
        $to = WhoIsMeant::by($asked['to'] ?? null, $office);
        $answers = OfficesInReach::person($asked['answers'] ?? null, (int) $office->id);
        $reviews = WhoIsMeant::by($asked['reviews'] ?? null, $office);
        $isThemselves = static fn (?Assignee $one): bool => $from instanceof WorkforceDeployment ? $one?->employee?->id === $from->id : $one?->person?->id === $from->user_id;
        $problems = array_keys(array_filter([
            'successor_is_not_here' => (isset($asked['to']) && ($to === null || $isThemselves($to))) || (isset($asked['reviews']) && ($reviews === null || $isThemselves($reviews))),
            'person_is_not_here' => isset($asked['answers']) && ($answers === null || ($from instanceof WorkforcePerson && (int) $answers->id === (int) $from->user_id)),
        ]));

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $told = $handover->of($from, $office, $to, $answers, $reviews, $asked['done'], $asked['open'] ?? null, $request->user(), $asked['orders'] ?? null);
        $lines = array_column(WorkforceOrderView::lines(array_column($told['left'], 'order'), $request->user()), null, 'id');

        return response()->json(['data' => [
            'handed' => $told['handed'],
            'left' => array_map(static fn (array $one): array => ['order' => $lines[(int) $one['order']->id], 'why' => Refusal::sentences($one['problems'], 'workforce_board')], $told['left']),
        ]]);
    }
}
