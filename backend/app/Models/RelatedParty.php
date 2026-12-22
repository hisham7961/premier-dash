<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Somebody this entity is related to, on a stated basis and from a stated day.
 *
 * Declared by a person. Two names that look alike are not a relationship, and nothing suggests one.
 */
class RelatedParty extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    /** Who it is in the books, by the commercial partner of one Odoo account. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(RelatedPartyFact::class, 'related_party_id');
    }

    /** @return BelongsTo<LegalDocument, $this> the paper behind it, absent for whoever may not be told of it */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }
}
