<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedForTheGroup;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An entry of the group's own, in no company's books.
 *
 * It counts from its day on, once somebody else approved it. It is taken back by another that turns
 * it round, and both stay.
 */
class ConsolidationAdjustment extends Model implements ReadByHolders
{
    use DecidedForTheGroup;

    /** What the group paid for a company against the net worth it had on the day it joined. */
    public const INVESTMENT = 'investment_elimination';

    /** Profit one company made on goods another still holds. */
    public const UNREALISED = 'unrealised_profit';

    /** What a company owned is worth on the day it was bought. */
    public const FAIR_VALUE = 'fair_value';

    public const KINDS = [self::INVESTMENT, self::UNREALISED, self::FAIR_VALUE, 'reclassification', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['effective_on' => 'immutable_date', 'decided_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConsolidationAdjustmentLine::class)->orderBy('position')->orderBy('id');
    }

    /** The one this takes back. */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** The one that takes this back, unless that was refused or dropped. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id')->whereNotIn('status', [self::REFUSED, self::DISCARDED]);
    }
}
