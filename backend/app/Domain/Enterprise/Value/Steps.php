<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementStep;
use App\Models\User;

/** What happened to an improvement, line by line. A line is written once and never changed. */
final class Steps
{
    /** @param  array<string, mixed>  $with  numbers, codes and days */
    public static function write(EnterpriseImprovement $its, string $what, ?User $by, ?string $why = null, array $with = []): void
    {
        EnterpriseImprovementStep::query()->create(['legal_entity_id' => $its->legal_entity_id, 'enterprise_improvement_id' => $its->id, 'what' => $what, 'stage' => $its->stage, 'made_by' => $by?->id, 'why' => $why, 'with' => $with]);
    }
}
