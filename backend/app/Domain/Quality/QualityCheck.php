<?php

declare(strict_types=1);

namespace App\Domain\Quality;

/**
 * One of V3 §30's twenty-three monitored conditions, asked the same way every time.
 *
 * A check returns findings. It returns a {@see Finding::HEALTHY} finding when it looked and found
 * nothing, and a {@see Finding::UNKNOWN} one when it could not look — never an empty list for
 * either, because an empty list is how *"do not convert a failed check into a healthy result"* gets
 * broken by accident rather than on purpose.
 *
 * Checks read the mirror and the platform's own sync bookkeeping. None of them calls Odoo: the
 * outbound half of the question is §31's reconciliation, which runs as a job and writes its results
 * down, and this module reads those results like any other table. That keeps opening the Data
 * Quality Center free of cost to the owner's server, which matters because a page nobody dares open
 * monitors nothing.
 */
interface QualityCheck
{
    /** §30's own name for the condition, in snake case. Stable: it appears in the API. */
    public function key(): string;

    /** The dataset the condition is about, as a reader would name it. */
    public function dataset(): string;

    /** The permission a reader needs for this check to run, or null for any admin reader. */
    public function permission(): ?string;

    /**
     * The registry metric ids this condition makes wrong or unavailable.
     *
     * @return list<string>
     */
    public function affectedMetrics(): array;

    /**
     * @return list<Finding>
     */
    public function run(QualityScope $scope): array;
}
