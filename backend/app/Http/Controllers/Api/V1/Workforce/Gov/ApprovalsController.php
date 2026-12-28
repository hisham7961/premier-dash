<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Gov;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Gov\AnswerApprovalRequest;
use App\Http\Requests\Workforce\Gov\ListApprovalsRequest;
use App\Http\Requests\Workforce\Gov\MaySayWhyRequest;
use App\Http\Resources\Workforce\GovAnswer;
use App\Http\Support\Refusal;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Everything of an office and its companies that waits for a yes or had one. Decided at the one gate. */
final class ApprovalsController extends Controller
{
    use TellsHowItIsGoverned;

    private const PER_PAGE = 25;

    /** So many are told to somebody who asks what waits for them everywhere. */
    private const MINE = 100;

    public function __construct(private readonly ApprovalCenter $center, private readonly ApprovalGate $gate, private readonly GovAnswer $answer) {}

    public function index(ListApprovalsRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$asked, $reader] = [$request->validated(), $request->user()];
        $size = (int) ($asked['per_page'] ?? self::PER_PAGE);

        if (($asked['for'] ?? null) === 'me') {
            $mine = $this->center->waitingFor($reader, $office);

            return response()->json(['data' => $this->answer->requests(array_slice($mine, 0, $size), $office, $reader), 'meta' => ['total' => count($mine), 'current_page' => 1, 'per_page' => $size, 'last_page' => 1]]);
        }

        $found = $this->center->of($office, $reader)->with(['requester', 'decider'])
            ->when($asked['status'] ?? null, static fn (Builder $all, string $status): Builder => $all->where('status', $status))
            ->when($asked['operation'] ?? null, static fn (Builder $all, string $operation): Builder => $all->where('operation', $operation))
            ->when($asked['of'] ?? null, static fn (Builder $all, string $of): Builder => match ($of) {
                'workforce' => $all->whereIn('operation', ApprovalOperation::OF_THE_WORKFORCE),
                'strategy' => $all->whereIn('operation', ApprovalOperation::OF_STRATEGY),
                'business' => $all->whereIn('operation', ApprovalOperation::OF_THE_BUSINESS),
                'enterprise' => $all->whereIn('operation', RequestsOfTheCenter::operations()),
                default => $all->whereNotIn('operation', [...ApprovalOperation::OF_THE_WORKFORCE, ...ApprovalOperation::OF_STRATEGY, ...ApprovalOperation::OF_THE_BUSINESS, ...RequestsOfTheCenter::operations()]),
            })
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('requested_at')->orderByDesc('id')->paginate($size);

        return response()->json([
            'data' => $this->answer->requests($found->items(), $office, $reader),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage()],
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, int $approval): JsonResponse
    {
        $one = $this->center->of($office, $request->user())->find($approval);

        return $one === null ? Refusal::notFound(GovAnswer::WORDS) : response()->json(['data' => $this->answer->wholeRequest($one, $office, $request->user())]);
    }

    public function approve(AnswerApprovalRequest $request, WorkforceOffice $office, int $approval): JsonResponse
    {
        return $this->after($office, $approval, $request->user(), fn (User $by): array => $this->gate->approve($approval, $by, $request->validated('digest'), $request->validated('note')));
    }

    public function refuse(AnswerApprovalRequest $request, WorkforceOffice $office, int $approval): JsonResponse
    {
        return $this->after($office, $approval, $request->user(), fn (User $by): array => $this->gate->reject($approval, $by, $request->validated('digest'), $request->validated('note')));
    }

    public function withdraw(MaySayWhyRequest $request, WorkforceOffice $office, int $approval): JsonResponse
    {
        return $this->after($office, $approval, $request->user(), fn (User $by): array => $this->gate->withdraw($approval, $by, $request->validated('why')));
    }

    /** What waits for this reader in every office they may enter. */
    public function mine(Request $request, OfficeContext $offices): JsonResponse
    {
        $reader = $request->user();
        [$told, $total] = [[], 0];

        foreach (WorkforceOffice::query()->whereKey($offices->ids())->with('members')->orderBy('id')->get() as $office) {
            $waits = $this->center->waitingFor($reader, $office, ofTheWorkforceAlone: true);
            $total += count($waits);

            array_push($told, ...$this->answer->requests(array_slice($waits, 0, self::MINE - count($told)), $office, $reader));
        }

        return response()->json(['data' => $told, 'meta' => ['total' => $total]]);
    }

    /** @param  callable(User): array{0: Approval|null, 1: list<string>}  $answer */
    private function after(WorkforceOffice $office, int $approval, User $by, callable $answer): JsonResponse
    {
        $one = $this->center->of($office, $by)->find($approval);

        if ($one === null) {
            return Refusal::notFound(GovAnswer::WORDS);
        }

        if (! ApprovalCenter::isAnsweredHere($one)) {
            return $this->refused(['answered_on_its_own_page']);
        }

        [$row, $problems] = $answer($by);

        return $row === null ? $this->refused($problems) : response()->json(['data' => $this->answer->wholeRequest($row, $office, $by)]);
    }
}
