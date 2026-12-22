<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a related party is resident for tax, or whether income paid to it is really its own.
 */
class RelatedPartyFact extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function oneStandsFor(): array
    {
        return ['related_party_id', 'kind'];
    }

    /** @return BelongsTo<LegalDocument, $this> the paper behind it, absent for whoever may not be told of it */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    protected function casts(): array
    {
        return ['holds' => 'boolean'];
    }
}
