<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody thinks is behind something, with what speaks for it and against it, and what would show it. */
class EnterpriseHypothesis extends Model
{
    use LegalEntityScoped;

    public const OPEN = 'open';

    /** It was tried and the result was as thought. That is still no proof for another time or place. */
    public const HELD_UP = 'held_up';

    public const REFUTED = 'refuted';

    public const DROPPED = 'dropped';

    public const STATES = [self::OPEN, self::HELD_UP, self::REFUTED, self::DROPPED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen' => 'array', 'evidence' => 'array', 'tested_on' => 'immutable_date', 'lock_version' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
