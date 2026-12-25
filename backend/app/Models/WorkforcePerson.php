<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person as a colleague in one office: their part, their title there, and the standing they set themselves. It
 * is no account and gives no right: whether they may enter is asked of their grants.
 */
class WorkforcePerson extends Model
{
    use KeptInAnOffice;

    protected $table = 'workforce_people';

    /** @var list<string> */
    public const PARTS = ['manager', 'reviewer', 'member', 'expert'];

    /** @var list<string> */
    public const STANDINGS = ['available', 'busy', 'away', 'off'];

    protected $guarded = ['id'];

    protected $attributes = ['lock_version' => 1, 'part' => 'member', 'standing' => 'available', 'look' => '{}'];

    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'look' => 'array', 'standing_until' => 'immutable_datetime', 'standing_at' => 'immutable_datetime', 'from_on' => 'immutable_date', 'until_on' => 'immutable_date', 'user_id' => 'integer'];
    }

    /**
     * How they said they stand, or null where they never said. After the moment they named they are back, by their
     * own word.
     */
    public function standsAs(): ?string
    {
        return match (true) {
            $this->standing_at === null => null,
            $this->standing_until !== null && $this->standing_until->isPast() => 'available',
            default => $this->standing,
        };
    }

    /** Whether they are a colleague on a day of the office. */
    public function isHereOn(string $day): bool
    {
        return ($this->from_on === null || $this->from_on->toDateString() <= $day) && ($this->until_on === null || $this->until_on->toDateString() >= $day);
    }

    /** Whether their last day was before this one. Whoever is yet to begin has not left. */
    public function hasLeftBy(string $day): bool
    {
        return $this->until_on !== null && $this->until_on->toDateString() < $day;
    }

    /** @return Builder<WorkforceDeployment> the assistant that works for them alone */
    public function assistants(): Builder
    {
        return WorkforceDeployment::query()->where('office_id', $this->office_id)->where('state', '<>', WorkforceDeployment::RETIRED)
            ->whereIn('employee_id', WorkforceEmployee::query()->whateverTheOffice()->where('for_user_id', $this->user_id)->select('id'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id')->withTrashed();
    }

    /** @return BelongsTo<WorkforceDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(WorkforceDepartment::class, 'department_id');
    }
}
