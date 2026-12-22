<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One expansion study: the question, and never the answer — V4 §19 R19.1, R19.20.
 *
 * ## Why this does not use `LegalEntityScoped`
 *
 * Every other record in this module does, and a study is the one that cannot. R19.20 asks that a
 * study may target a PLANNED legal entity, and the point of a study is a company nobody has formed:
 * `legal_entity_id` is nullable, and `LegalEntityScope` fails closed on a null, so the trait would
 * make every study about a prospective company invisible to the person who wrote it.
 *
 * {@see self::scopeReadableBy()} is what bounds it instead, and it is narrower rather than wider: a
 * study that names an entity is readable by somebody whose grants reach that entity, and a study
 * that names none is readable by its author alone. Nothing in between — there is no "visible to
 * everyone with legal.view", because a question about where to put a company next is a question an
 * owner may not have asked their staff yet.
 *
 * ## What replay means
 *
 * The comparison is computed from the country packs, the rule versions in force and the sources
 * behind them, every one of which moves. A stored answer would go on saying what was true the day
 * it was computed, under a heading that says what the law requires. So the row holds the profile
 * and the jurisdictions, and the answer is recomputed on every read —
 * {@see self::isReplayable()} is what says whether it still can be.
 */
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
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The studies this reader may open.
     *
     * Applied by the route rather than as a global scope, deliberately: a global scope on a model
     * whose scope column is nullable is a scope with a hole in it, and the hole would be exactly
     * the rows this one exists to protect. Stated here so the rule lives in one place, and asserted
     * by a test that reads the route.
     *
     * An owner sees everything, as everywhere: `User::hasPermission()` answers true for them
     * whatever the key, and a study is no exception to that.
     *
     * @param  Builder<ExpansionStudy>  $query
     * @return Builder<ExpansionStudy>
     */
    public function scopeReadableBy(Builder $query, User $reader): Builder
    {
        if ((bool) $reader->is_owner) {
            return $query;
        }

        $entities = $reader->legalEntities()->pluck('legal_entities.id')->all();

        return $query->where(function (Builder $q) use ($reader, $entities): void {
            // A study about a company nobody has formed: its author, and nobody else.
            $q->where(function (Builder $mine) use ($reader): void {
                $mine->whereNull('legal_entity_id')->where('created_by', $reader->id);
            });

            if ($entities !== []) {
                // A study about an entity: whoever may read that entity.
                $q->orWhereIn('legal_entity_id', $entities);
            }
        });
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
