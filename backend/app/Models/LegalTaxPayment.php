<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment somebody made to an authority for one tax and one period, written down here.
 *
 * It is not the tax suppliers charged, which the books hold and a return takes off. That is a figure
 * inside what is owed; this is what was paid of it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $jurisdiction_id
 * @property string $amount
 */
class LegalTaxPayment extends Model
{
    use CompanyScoped;
    use FoundByGrant;
    use KeptOverOneBook;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date', 'paid_on' => 'date',
            'recorded_at' => 'datetime', 'withdrawn_at' => 'datetime',
            'amount' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<LegalAuthority, $this> */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** Whether something but the word of whoever recorded it shows that it was made. */
    public function hasAPaper(): bool
    {
        return $this->document_id !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('withdrawn_at');
    }

    public function money(): Money
    {
        return Money::of((string) $this->amount, (string) $this->currency_code);
    }
}
