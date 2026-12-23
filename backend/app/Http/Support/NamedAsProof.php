<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\Concerns\CanBeNamedAsProof;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;

/**
 * Whether somebody may name a paper of the archive or a letter as proof of something, where the register that
 * keeps it does not ask itself ({@see CanBeNamedAsProof}).
 *
 * Whoever asks refuses it in the words for what is not there, so that trying one number after another tells
 * nobody what there is.
 */
final readonly class NamedAsProof
{
    /** True where no paper is named, which is for the register to ask for. */
    public function opensPaper(mixed $id): bool
    {
        return $id === null || LegalDocument::query()->openToWhoeverAsks()->whereKey((int) $id)->exists();
    }

    /** True where no letter is named. */
    public function opensLetter(mixed $id): bool
    {
        return $id === null || LegalCorrespondence::query()->openToWhoeverAsks()->whereKey((int) $id)->exists();
    }
}
