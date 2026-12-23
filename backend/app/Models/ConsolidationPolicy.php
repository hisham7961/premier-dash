<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedForTheGroup;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a group's figures are worked out from a day on: its currency, which rate each class of account
 * takes and from whose table, which periods are laid side by side, and how the share of outside owners
 * is measured.
 */
class ConsolidationPolicy extends Model implements ReadByHolders
{
    use DecidedForTheGroup;

    public const CLOSING = 'closing';

    public const MONTHLY_AVERAGE = 'monthly_average';

    public const TRANSACTION_DATE = 'transaction_date';

    public const BALANCES_RATES = [self::CLOSING];

    public const FLOWS_RATES = [self::MONTHLY_AVERAGE, self::TRANSACTION_DATE];

    public const EQUITY_RATES = [self::TRANSACTION_DATE, self::CLOSING];

    /** Each company's own Odoo account says what its currency was worth. */
    public const OWN_RATES = 'own';

    /** One named company's table serves all of them. */
    public const ONE_COMPANYS_RATES = 'company';

    public const RATE_SOURCES = [self::OWN_RATES, self::ONE_COMPANYS_RATES];

    /** Every company over the dates asked for, whenever its year ends. */
    public const SAME_DATES = 'same_dates';

    /** Only companies whose year ends on the same day are added together. */
    public const SAME_YEAR_END = 'same_year_end';

    public const ALIGNMENTS = [self::SAME_DATES, self::SAME_YEAR_END];

    /** The share of outside owners is their part of the company's own net worth. */
    public const SHARE_OF_NET_ASSETS = 'share_of_net_assets';

    public const MINORITY_METHODS = [self::SHARE_OF_NET_ASSETS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'decided_at' => 'datetime'];
    }

    public function rateCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'rate_company_id');
    }
}
