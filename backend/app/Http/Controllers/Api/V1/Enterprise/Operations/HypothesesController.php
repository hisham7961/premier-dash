<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Operations;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Operations\Hypotheses;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\WorkTold;
use App\Http\Controllers\Controller;
use App\Models\EnterpriseHypothesis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What somebody thinks is behind something, what speaks for and against it, and what trying it showed. */
final class HypothesesController extends Controller
{
    use SaysWhyNot;

    private const VERSION = ['required', 'integer', 'min:1'];

    public function __construct(private readonly EnterpriseScope $scope, private readonly Hypotheses $hypotheses, private readonly Processes $processes, private readonly WorkTold $told) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['process' => ['sometimes', 'nullable', 'string', 'max:130']]);

        return response()->json(['data' => $this->told->thoughts($this->scope->company(), $request->user(), $asked['process'] ?? null)]);
    }

    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate(['process' => ['required', 'string', 'max:130'], 'thought' => ['required', 'string', 'max:500'], 'test' => ['required', 'string', 'max:500']]);

        return $this->unlessRefused(fn (): array => $this->told->thought($this->hypotheses->say($this->scope->company(), $asked['process'], $asked['thought'], $asked['test'], null, $request->user()), $this->scope->company()), 201);
    }

    public function evidence(Request $request, int $entity, int $hypothesis): JsonResponse
    {
        $asked = $request->validate(['lock_version' => self::VERSION, 'side' => ['required', Rule::in([Hypotheses::FOR, Hypotheses::AGAINST])], 'said' => ['required', 'string', 'max:500']]);

        return $this->unlessRefused(fn (): array => $this->told->thought($this->hypotheses->evidence($this->mine(EnterpriseHypothesis::class, $hypothesis), (int) $asked['lock_version'], $asked['side'], $asked['said'], $request->user()), $this->scope->company()));
    }

    public function tested(Request $request, int $entity, int $hypothesis): JsonResponse
    {
        $asked = $request->validate(['lock_version' => self::VERSION, 'came' => ['required', Rule::in([EnterpriseHypothesis::HELD_UP, EnterpriseHypothesis::REFUTED])], 'result' => ['required', 'string', 'max:500'], 'tested_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:tomorrow']]);

        return $this->unlessRefused(fn (): array => $this->told->thought($this->hypotheses->tested($this->mine(EnterpriseHypothesis::class, $hypothesis), (int) $asked['lock_version'], $asked['came'], $asked['result'], $asked['tested_on'], $request->user()), $this->scope->company()));
    }

    public function drop(Request $request, int $entity, int $hypothesis): JsonResponse
    {
        $asked = $request->validate(['lock_version' => self::VERSION]);

        return $this->unlessRefused(fn (): array => $this->told->thought($this->hypotheses->drop($this->mine(EnterpriseHypothesis::class, $hypothesis), (int) $asked['lock_version'], $request->user()), $this->scope->company()));
    }
}
