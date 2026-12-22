<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\TaxLedgerEntry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tax provision: what this business expects to owe, before anyone has agreed — V4 R10.18.
 *
 * Its lifecycle is {@see TaxLedgerEntry}'s, which it shares with the credits and the period
 * results; its isolation is the legal entity scope every ledger in this module rests on. No two
 * carried provisions for one tax and one jurisdiction may share a day, which the database holds.
 */
class LegalTaxProvision extends Model
{
    use HasFactory;
    use LegalEntityScoped;
    use TaxLedgerEntry;

    protected $fillable = [
        'legal_entity_id',
        'jurisdiction_id',
        'tax_type',
        'period_from',
        'period_to',
        'amount',
        'currency_code',
        'basis',
        'basis_ar',
        'status',
        'content_digest',
        'proposed_by',
        'proposed_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'supersedes_id',
        'superseded_by_id',
    ];

    public static function figureColumn(): string
    {
        return 'amount';
    }

    public static function claimColumns(): array
    {
        return ['basis', 'basis_ar'];
    }
}
