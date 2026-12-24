<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That one company asked for a walk or a search. The rows of both are shared and do not say it. */
class LegalResearchErrand extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['by_officer' => 'boolean', 'asked_at' => 'immutable_datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function discovery(): BelongsTo
    {
        return $this->belongsTo(LegalDiscovery::class, 'legal_discovery_id');
    }

    public function search(): BelongsTo
    {
        return $this->belongsTo(LegalSourceSearch::class, 'legal_source_search_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
