<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The turn of one who hears of one event, and what came of it. */
class FabricEventTurn extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const WORKING = 'working';

    public const DONE = 'done';

    public const HELD_BACK = 'held_back';

    public const SET_ASIDE = 'set_aside';

    public const DROPPED = 'dropped';

    public const STATES = [self::WAITING, self::WORKING, self::DONE, self::HELD_BACK, self::SET_ASIDE, self::DROPPED];

    public const LIVE = [self::WAITING, self::WORKING, self::HELD_BACK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'tries' => 0, 'came' => '{}'];

    protected function casts(): array
    {
        return ['fabric_event_id' => 'integer', 'tries' => 'integer', 'came' => 'array', 'due_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FabricEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(FabricEvent::class, 'fabric_event_id');
    }
}
