<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message of a provider that was let in. What it said lies sealed until its work is done, and what came of it stays. */
class ConnectDelivery extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const WORKING = 'working';

    public const DONE = 'done';

    /** Of a kind or a source nobody here asked about. */
    public const NOT_FOR_US = 'not_for_us';

    /** Nothing may be read at the moment. It goes on by itself. */
    public const HELD_BACK = 'held_back';

    /** It failed too often and waits for somebody. */
    public const SET_ASIDE = 'set_aside';

    /** Its source was taken away before its turn came. */
    public const DROPPED = 'dropped';

    public const STATES = [self::WAITING, self::WORKING, self::DONE, self::NOT_FOR_US, self::HELD_BACK, self::SET_ASIDE, self::DROPPED];

    public const LIVE = [self::WAITING, self::WORKING, self::HELD_BACK];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['sealed', 'once', 'digest'];

    protected $attributes = ['state' => self::WAITING, 'tries' => 0, 'times' => 1, 'came' => '{}'];

    protected function casts(): array
    {
        return [
            'connect_hook_id' => 'integer', 'connect_source_id' => 'integer', 'sealed' => 'encrypted', 'bytes' => 'integer', 'times' => 'integer', 'tries' => 'integer', 'came' => 'array',
            'said_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime', 'worked_at' => 'immutable_datetime', 'again_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectHook, $this> */
    public function hook(): BelongsTo
    {
        return $this->belongsTo(ConnectHook::class, 'connect_hook_id');
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<User, $this> */
    public function againBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'again_by')->withTrashed();
    }
}
