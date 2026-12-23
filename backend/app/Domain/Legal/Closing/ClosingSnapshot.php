<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\CalculationArtifact;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * The figures somebody is asked to sign, kept exactly as they were.
 *
 * Taken when a review or an approval is asked for, and when a package is made. Its digest goes into
 * what the approver is shown, so the approval is bound to these figures and a package written from
 * them later says the same thing the approver read.
 *
 * An interface because the statements are drawn in a module this one may not import. The adapter is
 * `BooksSnapshot`, in `App\Providers\Legal`.
 */
interface ClosingSnapshot
{
    public const KIND = 'closing_snapshot';

    /**
     * Store the period's figures as they are now, or find the ones already stored.
     *
     * The answer does not depend on who asked. It holds every figure, so nothing hands it to a
     * reader without first deciding which of them that reader may see.
     *
     * @param  array<string, mixed>  $readiness  what {@see ClosingReadiness::for()} answered
     */
    public function take(ClosingPeriod $period, array $readiness, ?User $by = null): CalculationArtifact;

    /**
     * The figures stored under this digest, or null where there are none for this period.
     *
     * How somebody reads what an earlier version was signed on. The same care applies to it.
     */
    public function kept(ClosingPeriod $period, string $figuresDigest): ?CalculationArtifact;
}
