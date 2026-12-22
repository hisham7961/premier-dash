<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Tax\TaxDomain;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One legal entity's identity *with one authority*: a VAT number, a corporate tax registration, an
 * EIN, a commercial licence.
 *
 * Different again from the entity's identity in law. One legal person can hold a VAT registration
 * and a corporate tax registration with the same UAE authority and an EIN with the IRS, each with
 * its own number, periods and start date — and §10 needs all three separately, because the
 * obligations hanging off them differ. A single `tax_number` column on the entity would collapse
 * them and quietly answer the wrong question for every entity registered more than once.
 *
 * `filing_period_days` is days rather than a named period so a jurisdiction with a 61-day cycle is
 * expressible, and is null where the cycle is event-driven or simply not researched. §9 requires
 * those to be distinguishable from annual: "no implicit conversion of unknown to not applicable."
 */
class LegalEntityRegistration extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const STATUSES = ['pending', 'active', 'suspended', 'deregistered', 'expired'];

    /**
     * The kinds seen so far. Not a CHECK constraint and not exhaustive: §6 forbids a system where
     * adding a jurisdiction means changing code, and a jurisdiction may require a registration kind
     * nobody has met. Validation warns on an unlisted kind and stores it.
     */
    public const COMMON_KINDS = [
        'vat', 'gst', 'sales_tax', 'corporate_tax', 'income_tax', 'withholding',
        'payroll', 'social_insurance', 'customs', 'excise', 'commercial_licence',
        'chamber_of_commerce', 'economic_substance', 'digital_services',
    ];

    protected $table = 'legal_entity_registrations';

    protected $guarded = ['id'];

    /** Which tax it is for follows from its kind, unless whoever recorded it said. */
    protected static function booted(): void
    {
        static::saving(static function (self $registration): void {
            $registration->tax_domain ??= TaxDomain::ofRegistration((string) $registration->kind);
        });
    }

    protected function casts(): array
    {
        return [
            'registered_on' => 'date',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'filing_period_days' => 'integer',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /** In force on a date, by the registration's own effective dates. §8's legal clock again. */
    public function scopeInForceOn(Builder $query, CarbonImmutable|string $date): Builder
    {
        $on = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return $query
            ->where(function (Builder $from) use ($on) {
                $from->whereNull('effective_from')->orWhereDate('effective_from', '<=', $on);
            })
            ->where(function (Builder $to) use ($on) {
                $to->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on);
            });
    }
}
