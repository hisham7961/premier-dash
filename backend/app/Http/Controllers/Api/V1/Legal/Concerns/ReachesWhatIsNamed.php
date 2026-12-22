<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal\Concerns;

use App\Domain\Access\CompanyContext;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;

/** For a list that can be asked about one entity or one company: somebody else's is not found. */
trait ReachesWhatIsNamed
{
    protected function outOfReach(?int $entityId, ?int $companyId): ?JsonResponse
    {
        // Somebody else's entity and one that does not exist are the same answer.
        if ($entityId !== null && ! LegalEntity::query()->whereKey($entityId)->exists()) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        if ($companyId !== null && ! in_array($companyId, app(CompanyContext::class)->ids(), true)) {
            return response()->json(['message' => __('monitoring.company_out_of_reach')], 404);
        }

        return null;
    }
}
