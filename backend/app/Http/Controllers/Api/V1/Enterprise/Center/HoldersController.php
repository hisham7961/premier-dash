<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Center;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Center\WhoHoldsWhat;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Who holds which right of the center in one company. Given and taken back they are where people are kept. */
final class HoldersController extends Controller
{
    public function index(EnterpriseScope $scope): JsonResponse
    {
        return response()->json(['data' => WhoHoldsWhat::in($scope->company())]);
    }
}
