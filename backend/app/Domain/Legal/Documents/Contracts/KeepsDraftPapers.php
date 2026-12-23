<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Models\LegalContractTextVersion;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * Puts one version of a draft on paper and files it in the archive, with "draft" on every page.
 *
 * Kept outside this module because it needs what prints a page and what takes in a file.
 */
interface KeepsDraftPapers
{
    /** @return array{0: LegalDocument|null, 1: list<string>} the paper, or why there is none */
    public function keep(LegalContractTextVersion $version, User $by): array;
}
