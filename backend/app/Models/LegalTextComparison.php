<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Somebody held a text on file beside the original on one day, and this is how it came out.
 *
 * Kept and never edited. Whoever finds a mistake in it compares the text again, and the newest one
 * says how the text stands.
 */
class LegalTextComparison extends Model
{
    public const SAME = 'same';

    public const DIFFERS = 'differs';

    /** @var list<string> */
    public const OUTCOMES = [self::SAME, self::DIFFERS];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['compared_on' => 'date', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('A comparison says what somebody read on a day and is never changed.');
        });

        static::deleting(static function (): never {
            throw new LogicException('A comparison is evidence and is never deleted.');
        });
    }

    /** @return BelongsTo<LegalSourceVersion, $this> */
    public function text(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function comparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'compared_by')->withTrashed();
    }
}
