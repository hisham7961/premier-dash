<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The door a provider knocks at with its messages for one source. Its name and its secret are shown once, to the person who made it. */
class ConnectHook extends Model
{
    use LegalEntityScoped;

    /** Made, and the secret the provider gives is not entered yet. */
    public const WAITS = 'waits';

    public const OPEN = 'open';

    public const PAUSED = 'paused';

    public const CLOSED = 'closed';

    public const STATES = [self::WAITS, self::OPEN, self::PAUSED, self::CLOSED];

    protected $guarded = ['id'];

    protected $hidden = ['door', 'sealed', 'sealed_before'];

    protected function casts(): array
    {
        return [
            'connect_source_id' => 'integer', 'connect_account_id' => 'integer', 'sealed' => 'encrypted', 'sealed_before' => 'encrypted', 'lock_version' => 'integer',
            'before_until' => 'immutable_datetime', 'secret_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'quiet_since' => 'immutable_datetime', 'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    /** @return HasMany<ConnectDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(ConnectDelivery::class);
    }

    /** When the last message came. It is read from the messages, so that a flood of them does not queue up for one row here. */
    public function lastAt(): ?CarbonImmutable
    {
        return $this->deliveries()->orderByDesc('received_at')->first(['received_at'])?->received_at;
    }

    /** Found quiet, and no message came since. */
    public function isQuiet(): bool
    {
        return $this->quiet_since !== null && ($this->lastAt()?->greaterThan($this->quiet_since) ?? false) === false;
    }

    /** @return HasMany<ConnectHookRefusal, $this> */
    public function refusals(): HasMany
    {
        return $this->hasMany(ConnectHookRefusal::class);
    }
}
