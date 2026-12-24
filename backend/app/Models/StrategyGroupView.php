<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\Permissions;
use App\Models\Scopes\HoldsAllItsCompaniesScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Something that is about several companies at once: a choice of them, options of theirs weighed beside one
 * another, a scenario, or a work they would do together.
 */
#[ScopedBy([HoldsAllItsCompaniesScope::class])]
class StrategyGroupView extends Model
{
    public const SELECTION = 'selection';

    public const COMPARISON = 'comparison';

    public const SCENARIO = 'scenario';

    public const COLLABORATION = 'collaboration';

    public const KINDS = [self::SELECTION, self::COMPARISON, self::SCENARIO, self::COLLABORATION];

    /** Where each kind begins. */
    public const BEGINS = [self::SELECTION => 'kept', self::COMPARISON => 'draft', self::SCENARIO => 'draft', self::COLLABORATION => 'idea'];

    public const SET_ASIDE = 'set_aside';

    public const PROPOSED = 'proposed';

    /** What a record may ask of its reader, for each of its companies. */
    public const MAY_NEED = [Permissions::STRATEGY_VIEW_FINANCE, Permissions::LEGAL_VIEW];

    protected $guarded = ['id'];

    protected $attributes = ['needs' => '[]', 'content' => '{}'];

    protected static function booted(): void
    {
        // One the scope does not ask about would open the record to whoever lacks it.
        static::saving(static function (self $record): void {
            if (array_diff($record->needs, self::MAY_NEED) !== []) {
                throw new LogicException('A record of several companies asks for a permission nobody looks at.');
            }
        });
    }

    protected function casts(): array
    {
        return ['content' => 'array', 'needs' => 'array', 'companies_count' => 'integer', 'version' => 'integer'];
    }

    /** @return HasMany<StrategyGroupViewMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(StrategyGroupViewMember::class)->orderBy('position');
    }

    /** @return HasMany<StrategyGroupViewVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(StrategyGroupViewVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
