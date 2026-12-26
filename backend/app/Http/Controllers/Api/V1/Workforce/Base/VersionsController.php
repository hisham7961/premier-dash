<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Workforce\Governance\VersionRequests;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Staff\ApproveVersionRequest;
use App\Http\Requests\Workforce\Staff\MoveRequest;
use App\Http\Requests\Workforce\Staff\WriteTermsRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\GateWords;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** What an employee may do in an office, by version. `lock_version` is that of the employee, whose versions they are. */
final class VersionsController extends Controller
{
    use TellsTheStaff;

    private const PER_PAGE = 25;

    public function __construct(private readonly StaffDesk $desk, private readonly StaffAnswer $answer, private readonly VersionRequests $requests, private readonly ApprovalGate $gate) {}

    public function index(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $page = $deployment->versions()->with(['maker', 'approver'])->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(fn (WorkforceDeploymentVersion $one): array => $this->answer->versionRow($one, $office, $request->user()), $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(), 'lock_version' => $deployment->lock_version],
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        return $this->after([], $office, $version, $request->user());
    }

    public function store(WriteTermsRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        [$version, $problems] = $this->desk->newVersion($this->asSeen($deployment, $request->integer('lock_version')), (array) $request->input('terms'), $request->user());

        return $version === null ? $this->refused($problems) : $this->after([], $office, $version, $request->user(), 201);
    }

    public function update(WriteTermsRequest $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        return $this->after($this->desk->write($version, (array) $request->input('terms'), $request->user(), $this->asSeen($version->deployment, $request->integer('lock_version'))), $office, $version, $request->user());
    }

    public function destroy(Request $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        $problems = $this->desk->discard($version, $request->user(), $this->asSeen($version->deployment, $request->integer('lock_version')));

        return $problems === [] ? response()->json(['data' => null]) : $this->refused($problems);
    }

    /** Handed in for its tests, to the review, or refused. */
    public function move(MoveRequest $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        $asked = $request->validated();

        return $asked['to'] === WorkforceDeploymentVersion::APPROVED
            ? $this->refused(['approve_the_version'])
            : $this->after($this->desk->moveVersion($version, $asked['to'], $request->user(), $this->asSeen($version->deployment, (int) $asked['lock_version']), $asked['reason'] ?? null), $office, $version, $request->user());
    }

    /** By somebody who did not write in it, by the digest of what they read, through the one gate. */
    public function approve(ApproveVersionRequest $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        $employee = $version->deployment;
        $problems = $employee->lock_version === $request->integer('lock_version') ? $this->desk->whyNotToBeApproved($version, $office, $request->user(), $request->validated('digest')) : ['changed_meanwhile'];
        $asked = $problems === [] ? DB::transaction(fn (): ?Approval => $this->requests->ask($office, $employee, $version)) : null;

        if ($asked !== null) {
            [, $problems] = $this->gate->approve((int) $asked->id, $request->user(), (string) $asked->payload_digest);

            if ($problems !== []) {
                return GateWords::refusal($problems, StaffAnswer::WORDS);
            }
        } elseif ($problems === []) {
            // Nothing was asked for, so nothing was approved, and that is not told as done.
            return GateWords::refusal(['state_moved'], StaffAnswer::WORDS);
        }

        return $this->after($problems, $office, $version, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, WorkforceDeploymentVersion $version, User $reader, int $status = 200): JsonResponse
    {
        if ($problems !== []) {
            return $this->refused($problems);
        }

        $now = WorkforceDeploymentVersion::query()->with(['maker', 'approver', 'deployment.version'])->findOrFail($version->id);

        return response()->json(['data' => [...$this->answer->version($now, $office, $reader), 'deployment_id' => (int) $now->deployment_id, 'lock_version' => $now->deployment->lock_version]], $status);
    }
}
