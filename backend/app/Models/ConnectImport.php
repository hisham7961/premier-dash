<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A file somebody brought to a source: looked at, then taken, let go or undone. How many rows and which days are told
 * here for good; the file lies sealed beside it only until something was done with it.
 */
class ConnectImport extends Model
{
    use LegalEntityScoped;

    public const LOOKING = 'looking';

    public const LOOKED = 'looked';

    public const TAKING = 'taking';

    public const TAKEN = 'taken';

    /** Taking it in broke off. What came in stays, and it can be gone on with while the file is there. */
    public const STOPPED = 'stopped';

    public const UNDOING = 'undoing';

    public const UNDONE = 'undone';

    /** Nobody took it in time, or somebody said that it is not wanted. */
    public const LET_GO = 'let_go';

    public const STATES = [self::LOOKING, self::LOOKED, self::TAKING, self::TAKEN, self::STOPPED, self::UNDOING, self::UNDONE, self::LET_GO];

    protected $guarded = ['id'];

    protected $attributes = ['told' => '{}', 'found' => '{}', 'rows_read' => 0, 'rows_fresh' => 0, 'rows_changed' => 0, 'rows_same' => 0, 'rows_older' => 0, 'rows_refused' => 0, 'rows_gone' => 0];

    protected function casts(): array
    {
        return [
            'told' => 'array', 'found' => 'array', 'file_bytes' => 'integer', 'rows_read' => 'integer', 'rows_fresh' => 'integer', 'rows_changed' => 'integer', 'rows_same' => 'integer', 'rows_older' => 'integer',
            'rows_refused' => 'integer', 'rows_gone' => 'integer', 'covers_from' => 'immutable_date', 'covers_to' => 'immutable_date', 'kept_until' => 'immutable_datetime', 'looked_at' => 'immutable_datetime',
            'taken_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<ConnectMapping, $this> */
    public function connectMapping(): BelongsTo
    {
        return $this->belongsTo(ConnectMapping::class, 'connect_mapping_id');
    }

    /** @return HasMany<ConnectImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ConnectImportRow::class);
    }

    /** @return BelongsTo<User, $this> */
    public function lookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'looked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by')->withTrashed();
    }
}
