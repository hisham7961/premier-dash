<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a part of the compliance centre is on for everybody, or for whoever is in one place.
 *
 * About no legal entity, like the other settings of an installation. One entity's own decision is a
 * {@see LegalEntityModuleSwitch}.
 */
class LegalModuleSwitch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jurisdiction_id' => 'integer', 'is_on' => 'boolean', 'decided_by' => 'integer'];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
