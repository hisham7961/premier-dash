<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Ties;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Enterprise\Reconciled\MoneySaid;
use App\Domain\Enterprise\Reconciled\TheWay;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Reconcile\Agreed;
use App\Domain\Fabric\Reconcile\Agreement;
use App\Domain\Fabric\Reconcile\ByHand;
use App\Domain\Fabric\Reconcile\Sides;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Ties\DecideRequest;
use App\Http\Support\Refusal;
use App\Models\FabricTie;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** From an order to its money and back, how much of the money hangs together, and what a person ties or unties. */
final class MoneyController extends Controller
{
    use AnswersOrSaysWhyNot;

    public function __construct(private readonly EnterpriseScope $scope, private readonly TheWay $way, private readonly ByHand $byHand, private readonly EntityClock $clock) {}

    public function find(Request $request): JsonResponse
    {
        $asked = $request->validate(['number' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $this->way->find($request->user(), (int) $this->scope->company()->id, $asked['number'])]);
    }

    public function way(Request $request, int $entity, string $kind, string $origin, string $key): JsonResponse
    {
        $of = new Reference($kind, $origin, $key);
        abort_unless(MayRead::side($request->user(), $of), 403);
        $told = $this->way->of($request->user(), $this->scope->company(), $of);

        return $told === null ? Refusal::notFound('enterprise_ties', 'no_such_fact') : response()->json(['data' => $told]);
    }

    /** How much of each dataset is tied, over a month unless other days are asked for. */
    public function agreed(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::ENTERPRISE_VIEW_TREASURY) && $request->user()->hasPermission(Permissions::ENTERPRISE_VIEW_COMMERCE), 403);
        $asked = $request->validate(['from' => ['sometimes', 'required_with:to', 'date_format:Y-m-d'], 'to' => ['sometimes', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $company = $this->scope->company();
        $to = isset($asked['to']) ? CarbonImmutable::parse($asked['to']) : $this->clock->today($company);
        $from = isset($asked['from']) ? CarbonImmutable::parse($asked['from']) : $to->subDays(29);
        abort_if($from->diffInDays($to) > 366, 422);
        $said = [];

        foreach (Agreed::datasets() as $dataset) {
            foreach (Agreed::of((int) $company->id, $dataset, new Span($from, $to)) as $one) {
                $said[] = self::agreement($one);
            }
        }

        return response()->json(['data' => $said, 'meta' => ['from' => $from->toDateString(), 'to' => $to->toDateString()]]);
    }

    public function tie(DecideRequest $request): JsonResponse
    {
        $company = $this->scope->company();
        [$from, $to] = array_map(static fn (string $end): Reference => new Reference(...$request->validated($end)), ['from', 'to']);
        $this->mustReadBoth($request->user(), $from, $to);

        return $this->unlessRefused(fn (): array => $this->told($request->user(), $this->byHand->tie((int) $company->id, $from, $to, self::decision($request))), 201);
    }

    public function confirm(DecideRequest $request, int $entity, FabricTie $tie): JsonResponse
    {
        return $this->decide($request, $tie, true);
    }

    public function undo(DecideRequest $request, int $entity, FabricTie $tie): JsonResponse
    {
        return $this->decide($request, $tie, false);
    }

    private function decide(DecideRequest $request, FabricTie $tie, bool $isSo): JsonResponse
    {
        $this->mustReadBoth($request->user(), $tie->from(), $tie->to());

        return $this->unlessRefused(fn (): array => $this->told($request->user(), $this->byHand->decide($tie, $isSo, self::decision($request))));
    }

    private function mustReadBoth(User $by, Reference ...$sides): void
    {
        abort_unless(array_all($sides, static fn (Reference $one): bool => MayRead::side($by, $one)), 403);
    }

    /** @return array<string, mixed> */
    private function told(User $reader, FabricTie $tie): array
    {
        $company = (int) $tie->legal_entity_id;

        return MoneySaid::tie($reader, $tie, Sides::read($company, [$tie->from(), $tie->to()]), MoneySaid::places($company, [$tie->from(), $tie->to()]));
    }

    private static function decision(DecideRequest $request): Decision
    {
        return new Decision($request->user(), $request->validated('why'), 1);
    }

    /** @return array<string, mixed> */
    private static function agreement(Agreement $one): array
    {
        $amount = static fn (string $of): mixed => $one->currency === '???' ? null : MoneySaid::amount($of, $one->currency);

        return [
            'dataset' => ['key' => $one->dataset, 'title' => Said::of('enterprise_facts.datasets.'.$one->dataset)], 'count' => $one->count, 'amount' => $amount($one->amount), 'tied' => $one->tied, 'tied_amount' => $amount($one->tiedAmount),
            'cannot' => $one->cannot, 'cannot_amount' => $amount($one->cannotAmount), 'asked' => $one->asked, 'why' => $one->why === null ? null : Said::of('enterprise_ties.cannot.'.$one->why),
        ];
    }
}
