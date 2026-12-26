<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Quality\AdviceTaken;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\AskTrialRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceReviewView as View;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTrial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Every trial of an office, with each exercise as it was answered. */
final class TrialsController extends Controller
{
    use Told;

    private const WITH = ['deployment.employee', 'version', 'asker:id,name'];

    public function __construct(private readonly TrialDesk $desk, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['deployment_id' => ['nullable', 'integer', 'min:1'], 'state' => ['nullable', 'string', Rule::in(WorkforceTrial::STATES)], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkforceTrial::query()->with(self::WITH)->when($asked['deployment_id'] ?? null, static fn ($q, $id) => $q->where('deployment_id', $id))->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25)), $this->answer->trialRow(...), []);
    }

    public function show(WorkforceOffice $office, WorkforceTrial $trial): JsonResponse
    {
        $advice = AdviceTaken::ofTrial($trial);

        return response()->json(['data' => $this->answer->trial($trial->load([...self::WITH, 'answers']))
            // The advice on the staff it was begun for, with the way back to it.
            + ['advice' => $advice === null ? null : ['kind' => View::word('advice', $advice->kind), 'to' => '/workforce/performance/advice?done='.$advice->id]]]);
    }

    /** Asked for here and carried out behind. Whoever asks while one is under way is told of that one. */
    public function store(AskTrialRequest $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $version = WorkforceDeploymentVersion::query()->where('deployment_id', $deployment->id)->find($request->validated('version_id'));

        if ($version === null) {
            return Refusal::notFound(self::WORDS);
        }

        [$trial, $problems] = $this->desk->ask($version, array_map(intval(...), $request->validated('exercises') ?? []), $request->user());

        return self::told($problems, fn (): array => $this->answer->trial($trial->fresh([...self::WITH, 'answers'])), 202);
    }
}
