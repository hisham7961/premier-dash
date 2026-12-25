<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use App\Models\Concerns\ReadWithItsNeedsInAnOffice;
use App\Models\Scopes\OfficeNeedsScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody who neither made a result nor stands under whoever did looks at it: who was asked and why, who looked and how, and what they found. Kept as it was given. */
class WorkforceReview extends Model
{
    use KeptInAnOffice;
    use ReadWithItsNeedsInAnOffice;

    /** It counts only after it. */
    public const DUE = 'due';

    /** Looked at afterwards, because it was drawn. */
    public const SAMPLE = 'sample';

    /** Two results that contradict each other. */
    public const THIRD_LOOK = 'third_look';

    /** What came of it later. */
    public const OUTCOME = 'outcome';

    public const WAITING = 'waiting';

    public const GIVEN = 'given';

    /** The result was replaced or taken back before anybody looked. */
    public const WITHDRAWN = 'withdrawn';

    /** @var array<string, list<string>> what can be said, by the kind of review */
    public const VERDICTS = [
        self::DUE => ['accepted', 'returned', 'refused', 'cannot_say'],
        self::SAMPLE => ['accepted', 'returned', 'cannot_say'],
        self::THIRD_LOOK => ['this_one_holds', 'the_other_holds', 'both_stand', 'cannot_say'],
        self::OUTCOME => ['came_true', 'partly', 'did_not', 'cannot_say'],
    ];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'needs' => '[]', 'findings' => '[]', 'set_aside' => '[]', 'asked_for_it' => false, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'findings' => 'array', 'set_aside' => 'array', 'asked_for_it' => 'boolean', 'given_at' => 'immutable_datetime', 'set_aside_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'office_id' => 'integer', 'order_id' => 'integer', 'deliverable_id' => 'integer', 'beside_id' => 'integer', 'reviewer_user_id' => 'integer', 'reviewer_deployment_id' => 'integer', 'answers_to' => 'integer', 'worker_id' => 'integer',
            'worker_version_id' => 'integer', 'reviewer_version_id' => 'integer', 'plan_version' => 'integer', 'lock_version' => 'integer', 'asked_by_user_id' => 'integer', 'asked_by_deployment_id' => 'integer',
        ];
    }

    public function isByAnEmployee(): bool
    {
        return $this->reviewer_deployment_id !== null;
    }

    /** @return BelongsTo<WorkforceDeliverable, $this> */
    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeliverable::class, 'deliverable_id');
    }

    /** @return BelongsTo<WorkforceDeliverable, $this> */
    public function beside(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeliverable::class, 'beside_id');
    }

    /**
     * What is looked at in the work of a personal assistant is told to its person alone.
     *
     * @param  Builder<covariant self>  $reviews
     * @return Builder<covariant self>
     */
    public function scopeSeenBy(Builder $reviews, User $reader): Builder
    {
        return $reviews->whereHas('order', static fn (Builder $its): Builder => $its->withoutGlobalScope(OfficeNeedsScope::class)->seenBy($reader));
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function reviewingEmployee(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'reviewer_deployment_id');
    }

    /** @return BelongsTo<WorkforceDeployment, $this> who made what is looked at */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'worker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answers_to')->withTrashed();
    }
}
