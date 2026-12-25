<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Cost;

use App\Domain\Workforce\Costs\BudgetDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Cost\AnswerOfficeBudgetRequest;
use App\Http\Requests\Workforce\Cost\AskForOfficeBudgetRequest;
use App\Http\Support\GateWords;
use App\Http\Support\WorkforceCostView;
use App\Models\WorkforceBudget;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The limits of an office and of whoever works in it: asked for, approved, ended. Every version stays. */
final class BudgetsController extends Controller
{
    private const WORDS = 'workforce_cost';

    public function __construct(private readonly BudgetDesk $desk, private readonly WorkforceCostView $view) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->view->budgets($office, $request->user())]);
    }

    public function choices(WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->view->choices($office)]);
    }

    public function ask(AskForOfficeBudgetRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->asked($request, $office, atOnce: false);
    }

    /** Asked for and approved in one step, which is an owner's alone. */
    public function askAndApprove(AskForOfficeBudgetRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->asked($request, $office, atOnce: true);
    }

    public function approve(AnswerOfficeBudgetRequest $request, WorkforceOffice $office, WorkforceBudget $budget): JsonResponse
    {
        return $this->answered($request, $office, $budget, yes: true);
    }

    public function refuse(AnswerOfficeBudgetRequest $request, WorkforceOffice $office, WorkforceBudget $budget): JsonResponse
    {
        return $this->answered($request, $office, $budget, yes: false);
    }

    public function withdraw(Request $request, WorkforceOffice $office, WorkforceBudget $budget): JsonResponse
    {
        return $this->after($this->desk->takeBack($budget, $request->user()), $request, $office, $budget);
    }

    public function end(Request $request, WorkforceOffice $office, WorkforceBudget $budget): JsonResponse
    {
        return $this->after($this->desk->end($budget, $request->user()) ? [] : ['not_in_force'], $request, $office, $budget);
    }

    private function asked(AskForOfficeBudgetRequest $request, WorkforceOffice $office, bool $atOnce): JsonResponse
    {
        [$budget, $problems] = $this->desk->ask($office, $request->says(), $request->user(), $atOnce);

        return $budget === null ? GateWords::refusal($problems, self::WORDS) : response()->json(['data' => $this->view->budget($budget, $office, $request->user())], 201);
    }

    private function answered(AnswerOfficeBudgetRequest $request, WorkforceOffice $office, WorkforceBudget $budget, bool $yes): JsonResponse
    {
        $problems = $this->desk->answer($budget, $yes, $request->user(), $request->validated('digest'), $request->validated('note'));

        return $problems === [] ? $this->after([], $request, $office, $budget) : GateWords::refusal($problems, self::WORDS, $request->validated('digest'), $budget->approval()->first());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, Request $request, WorkforceOffice $office, WorkforceBudget $budget): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $this->view->budget($budget->refresh(), $office, $request->user())]) : GateWords::refusal($problems, self::WORDS);
    }
}
