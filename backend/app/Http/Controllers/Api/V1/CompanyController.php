<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanySummaryResource;
use Illuminate\Http\JsonResponse;

/**
 * The companies the signed-in user may see.
 *
 * Driven entirely by the resolved scope, so this list and the figures elsewhere can never
 * disagree about which companies are in play.
 */
class CompanyController extends Controller
{
    public function __construct(private readonly CompanyContext $context) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => CompanySummaryResource::collection($this->context->companies()),
            'meta' => ['scope' => $this->context->ids()],
        ]);
    }
}
