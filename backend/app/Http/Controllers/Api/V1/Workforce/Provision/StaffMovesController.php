<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Domain\Workforce\Staff\MoveAsked;
use App\Domain\Workforce\Staff\PeopleDesk;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\StaffTransfer;
use App\Http\Controllers\Api\V1\Workforce\Base\TellsTheStaff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\People\PromoteRequest;
use App\Http\Requests\Workforce\Provision\AskMoveRequest;
use App\Http\Requests\Workforce\Provision\EmployeeLookRequest;
use App\Http\Requests\Workforce\Provision\OwnLookRequest;
use App\Http\Requests\Workforce\Provision\TransferRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;

/** What a change of somebody's place would do to their desk and work, the way into another company, and looks. */
final class StaffMovesController extends Controller
{
    use TellsTheStaff;

    public function __construct(private readonly StaffDesk $desk, private readonly StaffAnswer $answer) {}

    /** Nothing is changed by asking. */
    public function asked(AskMoveRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment, MoveAsked $moves): JsonResponse
    {
        $asked = $request->validated();
        $successor = isset($asked['successor_deployment_id']) ? WorkforceDeployment::query()->find($asked['successor_deployment_id']) : null;

        if (isset($asked['successor_deployment_id']) && $successor === null) {
            return $this->refused(['successor_is_not_here']);
        }

        $told = $moves->ask($deployment, $office, $asked['to'], $request->place(), (int) ($asked['office_id'] ?? 0) ?: null, $successor, $request->user(), PromoteRequest::read($asked));

        return response()->json(['data' => ['to' => $asked['to']] + $this->answer->foreseen($told['foreseen']) + ['needs' => $told['needs']]]);
    }

    public function transfer(TransferRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment, StaffTransfer $transfer): JsonResponse
    {
        $asked = $request->validated();
        $successor = isset($asked['successor_deployment_id']) ? WorkforceDeployment::query()->find($asked['successor_deployment_id']) : null;

        if (isset($asked['successor_deployment_id']) && $successor === null) {
            return $this->refused(['successor_is_not_here']);
        }

        [$draft, $problems] = $transfer->to($this->asSeen($deployment, (int) $asked['lock_version']), (int) $asked['office_id'], $asked['reason'], $successor, $request->user());

        return $draft === null ? $this->refused($problems) : response()->json(['data' => ['ended' => $this->answer->row($deployment->refresh(), $office, $request->user()), 'began' => ['office_id' => (int) $draft->office_id, 'deployment_id' => (int) $draft->id, 'state' => $draft->state]]], 201);
    }

    public function look(EmployeeLookRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $problems = $this->desk->rename($this->asSeen($deployment, $request->integer('lock_version')), [], $request->validated('look'), $request->user());

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $this->answer->row($deployment->refresh(), $office, $request->user())]);
    }

    /** Chosen by themselves. */
    public function ownLook(OwnLookRequest $request, WorkforceOffice $office, WorkforcePerson $person, PeopleDesk $people): JsonResponse
    {
        $problems = $people->dress($person, $request->validated('look'), $request->user());

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $this->answer->colleague($person, $office, $request->user())]);
    }
}
