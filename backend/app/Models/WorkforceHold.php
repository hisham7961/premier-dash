<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Workforce\Governance\Hold;
use App\Domain\Workforce\Governance\HoldBook;
use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that was put to rest: what, why, by whom, when it was asked for, when nothing of it ran any more and when
 * it was lifted. Written by {@see HoldBook} alone. The one over everything is of no office.
 */
class WorkforceHold extends Model
{
    use KeptInAnOffice;

    public const RUN = 'run';

    public const EMPLOYEE = 'employee';

    public const DEPARTMENT = 'department';

    public const SCHEDULE = 'schedule';

    public const OFFICE = 'office';

    public const BUDGET = 'budget';

    public const EVERYTHING = 'everything';

    /** From the whole to the least. @var list<string> */
    public const SCOPES = [self::EVERYTHING, self::OFFICE, self::DEPARTMENT, self::EMPLOYEE, self::SCHEDULE, self::RUN, self::BUDGET];

    /** Which column names what is stopped. @var array<string, string> */
    public const NAMED_BY = [self::RUN => 'order_id', self::EMPLOYEE => 'deployment_id', self::DEPARTMENT => 'department_id', self::SCHEDULE => 'schedule_id'];

    /** Whoever may set it may lift it. */
    public const PAUSE = 'pause';

    /** Lifted only by whoever governs or administers. */
    public const STOP = 'stop';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => self::PAUSE, 'ran' => '[]'];

    protected function casts(): array
    {
        return [
            'office_id' => 'integer', 'order_id' => 'integer', 'deployment_id' => 'integer', 'department_id' => 'integer', 'schedule_id' => 'integer',
            'ran' => 'array', 'asked_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime', 'lifted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $holds
     * @return Builder<self>
     */
    public function scopeStanding(Builder $holds): Builder
    {
        return $holds->whereNull('lifted_at');
    }

    /** What it is about, by its number; null for a whole office, its money or everything. */
    public function target(): ?int
    {
        $column = self::NAMED_BY[$this->scope] ?? null;

        return $column === null ? null : (int) $this->getAttribute($column);
    }

    public function told(): Hold
    {
        return new Hold((int) $this->id, $this->scope, $this->why, $this->asked_at, $this->asked_by === null ? null : (int) $this->asked_by);
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by')->withTrashed();
    }
}
