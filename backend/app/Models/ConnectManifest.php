<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a connector written here. What it says never changes: the database holds it to that. Who wrote in it
 * does not approve it, and it is held against its digest and its approval each time an account is read by it.
 */
class ConnectManifest extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const IN_FORCE = 'in_force';

    /** Another one followed it. Accounts that run on it go on with it. */
    public const REPLACED = 'replaced';

    /** Somebody went back to the one before. */
    public const LEFT = 'left';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    /** Nothing is read by it any more, by no account. */
    public const STOPPED = 'stopped';

    public const STATES = [self::WAITING, self::IN_FORCE, self::REPLACED, self::LEFT, self::REFUSED, self::WITHDRAWN, self::STOPPED];

    /** An account may run on these. */
    public const USED = [self::IN_FORCE, self::REPLACED, self::LEFT];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'proven' => '{}'];

    protected function casts(): array
    {
        return [
            'told' => 'array', 'version' => 'integer', 'authors' => 'array', 'proven' => 'array',
            'written_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'shared_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by')->withTrashed();
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
