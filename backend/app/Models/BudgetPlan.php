<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recurring budget — V3 §37's "recurring monthly budgets and annual plans".
 *
 * LOCAL management planning. Never written to Odoo, and never added to an accounting figure.
 *
 * `CompanyScoped` and not a remembered `whereIn`: a plan belongs to one company, and isolation
 * that depends on every future query remembering to filter is isolation that will eventually be
 * forgotten. The sync engine has no business here at all, so nothing ever opts out.
 */
class BudgetPlan extends Model
{
    use CompanyScoped;
    use HasFactory;

    public const CADENCE_MONTHLY = 'monthly';

    public const CADENCE_ANNUAL = 'annual';

    /** @var list<string> */
    public const CADENCES = [self::CADENCE_MONTHLY, self::CADENCE_ANNUAL];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'amount' => 'decimal:6',
            'alert_at_percent' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * What each month of this plan is worth.
     *
     * An annual plan divides its total by twelve; the remainder lands on December rather than
     * being dropped, so the twelve months add back to the year exactly. A monthly plan's amount
     * is already the monthly figure.
     *
     * Returned as decimal strings and never as floats: `FinancialEngineTest` forbids a float
     * anywhere near money, and twelfths of a dinar are precisely where one would do damage.
     *
     * @return list<string> twelve amounts, January first
     */
    public function monthlyAmounts(): array
    {
        $amount = BigDecimal::of((string) $this->amount);

        if ($this->cadence === self::CADENCE_MONTHLY) {
            return array_fill(0, 12, (string) $amount);
        }

        $each = $amount->dividedBy(12, 6, RoundingMode::Down);
        $months = array_fill(0, 11, (string) $each);
        $months[] = (string) $amount->minus($each->multipliedBy(11));

        return $months;
    }
}
