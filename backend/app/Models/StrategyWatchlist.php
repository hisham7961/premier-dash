<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A list of what one company follows outside, whose it is, and how far it may go. */
class StrategyWatchlist extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const WATCHED = 'watched';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const STATES = [self::WATCHED, self::PAUSED, self::STOPPED];

    public const ABOUT = ['company', 'brand', 'category', 'product', 'market', 'party'];

    public const PRIORITIES = ['high', 'normal', 'low'];

    public const TELLS_FROM = ['none', 'minor', 'notable', 'major'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['countries' => 'array', 'languages' => 'array', 'left_out' => 'array', 'follows_suggestions' => 'boolean'];
    }

    /** The one the center keeps itself, where it puts what it suggests. */
    public function isTheCenters(): bool
    {
        return $this->created_by === null;
    }

    /** The list the center keeps for itself has no name of its own. @return array{name: string, name_ar: string|null} */
    public function called(): array
    {
        return $this->isTheCenters()
            ? ['name' => (string) __('strategy_look.list_of_the_center', locale: 'en'), 'name_ar' => (string) __('strategy_look.list_of_the_center', locale: 'ar')]
            : ['name' => (string) $this->name, 'name_ar' => null];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StrategyWatchItem::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
