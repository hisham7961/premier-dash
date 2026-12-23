<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Support\HeldRow;
use App\Models\LegalFiling;

/** A filing as it stands now, with nobody else writing on it. The first thing in every transaction that changes one. */
final class FilingHeld
{
    /** Whether it had changed since it was read. */
    public static function now(LegalFiling $filing): bool
    {
        $form = $filing->form_definition_id;
        $moved = HeldRow::now($filing);

        if ($filing->form_definition_id !== $form) {
            $filing->unsetRelation('form');
        }

        return $moved;
    }
}
