<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Workforce\Staff\StaffDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Staff\ForeseeRequest;
use App\Http\Requests\Workforce\Staff\MoveRequest;
use App\Http\Requests\Workforce\Staff\PlaceEmployeeRequest;
use App\Http\Requests\Workforce\Staff\RenameEmployeeRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** One employee in one office: what it is, and every act of the registry on it. Each answers with the employee as it is then. */
final class DeploymentsController extends Controller
{
    use TellsTheStaff;

    public function __construct(private readonly StaffDesk $desk, private readonly StaffAnswer $answer) {}

    public function show(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        return $this->after([], $office, $deployment, $request->user());
    }

    /** Names, title, words about it, look. */
    public function rename(RenameEmployeeRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $given = $request->validated();
        $words = Arr::except($given, ['lock_version', 'look', 'reason']);

        return $this->after($this->desk->rename($this->asSeen($deployment, (int) $given['lock_version']), $words, $given['look'] ?? null, $request->user(), $given['reason'] ?? null), $office, $deployment, $request->user());
    }

    public function place(PlaceEmployeeRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $given = $request->validated();

        return $this->after($this->desk->place($this->asSeen($deployment, (int) $given['lock_version']), Arr::except($given, ['lock_version', 'reason']), $request->user(), $given['reason'] ?? null), $office, $deployment, $request->user());
    }

    /** What a move or another place would change, and what stands in its way. Nothing is changed by asking. */
    public function foreseen(ForeseeRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $asked = $request->validated();
        $to = $asked['to'] ?? null;
        [$successor, $isMissing] = $this->successor($asked);

        if ($isMissing) {
            return $this->refused(['successor_is_not_here']);
        }

        $told = $to === null
            ? $this->desk->wouldChange($deployment, 'place', Arr::except($asked, ['to', 'successor_deployment_id']), $request->user())
            : $this->desk->wouldChange($deployment, 'move', ['to' => $to, 'successor' => $successor], $request->user());

        return response()->json(['data' => $this->answer->foreseen($told)]);
    }

    /** Every move but an approval, which has an address of its own at the version. */
    public function move(MoveRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $asked = $request->validated();
        [$successor, $isMissing] = $this->successor($asked);

        if ($isMissing || $asked['to'] === WorkforceDeployment::APPROVED) {
            return $this->refused([$isMissing ? 'successor_is_not_here' : 'approve_the_version']);
        }

        return $this->after($this->desk->move($this->asSeen($deployment, (int) $asked['lock_version']), $asked['to'], $request->user(), $asked['reason'] ?? null, ['successor' => $successor]), $office, $deployment, $request->user());
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: WorkforceDeployment|null, 1: bool}
     */
    private function successor(array $asked): array
    {
        $id = $asked['successor_deployment_id'] ?? null;
        $found = $id === null ? null : WorkforceDeployment::query()->find($id);

        return [$found, $id !== null && $found === null];
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, WorkforceDeployment $deployment, User $reader): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $this->answer->whole($deployment, $office, $reader)]) : $this->refused($problems);
    }
}
