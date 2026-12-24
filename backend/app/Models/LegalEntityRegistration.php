<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\FilingCycles;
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
 * How often the authority asks for a return is a `filing_frequency`, one of the lengths authorities
 * give, or a number of days in `filing_period_days` where it is none of them, so a cycle of 61 days can
 * be written down. Both are empty where nobody has read it anywhere, which is not a yearly return.
 * `filing_periods_from` is a day one of its periods begins. The periods of its returns are read from
 * these by {@see FilingCycles}.
 */
class LegalEntityRegistration extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const STATUSES = ['pending', 'active', 'suspended', 'deregistered', 'expired'];

    /** The kinds met so far. One outside them is stored too, and reported as unlisted. */
    public const COMMON_KINDS = LegalRegistrationKind::KNOWN;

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
            'filing_periods_from' => 'date',
            'group_registration' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function isOfATax(): bool
    {
        return LegalRegistrationKind::isTax((string) $this->kind);
    }

    public function isOfAnEmployer(): bool
    {
        return in_array($this->kind, LegalRegistrationKind::EMPLOYER, true);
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

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /** The fiscal position in the ERP whose foreign tax number bears this registration out. */
    public function fiscalPosition(): BelongsTo
    {
        return $this->belongsTo(FiscalPosition::class, 'fiscal_position_id');
    }

    /**
     * Whether this registration covered a day, by the dates recorded for it.
     *
     * The rule `CompanyTaxSetting::registeredOn()` states for a company's one tax number: not before
     * it began, not after it ended, and an end nobody recorded is one that has not come. An
     * application still pending is nobody's registration yet, whatever date is written on it.
     */
    public function coveredOn(string $date): bool
    {
        if ($this->status === 'pending') {
            return false;
        }

        $from = $this->effective_from ?? $this->registered_on;

        return ($from === null || $from->toDateString() <= $date)
            && ($this->effective_to === null || $this->effective_to->toDateString() >= $date);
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
