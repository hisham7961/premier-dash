<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Workforce\Studio\Approvers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\NameApproverRequest;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Models\User;
use App\Models\WorkforceApprover;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who approves the employees of law and tax, of audit and of finance. */
final class ApproversController extends Controller
{
    use TellsTheStudio;

    public function __construct(private readonly Approvers $approvers, private readonly StudioAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        return $this->after([], $office, $request->user());
    }

    public function store(NameApproverRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$named, $problems] = $this->approvers->name($office, $request->validated('field'), $request->integer('user_id'), $request->validated('because'), $request->user());

        return $this->after($problems, $office, $request->user(), $named === null ? 200 : 201);
    }

    public function end(Request $request, WorkforceOffice $office, WorkforceApprover $approver): JsonResponse
    {
        return $this->after($this->approvers->end($office, $approver, $request->user()), $office, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, User $reader, int $status = 200): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $this->answer->approvers($office, $reader)], $status) : $this->refused($problems);
    }
}
