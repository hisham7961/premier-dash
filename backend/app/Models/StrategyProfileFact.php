<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that was said about a company, by its books, a register, a person or a public page.
 *
 * The database refuses a change of what was said. At one place, which is a section, a key and a country,
 * at most one holds. Written only by `Profile\Facts\FactBook`.
 */
class StrategyProfileFact extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const PROPOSED = 'proposed';

    public const CONFIRMED = 'confirmed';

    public const REFUSED = 'refused';

    /** It held, and something newer does. */
    public const SUPERSEDED = 'superseded';

    /** It held, and somebody took it out with nothing in its place. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::PROPOSED, self::CONFIRMED, self::REFUSED, self::SUPERSEDED, self::WITHDRAWN];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'array', 'found_as' => 'array', 'is_public' => 'boolean', 'said_on' => 'immutable_date', 'last_found_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /** Everything said at the same place, whatever became of it. */
    public function scopeAtThePlaceOf(Builder $facts, self $one): Builder
    {
        return $this->scopeAt($facts, $one->section, $one->key, $one->market)->where('legal_entity_id', $one->legal_entity_id);
    }

    public function scopeAt(Builder $facts, string $section, string $key, ?string $market): Builder
    {
        return $facts->where('section', $section)->where('key', $key)
            ->when($market === null, static fn (Builder $some): Builder => $some->whereNull('market'), static fn (Builder $some): Builder => $some->where('market', $market));
    }

    public function place(): string
    {
        return $this->section.'|'.$this->key.'|'.$this->market;
    }

    public function statedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stated_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
