<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** What of a dataset is tied to its other side. Where nobody looked, that is said, which is not that nothing is. */
interface SaysWhatAgrees
{
    /** Null where nothing of this dataset has another side, or nobody has looked. */
    public function of(int $company, string $dataset, ?Span $days = null): ?Agreement;

    /** Open cases of a company that wait for evidence, null where nobody looks for them. */
    public function withoutEvidence(int $company): ?int;
}
