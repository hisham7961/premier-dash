<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalSourceChange;
use Illuminate\Database\Eloquent\Model;

/**
 * The address of a legal page, with whose records it opens on.
 *
 * Those pages read one legal entity at a time and remember the last one. A link that did not name
 * the entity would open on whichever was read before it, where the record is not to be found.
 */
final class RecordPage
{
    public static function of(?string $path, ?int $legalEntityId): ?string
    {
        if ($path === null || $legalEntityId === null || ! str_starts_with($path, '/legal/') || str_contains($path, 'entity=')) {
            return $path;
        }

        return $path.(str_contains($path, '?') ? '&' : '?').'entity='.$legalEntityId;
    }

    /** The page of a record itself, where it has one. */
    public static function about(?Model $record): ?string
    {
        return match (true) {
            $record instanceof LegalObligation => '/legal/status/'.$record->id,
            $record instanceof LegalRisk => '/legal/risks/'.$record->id,
            $record instanceof LegalCase => '/legal/cases/'.$record->id,
            $record instanceof LegalCorrespondence => '/legal/correspondence/'.$record->id,
            $record instanceof LegalDocument => '/legal/documents/'.$record->id,
            $record instanceof LegalSourceChange => '/legal/sources/changes/'.$record->id,
            default => null,
        };
    }
}
