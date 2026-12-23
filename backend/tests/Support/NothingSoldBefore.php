<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\LegalAccountingImport;
use Illuminate\Support\Facades\DB;

/**
 * Somebody's word that a company sold nothing in the months before its books on Odoo begin.
 *
 * The books of a fixture begin with its first document, and the company is older than that or nobody says
 * how old it is. Without the word everything counted over those months is "this much or more".
 */
final class NothingSoldBefore
{
    public static function of(int $entityId): void
    {
        // Of a company with no books on Odoo the word would say that it keeps books of its own.
        if (! DB::table('legal_entity_companies')->where('legal_entity_id', $entityId)->where('link_state', 'verified')->exists()) {
            return;
        }

        LegalAccountingImport::query()->withoutLegalEntityScope()->firstOrCreate(
            ['legal_entity_id' => $entityId, 'kind' => LegalAccountingImport::NOTHING_BOOKED, 'covers_from' => '1900-01-01', 'covers_to' => '2040-12-31'],
            ['state' => LegalAccountingImport::ACCEPTED, 'before_the_rule' => true, 'accepted_at' => now(), 'source_note' => 'Said by its owner'],
        );
    }
}
