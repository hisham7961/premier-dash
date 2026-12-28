<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\LegalEntityScoped;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where a budget was seen to go on one day. It never takes the place of what was approved. */
class BudgetOutlook extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return BelongsTo<BudgetVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'budget_version_id');
    }

    /** @return HasMany<BudgetOutlookPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(BudgetOutlookPeriod::class, 'budget_outlook_id')->orderBy('period_start');
    }

    /** @return BelongsTo<User, $this> */
    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }

    /** What it said the whole would come to. Null where one of its periods was not known. */
    public function total(): ?Money
    {
        return $this->periods->contains(static fn (BudgetOutlookPeriod $one): bool => $one->amount === null) ? null
            : Money::of($this->periods->reduce(static fn (BigDecimal $sum, BudgetOutlookPeriod $one): BigDecimal => $sum->plus((string) $one->amount), BigDecimal::zero()), trim($this->currency_code));
    }

    protected function casts(): array
    {
        return ['made_on' => 'immutable_date:Y-m-d', 'made_at' => 'immutable_datetime'];
    }
}
