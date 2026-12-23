<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A cost put back onto the profit, or an income left out of it, for one period of one book.
 *
 * @property int $id
 * @property int $company_id
 * @property ?string $amount null while nobody knows it, which is not the same as nought
 */
class LegalTaxAdjustment extends Model
{
    use FoundByGrant;
    use KeptOverOneBook;
    use LegalEntityScoped;

    public const ADDED_BACK = 'added_back';

    public const LEFT_OUT = 'left_out';

    public const DIRECTIONS = [self::ADDED_BACK, self::LEFT_OUT];

    protected $fillable = [
        'legal_entity_id', 'company_id', 'jurisdiction_id', 'tax_type', 'period_from', 'period_to',
        'direction', 'name', 'rule_key', 'amount', 'currency_code', 'basis', 'recorded_by', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date',
            'recorded_at' => 'datetime', 'removed_at' => 'datetime',
            'amount' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    public function money(): ?Money
    {
        return $this->amount === null ? null : Money::of((string) $this->amount, (string) $this->currency_code);
    }
}
