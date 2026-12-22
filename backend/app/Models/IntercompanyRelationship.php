<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Permission to read two of the owner's own entities side by side.
 *
 * Not permission to see either: each side still costs the reader their own access to it, and both
 * are asked for on every read.
 */
class IntercompanyRelationship extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(IntercompanyLink::class, 'intercompany_relationship_id');
    }

    /** The other side, seen from one of the two. */
    public function facing(int $entityId): int
    {
        return $entityId === (int) $this->legal_entity_id
            ? (int) $this->counterparty_legal_entity_id
            : (int) $this->legal_entity_id;
    }
}
