<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of the basis one participant has: twelve of forty people, a third of the usage.
 */
class IntercompanyAllocationShare extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(RelatedParty::class, 'related_party_id');
    }
}
