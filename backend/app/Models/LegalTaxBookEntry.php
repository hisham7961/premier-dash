<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which entry of the books a tax of one period already is, as a person said.
 *
 * @property int $id
 * @property int $company_id
 * @property int $jurisdiction_id
 * @property int $odoo_connection_id
 * @property int $move_odoo_id
 * @property string $number
 */
class LegalTaxBookEntry extends Model
{
    use CompanyScoped;
    use FoundByGrant;
    use LegalEntityScoped;

    /** Nothing shows yet that the entry is this tax, so it counts for nothing. */
    public const WAITING = 'waiting';

    public const STANDS = 'stands';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'recorded_at' => 'datetime', 'withdrawn_at' => 'datetime', 'settled_at' => 'datetime', 'share' => 'decimal:6'];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function counts(): bool
    {
        return $this->state === self::STANDS;
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('withdrawn_at');
    }

    /** @return array{id: int, number: string, share: ?string, waits: bool, recorded_by: ?string, recorded_at: string} */
    public function named(): array
    {
        return [
            'id' => (int) $this->id,
            'number' => (string) $this->number,
            // How much of the entry this tax is, where somebody said so.
            'share' => $this->share === null ? null : (string) $this->share,
            'waits' => ! $this->counts(),
            'recorded_by' => $this->recorder?->signInLabel(),
            'recorded_at' => $this->recorded_at->toIso8601String(),
        ];
    }
}
