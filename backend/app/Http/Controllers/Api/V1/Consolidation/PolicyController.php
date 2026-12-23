<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\Papers\PaperDesk;
use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** In which currency a group is reported, at which rates each kind of amount is taken in, and whose years are added. */
final class PolicyController extends DraftsPapers
{
    public function __construct(PaperView $view, private readonly PaperDesk $desk)
    {
        parent::__construct($view);
    }

    public function index(ConsolidationGroup $group): JsonResponse
    {
        return $this->listed($group, ConsolidationPolicy::class, 'version');
    }

    public function store(Request $request, ConsolidationGroup $group): JsonResponse
    {
        return $this->answered($request, $this->desk->draft(ConsolidationPolicy::class, $group, self::asked($request), self::reader($request)), 201);
    }

    public function show(Request $request, ConsolidationGroup $group, ConsolidationPolicy $policy): JsonResponse
    {
        return $this->shown($request, $policy);
    }

    public function update(Request $request, ConsolidationGroup $group, ConsolidationPolicy $policy): JsonResponse
    {
        return $this->answered($request, $this->desk->change($policy, self::asked($request), self::reader($request)));
    }

    /** @return array<string, mixed> */
    private static function asked(Request $request): array
    {
        return $request->validate(self::FROM + [
            'currency_code' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'flows_rate' => ['required', 'string', Rule::in(ConsolidationPolicy::FLOWS_RATES)],
            'equity_rate' => ['required', 'string', Rule::in(ConsolidationPolicy::EQUITY_RATES)],
            'rate_source' => ['required', 'string', Rule::in(ConsolidationPolicy::RATE_SOURCES)],
            'rate_company_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'period_alignment' => ['required', 'string', Rule::in(ConsolidationPolicy::ALIGNMENTS)],
            'minority_method' => ['sometimes', 'nullable', 'string', Rule::in(ConsolidationPolicy::MINORITY_METHODS)],
        ]);
    }
}
