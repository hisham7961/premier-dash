<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Approval;
use App\Models\ConsolidationGroup;
use App\Models\Scopes\ConsolidationScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something one person drafts for a group and another decides: who belongs to it, its policy, its
 * accounts and every adjustment.
 *
 * It goes one way. A draft is put up, then approved or refused, and what was approved is never edited
 * again. Changing it is another version, or an entry that reverses it.
 */
trait DecidedForTheGroup
{
    public const DRAFT = 'draft';

    /** Put up, and waiting for somebody else. */
    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    /** Dropped by whoever was preparing it. */
    public const DISCARDED = 'discarded';

    public const STATUSES = [self::DRAFT, self::WAITING, self::APPROVED, self::REFUSED, self::DISCARDED];

    /** Not decided yet, one way or the other. */
    public const OPEN = [self::DRAFT, self::WAITING];

    public static function bootDecidedForTheGroup(): void
    {
        static::addGlobalScope(new ConsolidationScope);
    }

    public function initializeDecidedForTheGroup(): void
    {
        $this->mergeCasts(['written_by' => 'array']);
        $this->attributes['written_by'] ??= '[]';
    }

    /**
     * Everybody who wrote any of it, whoever did last. None of them is the one who approves it.
     *
     * @return list<int> user ids, this one's among them where it is given
     */
    public function preparers(?User $with = null): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter([...$this->written_by, $this->prepared_by, $with?->id]))));
    }

    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn($this->getTable().'.consolidation_group_id', ConsolidationScope::whole('consolidation_group_companies', 'consolidation_group_id', $held));
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isWaiting(): bool
    {
        return $this->status === self::WAITING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ConsolidationGroup::class, 'consolidation_group_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
