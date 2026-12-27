<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Ties;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Reconciled\CaseDesk;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Enterprise\Reconciled\MoneySaid;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Reconcile\ByHand;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Ties\DecideRequest;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\FabricCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Where two sides do not agree, each with what is known of it, and what a person lets stand. */
final class CasesController extends Controller
{
    use AnswersOrSaysWhyNot;

    private const SIZE = 25;

    public function __construct(private readonly EnterpriseScope $scope, private readonly CaseDesk $desk, private readonly ByHand $byHand) {}

    public function index(Request $request): JsonResponse
    {
        abort_if(MayRead::kinds($request->user()) === [], 403);
        $asked = $request->validate([
            'kind' => ['sometimes', 'string', Rule::in(FabricCase::KINDS)], 'state' => ['sometimes', 'string', Rule::in(['unsettled', FabricCase::OPEN, FabricCase::EXPLAINED, FabricCase::SETTLED, FabricCase::ACCEPTED])],
            'source' => ['sometimes', 'integer', 'min:1'], 'currency' => ['sometimes', 'string', new CurrencyInUse], 'least' => ['sometimes', 'required_with:least', 'decimal:0,3', 'min:0', 'max:999999999'],
            'sort' => ['sometimes', 'string', Rule::in(['amount', 'age', 'moved'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $company = $this->scope->company();
        $found = $this->desk->cases($request->user(), (int) $company->id, $asked);
        [$page, $size] = [(int) ($asked['page'] ?? 1), (int) ($asked['size'] ?? self::SIZE)];
        $total = (clone $found)->reorder()->count();

        return response()->json(['data' => $this->desk->told($company, $found->forPage($page, $size)->get()->all()), 'meta' => [
            'page' => $page, 'last_page' => max(1, (int) ceil($total / $size)), 'total' => $total, ...$this->desk->counts($request->user(), (int) $company->id),
            'states' => array_map(static fn (string $one): array => MoneySaid::word('states', $one), ['unsettled', FabricCase::OPEN, FabricCase::EXPLAINED, FabricCase::SETTLED, FabricCase::ACCEPTED]),
        ]]);
    }

    public function show(Request $request, int $entity, FabricCase $case): JsonResponse
    {
        abort_unless(MayRead::a($request->user(), $case), 403);

        return response()->json(['data' => $this->desk->one($request->user(), $this->scope->company(), $case)]);
    }

    public function accept(DecideRequest $request, int $entity, FabricCase $case): JsonResponse
    {
        abort_unless(MayRead::a($request->user(), $case), 403);

        return $this->unlessRefused(fn (): array => $this->desk->one($request->user(), $this->scope->company(), $this->byHand->accept($case, new Decision($request->user(), $request->validated('why'), $request->integer('lock_version')))));
    }

    /** What belongs together is looked at again, behind the scenes. */
    public function look(): JsonResponse
    {
        TieWhatFollows::dispatch((int) $this->scope->company()->id);

        return response()->json(['data' => ['queued' => true]], 202);
    }
}
