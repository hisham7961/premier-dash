<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to do something outside this platform, over the moment it is written.
 *
 * Handed over says that a connection took it. It does not say that anybody received it, and there is
 * no word here for accepted: that is recorded where the thing is, on the other side's own paper.
 */
class LegalOutwardAttempt extends Model
{
    use LegalEntityScoped;

    public const BLOCKED = 'blocked';

    public const HANDED_OVER = 'handed_over';

    /** It was given out and no answer came. Nobody knows whether it arrived, and nobody tries again by themselves. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const STATES = [self::BLOCKED, self::HANDED_OVER, self::UNKNOWN];

    public const BY_A_PERSON = 'person';

    public const BY_A_SCHEDULE = 'schedule';

    public const BY_THE_ASSISTANT = 'assistant';

    /** @var list<string> */
    public const MADE_BY = [self::BY_A_PERSON, self::BY_A_SCHEDULE, self::BY_THE_ASSISTANT];

    protected $guarded = ['id'];

    protected $attributes = ['reasons' => '[]'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'subject_id' => 'integer', 'attempted_at' => 'immutable_datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function wasBlocked(): bool
    {
        return $this->state === self::BLOCKED;
    }
}
