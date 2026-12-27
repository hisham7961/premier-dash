<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a company wants a process to come to, with its ground and who answers for it. One that nobody else approved is none. */
class EnterpriseTarget extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::ENDED];

    /** In the middle, out of 100, out of 100, out of 100, and what one costs. */
    public const MEASURES = ['hours', 'in_time', 'done_again', 'as_meant', 'cost_each'];

    /** Those of which more is better. */
    public const AT_LEAST = ['in_time', 'as_meant'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'proposed_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'value' => 'decimal:6', 'was' => 'decimal:6', 'was_from' => 'immutable_date', 'was_to' => 'immutable_date', 'from_day' => 'immutable_date', 'until_day' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return HasMany<EnterpriseTargetException, $this> */
    public function exceptions(): HasMany
    {
        return $this->hasMany(EnterpriseTargetException::class);
    }

    public function isAtLeast(): bool
    {
        return in_array($this->measure, self::AT_LEAST, true);
    }
}
