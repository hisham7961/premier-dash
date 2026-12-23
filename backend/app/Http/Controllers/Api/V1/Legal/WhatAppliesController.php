<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Obligations\WhatApplies;
use App\Domain\Legal\Tower\TowerScope;
use App\Http\Controllers\Controller;
use App\Models\CountryPack;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Which duties the rules put on whom, why, and where nobody can say.
 *
 * From every company to one place, one company, one duty: each step is the next one's address, and
 * the duty's own page leads on to its rule, the text the rule rests on and the evidence.
 */
final class WhatAppliesController extends Controller
{
    public function __construct(private readonly WhatApplies $reader) {}

    /** Over the companies chosen at the top, by place and by company. */
    public function index(Request $request): JsonResponse
    {
        $only = $request->validate([
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        return response()->json(['data' => $this->reader->across(
            TowerScope::read(CarbonImmutable::now(), $request->user(), false, isset($only['jurisdiction_id']) ? (int) $only['jurisdiction_id'] : null),
            $only['activity_code'] ?? null,
        )]);
    }

    /** One company's duties. Bound through its own scope, so one out of reach is not there. */
    public function show(Request $request, LegalEntity $legalEntity): JsonResponse
    {
        $answer = $this->reader->to($legalEntity, $request->validate([
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'answer' => ['sometimes', 'nullable', Rule::in(WhatApplies::ANSWERS)],
            'topic' => ['sometimes', 'nullable', Rule::in(CountryPack::TOPICS)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]));

        return response()->json([
            'data' => array_diff_key($answer, array_flip(['total', 'current_page', 'last_page'])),
            'meta' => [
                'total' => $answer['total'],
                'current_page' => $answer['current_page'],
                'last_page' => $answer['last_page'],
            ],
        ]);
    }
}
