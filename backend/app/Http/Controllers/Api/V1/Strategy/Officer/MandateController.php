<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Officer;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Officer\MandateDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Officer\AnswerMandateRequest;
use App\Http\Requests\Strategy\Officer\ProposeMandateRequest;
use App\Http\Resources\Strategy\OfficerAnswer;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerMandate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The mandate of the officer of a company, from the proposal to the answer. */
final class MandateController extends Controller
{
    private const WORDS = 'strategy_cso';

    private const SHOWN = 50;

    public function __construct(private readonly MandateDesk $desk, private readonly OfficerAnswer $answer) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $all = StrategyOfficerMandate::query()->where('legal_entity_id', $entity->id)->with(['approval', 'responsible', 'proposedBy', 'decidedBy', 'endedBy'])->orderByDesc('version')->limit(self::SHOWN)->get();

        return response()->json(['data' => $all->map(fn (StrategyOfficerMandate $one): array => $this->answer->mandate($one, $request->user()))->all()]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyOfficerMandate $mandate): JsonResponse
    {
        return response()->json(['data' => $this->answer->mandate($mandate, $request->user())]);
    }

    /** Whom a mandate can name: who may hear, and which of them may answer for the officer. */
    public function people(LegalEntity $entity): JsonResponse
    {
        return response()->json(['data' => CompanyAuthority::peopleHoldingAt(Permissions::STRATEGY_VIEW, Book::ofEntity($entity))
            ->filter(static fn (User $one): bool => (bool) $one->is_active)->sortBy('name')
            ->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'may_answer_for_it' => MandateDesk::mayAnswerForIt((int) $one->id, (int) $entity->id)])->values()->all()]);
    }

    public function propose(ProposeMandateRequest $request, LegalEntity $entity): JsonResponse
    {
        [$mandate, $problems] = $this->desk->propose(
            (int) $entity->id, $request->terms(), $request->validated('because'), $request->validated('until'), (int) $request->validated('responsible_id'), $request->user(),
        );

        return $mandate === null ? GateWords::refusal($problems, self::WORDS) : response()->json(['data' => $this->answer->mandate($mandate->refresh(), $request->user())], 201);
    }

    public function approve(AnswerMandateRequest $request, LegalEntity $entity, StrategyOfficerMandate $mandate): JsonResponse
    {
        return $this->answered($request, $mandate, yes: true);
    }

    public function refuse(AnswerMandateRequest $request, LegalEntity $entity, StrategyOfficerMandate $mandate): JsonResponse
    {
        return $this->answered($request, $mandate, yes: false);
    }

    public function withdraw(Request $request, LegalEntity $entity, StrategyOfficerMandate $mandate): JsonResponse
    {
        $problems = $this->desk->takeBack($mandate, $request->user());

        return $problems === [] ? $this->show($request, $entity, $mandate->refresh()) : Refusal::because($problems, self::WORDS);
    }

    private function answered(AnswerMandateRequest $request, StrategyOfficerMandate $mandate, bool $yes): JsonResponse
    {
        $problems = $this->desk->answer($mandate, $yes, $request->user(), $request->validated('digest'), $request->validated('note'));

        return $problems === []
            ? response()->json(['data' => $this->answer->mandate($mandate->refresh(), $request->user())])
            : GateWords::refusal($problems, self::WORDS, $request->validated('digest'), $mandate->approval()->first());
    }
}
