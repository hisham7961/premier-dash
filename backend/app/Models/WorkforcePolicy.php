<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an office forbids its employees or wants a yes for: an act, a class of data from there on, or both, in one
 * department or in all. It only ever narrows. It is ended with a reason and never rewritten.
 */
class WorkforcePolicy extends Model
{
    use KeptInAnOffice;

    public const FORBID = 'forbid';

    public const APPROVE = 'approve';

    /** @var list<string> */
    public const RULES = [self::FORBID, self::APPROVE];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'department_id' => 'integer', 'brand_id' => 'integer', 'set_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /**
     * @param  Builder<self>  $policies
     * @return Builder<self>
     */
    public function scopeInForce(Builder $policies): Builder
    {
        return $policies->whereNull('ended_at');
    }

    /** @return BelongsTo<WorkforceDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class, 'department_id');
    }

    /** @return BelongsTo<StrategyBrand, $this> it is told by its name only to whom it is open */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(StrategyBrand::class, 'brand_id');
    }

    /** @return BelongsTo<User, $this> */
    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
