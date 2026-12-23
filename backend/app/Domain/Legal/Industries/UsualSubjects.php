<?php

declare(strict_types=1);

namespace App\Domain\Legal\Industries;

/**
 * What the law of a country usually asks about for a line of work.
 *
 * Questions worth researching, and never a statement that any of them applies.
 */
interface UsualSubjects
{
    /**
     * @param  list<string>  $activities  their codes
     * @return list<string> subjects of `CountryPack::TOPICS`, each once
     */
    public function of(array $activities): array;
}
