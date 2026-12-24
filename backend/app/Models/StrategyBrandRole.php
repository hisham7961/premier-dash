<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a company is to a brand in one country, over which days, and the paper that proves it where there is one. */
class StrategyBrandRole extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** The nearest to the brand first: the first of them that holds is the one it is called by. */
    public const ROLES = ['owner', 'own_label', 'licensee', 'agent', 'exclusive_distributor', 'distributor', 'reseller'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['valid_from' => 'immutable_date', 'valid_to' => 'immutable_date', 'withdrawn_at' => 'immutable_datetime'];
    }

    /** What nobody took back and what has not ended by that day. */
    public function scopeHoldingOn(Builder $roles, string $day): Builder
    {
        return $roles->whereNull('withdrawn_at')
            ->where(static fn (Builder $some): Builder => $some->whereNull('valid_from')->orWhere('valid_from', '<=', $day))
            ->where(static fn (Builder $some): Builder => $some->whereNull('valid_to')->orWhere('valid_to', '>=', $day));
    }

    public function isProven(): bool
    {
        return $this->legal_document_id !== null || $this->legal_entity_registration_id !== null;
    }

    /** @return array{0: string, 1: int}|null the kind of the paper that shows it, as `ProofOfARight` names it, and its number */
    public function proof(): ?array
    {
        return match (true) {
            $this->legal_document_id !== null => ['legal_document', (int) $this->legal_document_id],
            $this->legal_entity_registration_id !== null => ['legal_entity_registration', (int) $this->legal_entity_registration_id],
            default => null,
        };
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(StrategyBrand::class, 'strategy_brand_id');
    }

    public function statedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stated_by')->withTrashed();
    }

    public function withdrawnBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by')->withTrashed();
    }
}
