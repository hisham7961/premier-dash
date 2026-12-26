<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permissions lent to an employee beside its terms: for one purpose, perhaps for one piece of work, until a moment,
 * given by a person who holds them. Written by `Governance\GrantDesk`.
 */
class WorkforceGrant extends Model
{
    use KeptInAnOffice;

    public const ASKED = 'asked';

    public const IN_FORCE = 'in_force';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const TAKEN_BACK = 'taken_back';

    /** What one in force is called once its time is over. It is not kept: the clock says it. */
    public const RAN_OUT = 'ran_out';

    /** @var list<string> */
    public const STATES = [self::ASKED, self::IN_FORCE, self::REFUSED, self::WITHDRAWN, self::TAKEN_BACK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::ASKED, 'acts' => '[]', 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'deployment_id' => 'integer', 'order_id' => 'integer', 'approval_id' => 'integer', 'asked_by' => 'integer', 'given_by' => 'integer', 'lock_version' => 'integer',
            'permissions' => 'array', 'acts' => 'array', 'fields' => 'array', 'ends_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    public function stateNow(): string
    {
        return $this->state === self::IN_FORCE && ! $this->ends_at->isFuture() ? self::RAN_OUT : $this->state;
    }

    /**
     * @param  Builder<self>  $grants
     * @return Builder<self>
     */
    public function scopeInForce(Builder $grants): Builder
    {
        return $grants->where('state', self::IN_FORCE)->where('ends_at', '>', now());
    }

    /**
     * Asked for, or in force.
     *
     * @param  Builder<self>  $grants
     * @return Builder<self>
     */
    public function scopeOpen(Builder $grants): Builder
    {
        return $grants->where(static fn (Builder $either): Builder => $either->where('state', self::ASKED)->orWhere(static fn (Builder $now): Builder => $now->inForce()));
    }

    /** @return BelongsTo<WorkforceDeployment, $this> */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(WorkforceDeployment::class, 'deployment_id');
    }

    /** @return BelongsTo<WorkforceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkforceOrder::class, 'order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
