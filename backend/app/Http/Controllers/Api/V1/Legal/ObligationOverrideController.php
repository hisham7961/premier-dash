<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Status\StatusOverrides;
use App\Domain\Legal\Status\StatusView;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForAnObligation;
use App\Http\Controllers\Controller;
use App\Models\LegalObligation;
use App\Models\LegalObligationOverride;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Putting a person's judgement in place of the worked-out status, in two acts by the right people.
 */
final class ObligationOverrideController extends Controller
{
    use AnswersForAnObligation;

    public function __construct(private readonly StatusOverrides $overrides) {}

    public function store(Request $request, int $obligation): JsonResponse
    {
        $row = $this->obligation($obligation);

        if (! $row instanceof LegalObligation) {
            return $this->notThere();
        }

        $data = $request->validate([
            'judged_as' => ['required', 'string', Rule::in(LegalObligationOverride::REACHABLE)],
            'override_reason' => ['required', 'string', 'min:10', 'max:2000'],
            'until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();
        [$override, $problems] = $this->overrides->request($row, $data['judged_as'], $data['override_reason'], $by, $data['until'] ?? null);

        if (! $override instanceof LegalObligationOverride) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['override' => StatusView::override($override->load(['requester:id,name', 'decider:id,name']))] + $this->standing($obligation),
        ], 201);
    }

    public function approve(Request $request, int $obligation, int $override): JsonResponse
    {
        return $this->decide($request, $obligation, $override, fn (LegalObligationOverride $row, User $by): array => $this->overrides->approve(
            $row, $by, $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']])['note'] ?? null,
        ));
    }

    public function reject(Request $request, int $obligation, int $override): JsonResponse
    {
        return $this->decide($request, $obligation, $override, fn (LegalObligationOverride $row, User $by): array => $this->overrides->reject($row, $by, $this->reason($request)));
    }

    public function end(Request $request, int $obligation, int $override): JsonResponse
    {
        return $this->decide($request, $obligation, $override, fn (LegalObligationOverride $row, User $by): array => $this->overrides->end($row, $by, $this->reason($request)));
    }

    /**
     * What was sent is read by the act, once it is known that the override is there.
     *
     * @param  Closure(LegalObligationOverride, User): array{0: ?LegalObligationOverride, 1: list<string>}  $act
     */
    private function decide(Request $request, int $obligation, int $override, Closure $act): JsonResponse
    {
        $row = $this->obligation($obligation)?->overrides()->whereKey($override)->first();

        if (! $row instanceof LegalObligationOverride) {
            return $this->notThere();
        }

        /** @var User $by */
        $by = $request->user();
        [$decided, $problems] = $act($row, $by);

        return $decided instanceof LegalObligationOverride
            ? response()->json(['data' => ['override' => StatusView::override($decided->load(['requester:id,name', 'decider:id,name']))] + $this->standing($obligation)])
            : $this->refused($problems);
    }

    private function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']])['reason'];
    }
}
