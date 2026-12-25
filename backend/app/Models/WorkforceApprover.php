<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\KeptInAnOffice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whom an office named to approve its employees of one field: law and tax, audit, or finance. */
class WorkforceApprover extends Model
{
    use KeptInAnOffice;

    public const LAW = 'law';

    public const AUDIT = 'audit';

    public const FINANCE = 'finance';

    /** @var list<string> */
    public const FIELDS = [self::LAW, self::AUDIT, self::FINANCE];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['office_id' => 'integer', 'user_id' => 'integer', 'named_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function namer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'named_by')->withTrashed();
    }
}
