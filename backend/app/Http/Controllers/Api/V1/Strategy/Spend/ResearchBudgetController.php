<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Spend;

use App\Domain\Research\Limits\ResearchBudgets;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Spend\BudgetDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Spend\AnswerBudgetRequest;
use App\Http\Requests\Strategy\Spend\AskForBudgetRequest;
use App\Http\Requests\Strategy\Spend\PauseResearchRequest;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Http\Support\ResearchSpendView;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the research of a company may take and cost, what it took, and how somebody asks for more. */
final class ResearchBudgetController extends Controller
{
    private const WORDS = 'strategy_spend';

    public function __construct(private readonly CompanyKnowledge $companies, private readonly BudgetDesk $desk, private readonly ResearchSpendView $view) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => $this->view->of($entity, $request->user())]);
    }

    /** Several companies beside one another, and never added up: each has its own budget and its own reader. */
    public function group(GroupInView $group): JsonResponse
    {
        return response()->json([
            'data' => $group->companies->map($this->view->beside(...))->values()->all(),
            'left_out' => array_map(static fn (array $one): array => [
                'id' => (int) $one['company']->id, 'name' => $one['company']->displayName('en'), 'name_ar' => $one['company']->displayName('ar'), 'why' => $one['why'],
            ], $group->leftOut),
        ]);
    }

    public function ask(AskForBudgetRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->asked($request, $entity, atOnce: false);
    }

    /** Asked for and approved in one step, which is an owner's alone. */
    public function askAndApprove(AskForBudgetRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->asked($request, $entity, atOnce: true);
    }

    public function approve(AnswerBudgetRequest $request, LegalEntity $entity, ResearchBudget $budget): JsonResponse
    {
        return $this->answered($request, $budget, yes: true);
    }

    public function refuse(AnswerBudgetRequest $request, LegalEntity $entity, ResearchBudget $budget): JsonResponse
    {
        return $this->answered($request, $budget, yes: false);
    }

    public function withdraw(Request $request, LegalEntity $entity, ResearchBudget $budget): JsonResponse
    {
        return $this->after($this->desk->takeBack($budget, $request->user()), $request, $budget);
    }

    public function end(Request $request, LegalEntity $entity, ResearchBudget $budget, ResearchBudgets $budgets): JsonResponse
    {
        return $this->after($budgets->end($budget, $request->user()) ? [] : ['not_in_force'], $request, $budget);
    }

    public function pause(PauseResearchRequest $request, LegalEntity $entity, ResearchPauses $pauses): JsonResponse
    {
        $pauses->companyIs($entity, $request->validated('what'), $request->user(), $request->validated('because'));

        return $this->show($request, $entity);
    }

    private function asked(AskForBudgetRequest $request, LegalEntity $entity, bool $atOnce): JsonResponse
    {
        [$budget, $problems] = $this->desk->ask($this->companies->of($entity), $request->says(), $request->user(), $atOnce);

        return $budget === null ? GateWords::refusal($problems, self::WORDS) : response()->json(['data' => $this->view->budget($budget, $request->user())], 201);
    }

    private function answered(AnswerBudgetRequest $request, ResearchBudget $budget, bool $yes): JsonResponse
    {
        $problems = $this->desk->answer($budget, $yes, $request->user(), $request->validated('digest'), $request->validated('note'));

        return $problems === []
            ? $this->after([], $request, $budget)
            : GateWords::refusal($problems, self::WORDS, $request->validated('digest'), $budget->approval()->first());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, Request $request, ResearchBudget $budget): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $this->view->budget($budget->refresh(), $request->user())]) : Refusal::because($problems, self::WORDS);
    }
}
