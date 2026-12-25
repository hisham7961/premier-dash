<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How the office of a group divides what it spent among its companies, from a day on. Only added to: what was spent
 * before keeps the division of its day. It is told in the office of the group and nowhere else.
 */
class WorkforceCostShare extends Model
{
    use KeptInAnOffice;

    public const UNDIVIDED = 'undivided';

    public const EQUAL = 'equal';

    public const BY_PARTS = 'by_parts';

    /** @var list<string> */
    public const WAYS = [self::UNDIVIDED, self::EQUAL, self::BY_PARTS];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'version' => 'integer', 'parts' => 'array', 'from_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
