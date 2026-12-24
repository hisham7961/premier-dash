<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

/**
 * A detector that can also be asked in unattended work, with nobody behind the question, and whose
 * limits a company may set for itself.
 *
 * Its `detect()` takes null in place of the reader. Without one nothing is held back while it looks. Whoever keeps what comes of it keeps the
 * permissions its reader has to hold beside it: {@see Detector::permission()} and {@see self::alsoNeeds()}.
 */
interface AnswersNobody extends Detector
{
    /** @return array<string, string> its limits as they are where nobody said otherwise */
    public function usual(): array;

    /** @return list<string> the limits that say how large something has to be, which a sensitivity moves */
    public function scales(): array;

    /** @param  array<string, string>  $limits  those that differ; a name it does not have is left alone */
    public function tuned(array $limits): static;

    /** @return list<string> permissions a reader of this one finding needs beside {@see Detector::permission()} */
    public function alsoNeeds(Insight $found): array;
}
