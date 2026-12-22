<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Models\Scopes\ExpansionStudyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One expansion study: the question, and never the answer.
 *
 * ## Its own scope
 *
 * Every other legal record belongs to a legal entity and uses `LegalEntityScoped`. A study may be
 * about a company nobody has formed, so its entity may be absent, and that trait admits no such
 * column. {@see ExpansionStudyScope} is applied to every query instead: through the entity where
 * there is one, and to the author alone where there is none.
 *
 * ## What replay means
 *
 * The comparison is computed from the country packs, the rule versions in force and the sources
 * behind them, every one of which moves. A stored answer would go on saying what was true the day
 * it was computed. So the row holds the profile and the places, and the answer is recomputed on
 * every read; {@see self::isReplayable()} says whether it still can be.
 *
 * ## A change is a new row
 *
 * `revises_id` names the study this one replaces, which stays as it was asked.
 */
#[ScopedBy([ExpansionStudyScope::class])]
class ExpansionStudy extends Model
{
    protected $table = 'expansion_studies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'profile' => 'array',
            'jurisdiction_ids' => 'array',
            'definition_version' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** The study this one replaces. */
    public function revises(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revises_id');
    }

    /** The study that replaced this one. */
    public function revisedBy(): HasOne
    {
        return $this->hasOne(self::class, 'revises_id');
    }

    /** The jurisdictions this study compares, as integers in the order they were written. */
    public function jurisdictionIds(): array
    {
        $ids = is_array($this->jurisdiction_ids) ? $this->jurisdiction_ids : [];

        return array_values(array_map(intval(...), array_filter($ids, 'is_numeric')));
    }

    /**
     * Whether the catalogue this study was written against can still be replayed.
     *
     * False is not a broken row: the question it holds is still readable, and that is what the owner
     * typed. What false means is that no comparison may be published from it until somebody looks.
     */
    public function isReplayable(): bool
    {
        return ExpansionStudyVersion::replayable((int) $this->definition_version);
    }

    /** Whether this study is about a company that does not exist yet. */
    public function isAboutAProspect(): bool
    {
        return $this->legal_entity_id === null;
    }
}
