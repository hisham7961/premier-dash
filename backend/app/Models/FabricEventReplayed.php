<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One event for one who hears, played again: what was foreseen and what came of it. */
class FabricEventReplayed extends Model
{
    use LegalEntityScoped;

    public const AGAIN = 'heard_again';

    /** Who hears of it now did not yet when it happened. */
    public const FIRST = 'heard_first';

    public const UNDER_WAY = 'under_way';

    /** It had its effect, and that is not repeated. */
    public const HAD_ITS_EFFECT = 'had_its_effect';

    public const NOT_ANY_MORE = 'not_any_more';

    /** What is foreseen where nothing is done. */
    public const UNCHANGED = 'unchanged';

    public const FORESEEN = [self::AGAIN, self::FIRST, self::UNDER_WAY, self::HAD_ITS_EFFECT, self::NOT_ANY_MORE];

    public $timestamps = false;

    protected $table = 'fabric_event_replayed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fabric_event_replay_id' => 'integer', 'fabric_event_id' => 'integer', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FabricEventReplay, $this> */
    public function replay(): BelongsTo
    {
        return $this->belongsTo(FabricEventReplay::class, 'fabric_event_replay_id');
    }
}
