<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One dataset of one source: whether and how often it is read, and how far it was read whole. */
class ConnectStream extends Model
{
    use LegalEntityScoped;

    /** Nothing of it was ever read whole. */
    public const NEVER = 'never';

    public const WELL = 'well';

    /** The last reading did not come to its end. */
    public const PARTIAL = 'partial';

    /** The last one brought nothing, and it is tried again. */
    public const FAILING = 'failing';

    /** It does not come right by itself: somebody has to do something first. */
    public const STANDS = 'stands';

    public const STATES = [self::NEVER, self::WELL, self::PARTIAL, self::FAILING, self::STANDS];

    protected $guarded = ['id'];

    protected $attributes = ['is_on' => false, 'state' => self::NEVER, 'covers' => '[]'];

    protected function casts(): array
    {
        return [
            'is_on' => 'boolean', 'every_minutes' => 'integer', 'compare_days' => 'integer', 'from_day' => 'immutable_date', 'cursor' => 'array', 'covers' => 'array',
            'mark_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'whole_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime',
            'next_at' => 'immutable_datetime', 'compare_at' => 'immutable_datetime', 'on_since' => 'immutable_datetime', 'late_since' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return HasMany<ConnectRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(ConnectRun::class);
    }

    /** @return BelongsTo<User, $this> who chose it last */
    public function chooser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }
}
