<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;

/**
 * Whether somebody could open what they name as proof of something: a paper of the archive, or a letter.
 *
 * Nobody shows something with what they could not open themselves. Whoever asks refuses it in the words
 * for what is not there, so that trying one number after another tells nobody what there is.
 */
final readonly class NamedAsProof
{
    public function __construct(
        private LegalDocumentView $papers,
        private CorrespondenceSearch $letters,
        private CompanyContext $companies,
    ) {}

    /** True where no paper is named, which is for the register to ask for. */
    public function opensPaper(mixed $id): bool
    {
        return $id === null || $this->papers->opens((int) $id);
    }

    /** True where no letter is named. */
    public function opensLetter(mixed $id): bool
    {
        return $id === null || $this->letters->reached(null, $this->companies->grantedIds())->whereKey((int) $id)->exists();
    }
}
