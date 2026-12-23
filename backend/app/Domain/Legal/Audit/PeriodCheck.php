<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Models\LegalAuditRun;
use App\Models\LegalEntity;

/** How the periods of one subject are judged, each by the law of its own days. */
interface PeriodCheck
{
    /**
     * @param  AuditPeriod  $period  one that is over
     * @param  array<string, mixed>  $scope  what the run covers, as every finding of it says
     */
    public function of(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period, array $scope): PeriodOutcome;
}
