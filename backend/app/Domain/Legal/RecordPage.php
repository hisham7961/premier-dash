<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\ClosingPeriod;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalSource;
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
    /** What a record is, and the address its number follows. The web has a page for each. */
    public const PAGES = [
        ClosingPeriod::class => '/legal/closing/',
        LegalCase::class => '/legal/cases/',
        LegalCorrespondence::class => '/legal/correspondence/',
        LegalDocument::class => '/legal/documents/',
        LegalEntity::class => '/legal/entities/',
        LegalFiling::class => '/legal/filings/',
        LegalGovernanceAct::class => '/legal/governance/',
        LegalObligation::class => '/legal/status/',
        LegalRisk::class => '/legal/risks/',
        LegalSource::class => '/legal/sources/',
        LegalSourceChange::class => '/legal/sources/changes/',
    ];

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
        $page = $record === null ? null : self::PAGES[$record::class] ?? null;

        return $page === null ? null : $page.$record->getKey();
    }
}
