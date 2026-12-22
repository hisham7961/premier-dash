<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One paper behind an arrangement, and what it proves.
 */
class IntercompanyArrangementEvidence extends Model
{
    use LegalEntityScoped;

    protected $table = 'intercompany_arrangement_evidence';

    protected $guarded = ['id'];

    public function arrangement(): BelongsTo
    {
        return $this->belongsTo(IntercompanyArrangement::class, 'intercompany_arrangement_id');
    }
}
