<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Two that say different things of one fact: two sources, or one source for the same moment. What counts stands on the one
 * side and what is said beside it on the other. Nothing is written over by it.
 */
class FabricConflict extends Model
{
    use LegalEntityScoped;

    public const ITSELF = 'itself';

    public const TWO_SOURCES = 'two_sources';

    public const KINDS = [self::ITSELF, self::TWO_SOURCES];

    public const OPEN = 'open';

    /** Somebody said which of the two is right. */
    public const DECIDED = 'decided';

    /** They say the same again. */
    public const AGREED = 'agreed';

    /** A later state took the place of both. */
    public const OVERTAKEN = 'overtaken';

    /** One of the two is not there any more. */
    public const GONE = 'gone';

    /** They are not about one thing, as was thought. */
    public const APART = 'apart';

    public const STATES = [self::OPEN, self::DECIDED, self::AGREED, self::OVERTAKEN, self::GONE, self::APART];

    /** What counts is right. */
    public const COUNTS = 'counts';

    public const OTHER = 'other';

    public const NEITHER = 'neither';

    public const BELIEVED = [self::COUNTS, self::OTHER, self::NEITHER];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $attributes = ['said' => '{}', 'state' => self::OPEN];

    protected function casts(): array
    {
        return ['said' => 'array', 'is_material' => 'boolean', 'connect_source_id' => 'integer', 'other_source_id' => 'integer', 'record_id' => 'integer', 'other_record_id' => 'integer',
            'on_day' => 'immutable_date', 'seen_at' => 'immutable_datetime', 'other_seen_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectSource, $this> the one that counts */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function otherSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'other_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
