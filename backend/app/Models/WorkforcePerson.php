<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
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

    protected $attributes = ['part' => 'member', 'standing' => 'available', 'look' => '{}'];

    protected function casts(): array
    {
        return ['look' => 'array', 'standing_until' => 'immutable_datetime', 'from_on' => 'immutable_date', 'until_on' => 'immutable_date', 'user_id' => 'integer'];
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
