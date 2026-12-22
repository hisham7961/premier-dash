<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room of papers one recipient is let into, for one purpose and until one day.
 *
 * What state it is in is worked out from its days each time and stored nowhere, so a room is over at
 * the end of its last day whether or not anything ran that night.
 */
class LegalDataRoom extends Model
{
    use LegalEntityScoped;

    /** Being put together. Nobody has agreed that anything in it goes out. */
    public const PREPARING = 'preparing';

    /** Agreed to, and its first day has not come. */
    public const NOT_BEGUN = 'not_begun';

    public const OPEN = 'open';

    /** Its last day has passed. */
    public const OVER = 'over';

    /** Somebody ended it. */
    public const ENDED = 'ended';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'released_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null => self::ENDED,
            $this->closes_at->isPast() => self::OVER,
            $this->released_at === null => self::PREPARING,
            $this->opens_at->isFuture() => self::NOT_BEGUN,
            default => self::OPEN,
        };
    }

    /** Whether anything about it can still be changed. */
    public function isOver(): bool
    {
        return in_array($this->state(), [self::OVER, self::ENDED], true);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(LegalDataRoomDocument::class, 'legal_data_room_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(LegalDataRoomLink::class, 'legal_data_room_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
