<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Chief;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Domain\Workforce\Plans\ProjectRights;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Chief\AskRequest;
use App\Http\Requests\Workforce\Chief\ListProjectsRequest;
use App\Http\Requests\Workforce\Chief\ProjectActRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforcePlanView;
use App\Http\Support\WorkforceProjectView;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The projects of one office: the list, one of them whole, asking for one, and every act on it. */
final class ProjectsController extends Controller
{
    public const WORDS = 'workforce_chief';

    public function __construct(private readonly ProjectDesk $desk) {}

    public function index(ListProjectsRequest $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(WorkforceProjectView::page($office, $request->user(), $request->validated()));
    }

    public function show(Request $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->told($request, $office, $this->found($office, $project));
    }

    /** One version of its plan. */
    public function plan(WorkforceOffice $office, int $project, int $number): JsonResponse
    {
        $plan = WorkforcePlan::query()->where('project_id', $this->found($office, $project)->id)->where('number', $number)->firstOrFail();

        return response()->json(['data' => WorkforcePlanView::version($plan, $office)]);
    }

    /** Ask for something. 201 where it is new, 200 with `stood_there` where the same person asked for the same already. */
    public function store(AskRequest $request, WorkforceOffice $office): JsonResponse
    {
        $said = $request->validated();
        $responsible = isset($said['responsible']) ? WhoIsMeant::by($said['responsible'], $office)?->person : null;

        if (isset($said['responsible']) && $responsible === null) {
            return Refusal::because(['responsible_person_not_found'], self::WORDS);
        }

        [$project, $problems, $isNew] = $this->desk->open(
            $said['request'], ActingFor::person($request->user(), $office), $request->said(), ['responsible' => $responsible?->id] + array_intersect_key($said, array_flip(['title', 'due_on', 'look_on', 'expected_outcome', 'priority'])), $said['begins'] ?? false,
        );

        return $project === null ? Refusal::because($problems, self::WORDS) : $this->told($request, $office, $this->found($office, (int) $project->id), $isNew ? 201 : 200, ['stood_there' => ! $isNew]);
    }

    public function change(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        $known = array_filter($request->validated('known') ?? [], static fn (mixed $one): bool => $one !== null);

        return $this->act($request, $office, $project, 'change', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->change($one, $by, $known, $request->validated('because'), $request->validated('request'), $seen));
    }

    public function accept(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'accept', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->accept($one, $by, (int) $request->validated('number'), $seen));
    }

    public function askForYes(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'ask_for_yes', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->askForAYes($one, $by, (int) $request->validated('number'), $request->validated('note'))[1]);
    }

    public function refuse(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'refuse', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->refuse($one, $by, (int) $request->validated('number'), $request->validated('why'), $seen));
    }

    public function without(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'without', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->without($one, $by, $request->validated('step'), $request->validated('why'), $seen));
    }

    public function decide(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'decide', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->decide($one, $by, $request->boolean('yes'), $request->validated('note'), $request->validated('next') ?? [], $seen));
    }

    public function outcome(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'outcome', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->outcome($one, $by, $request->validated('outcome'), $request->validated('note'), $seen));
    }

    public function cancel(ProjectActRequest $request, WorkforceOffice $office, int $project): JsonResponse
    {
        return $this->act($request, $office, $project, 'cancel', fn (WorkforceProject $one, ActingFor $by, int $seen): array => $this->desk->cancel($one, $by, $request->validated('why'), $seen));
    }

    /** @param  Closure(WorkforceProject, ActingFor, int): list<string>  $act */
    private function act(ProjectActRequest $request, WorkforceOffice $office, int $number, string $name, Closure $act): JsonResponse
    {
        $project = $this->found($office, $number);

        if (! ProjectRights::isTheirs($project, $request->user(), $office, $name)) {
            return Refusal::because(['not_yours_to_do'], self::WORDS, 403);
        }

        $problems = $act($project, ActingFor::person($request->user(), $office), (int) $request->validated('seen'));

        return $problems === [] ? $this->told($request, $office, $this->found($office, $number)) : Refusal::because($problems, self::WORDS, array_intersect($problems, ['changed_meanwhile', 'plan_changed_since']) === [] ? 422 : 409);
    }

    private function found(WorkforceOffice $office, int $project): WorkforceProject
    {
        return WorkforceProject::query()->where('office_id', $office->id)->with(WorkforceProjectView::WITH)->findOrFail($project);
    }

    /** @param  array<string, mixed>  $meta */
    private function told(Request $request, WorkforceOffice $office, WorkforceProject $project, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json(['data' => WorkforceProjectView::whole($project, $office, $request->user())] + ($meta === [] ? [] : ['meta' => $meta]), $status);
    }
}
