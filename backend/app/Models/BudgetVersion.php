<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of the budget of a year. A draft may be written on; what was asked for or approved stays as it is, and the
 * database holds that. Another version of the same budget has the same `series`.
 */
class BudgetVersion extends Model
{
    use LegalEntityScoped;

    public const DRAFT = 'draft';

    public const ASKED = 'asked';

    public const APPROVED = 'approved';

    public const REPLACED = 'replaced';

    public const STATES = [self::DRAFT, self::ASKED, self::APPROVED, self::REPLACED];

    public const PLANNED = 'planned';

    /** It stood on the page of budgets before anybody made another version of it, and nobody approved it. */
    public const WAS_THERE = 'was_there';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'covers' => 'array', 'rates' => 'array', 'ground' => 'array', 'writers' => 'array', 'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d', 'holds_from' => 'immutable_date:Y-m-d',
            'with_tax' => 'boolean', 'minds_the_pace' => 'boolean', 'alert_at_percent' => 'integer', 'total' => 'decimal:6', 'lock_version' => 'integer', 'approval_id' => 'integer', 'company_id' => 'integer',
            'asked_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'replaced_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<BudgetVersionPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(BudgetVersionPeriod::class)->orderBy('period_start');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writtenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
