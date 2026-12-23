<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tax an entity asked an authority to give back, and everything that happened to the request.
 *
 * A supplier's credit note is not one. It takes away tax a supplier charged and no authority had it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $jurisdiction_id
 * @property string $amount
 */
class LegalTaxRefundClaim extends Model
{
    use CompanyScoped;
    use FoundByGrant;
    use KeptOverOneBook;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date',
            'recorded_at' => 'datetime',
            'amount' => 'decimal:6',
        ];
    }

    /** @return HasMany<LegalTaxRefundStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(LegalTaxRefundStep::class, 'claim_id')->orderBy('id');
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

    /** @return BelongsTo<LegalCorrespondence, $this> */
    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'correspondence_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** Where it stands: the last thing that happened to it. */
    public function state(): string
    {
        return (string) $this->steps->last()?->state;
    }

    public function money(): Money
    {
        return Money::of((string) $this->amount, (string) $this->currency_code);
    }

    /** What a step says was agreed or given back, which is always in the currency of the claim. */
    public function moneyIn(LegalTaxRefundStep $step): ?Money
    {
        return $step->amount === null ? null : Money::of((string) $step->amount, (string) $this->currency_code);
    }
}
