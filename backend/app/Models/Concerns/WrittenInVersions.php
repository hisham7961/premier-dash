<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of something that is written down and agreed: a draft, asked for, said yes to by somebody else. Which of
 * the agreed ones is in force follows from the day and is written nowhere.
 */
trait WrittenInVersions
{
    public const DRAFT = 'draft';

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::DRAFT, self::WAITING, self::APPROVED, self::REFUSED, self::WITHDRAWN];

    /** What an agreed one is on a day. */
    public const IN_FORCE = 'in_force';

    public const TO_COME = 'to_come';

    public const REPLACED = 'replaced';

    /** What it is on a day: in force, still to come or replaced once it was agreed, and its state otherwise. */
    public function standingOn(string $day): string
    {
        return match (true) {
            $this->state !== self::APPROVED => $this->state,
            $this->from_day->toDateString() > $day => self::TO_COME,
            $this->to_day !== null && $this->to_day->toDateString() < $day => self::REPLACED,
            default => self::IN_FORCE,
        };
    }

    /** @param  Builder<$this>  $query */
    public function scopeInForceOn(Builder $query, string $day): void
    {
        $query->where($this->qualifyColumn('state'), self::APPROVED)->where($this->qualifyColumn('from_day'), '<=', $day)
            ->where(fn (Builder $its): Builder => $its->whereNull($this->qualifyColumn('to_day'))->orWhere($this->qualifyColumn('to_day'), '>=', $day));
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
