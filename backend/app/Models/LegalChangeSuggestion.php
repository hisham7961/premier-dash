<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a model made of a changed official text. A suggestion, and never the reading of it. */
class LegalChangeSuggestion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['written_at' => 'immutable_datetime'];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(LegalSourceChange::class, 'legal_source_change_id');
    }

    public function spend(): BelongsTo
    {
        return $this->belongsTo(AiSpend::class, 'ai_spend_id');
    }
}
