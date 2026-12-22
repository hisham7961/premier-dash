<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer to one cross-border question, with everything it was worked out from.
 *
 * Written once. A new fact or a new version of a rule gives a new row, and this one stays with the
 * versions it was given under.
 */
class CrossBorderDetermination extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'case_put' => 'array',
            'rule_version_ids' => 'array',
            'as_of' => 'date',
            'determined_at' => 'datetime',
            'concluded_at' => 'datetime',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function treatyVersion(): BelongsTo
    {
        return $this->belongsTo(TaxTreatyVersion::class, 'treaty_version_id');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('superseded_by_id');
    }

    /**
     * What somebody still has to settle. A person's conclusion settles it; nothing else here does.
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '<>', CrossBorderVocabulary::DETERMINED)->whereNull('conclusion');
    }
}
