<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One reading of one dataset: what was wanted, how far it came and what came of it. */
class ConnectRun extends Model
{
    use LegalEntityScoped;

    /** What is new since the last time. */
    public const NEWS = 'news';

    /** What was before: the first history, a span somebody asked for, a comparison, the same again by a corrected reader. */
    public const PAST = 'past';

    public const LANES = [self::NEWS, self::PAST];

    public const MODES = ['full', 'incremental', 'backfill', 'reconcile', 'replay'];

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const WHOLE = 'whole';

    /** Something came, and a part is missing. */
    public const PARTIAL = 'partial';

    public const FAILED = 'failed';

    /** Halted where it was, by somebody or because nothing may be asked now. It can go on. */
    public const STOPPED = 'stopped';

    public const STATES = [self::QUEUED, self::RUNNING, self::WHOLE, self::PARTIAL, self::FAILED, self::STOPPED];

    /** Those that have their place still: one of a lane at a time. */
    public const LIVE = [self::QUEUED, self::RUNNING, self::STOPPED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::QUEUED, 'told' => '{}'];

    protected function casts(): array
    {
        return [
            'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'is_believed' => 'boolean', 'cursor' => 'array', 'cursor_before' => 'array', 'told' => 'array',
            'since_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime', 'began_at' => 'immutable_datetime',
            'beat_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    public function isLive(): bool
    {
        return in_array($this->state, self::LIVE, true);
    }

    /** @return BelongsTo<ConnectStream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(ConnectStream::class, 'connect_stream_id');
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by')->withTrashed();
    }
}
