<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\TaxPresentation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the owner says about one company's tax. LOCAL only; never written to Odoo.
 *
 * It decides presentation and which reports are offered. It never decides a figure: where
 * the owner's statement and Odoo's record disagree, `TaxConsistency` reports the
 * disagreement and the recorded figures stand.
 */
class CompanyTaxSetting extends Model
{
    use HasFactory;

    public const REGISTERED = 'registered';

    public const NOT_REGISTERED = 'not_registered';

    public const UNKNOWN = 'unknown';

    public const STATES = [self::REGISTERED, self::NOT_REGISTERED, self::UNKNOWN];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'registered_from' => 'date',
            'registered_until' => 'date',
            'prices_include_tax' => 'boolean',
            'show_tax_columns' => 'boolean',
            'reports_visible' => 'boolean',
            'enabled_categories' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * The settings a company has, or the ones it would have — unsaved, so that reading a
     * company nobody has configured costs nothing and still answers honestly.
     */
    public static function forCompany(int $companyId): self
    {
        return self::query()->firstWhere('company_id', $companyId) ?? new self([
            'company_id' => $companyId,
            'registration_state' => self::UNKNOWN,
            'presentation' => TaxPresentation::EXCLUDING,
            'show_tax_columns' => true,
            'reports_visible' => true,
        ]);
    }

    /** Whether the company was registered on a given day, as the owner has recorded it. */
    public function registeredOn(string $date): bool
    {
        if ($this->registration_state !== self::REGISTERED) {
            return false;
        }

        if ($this->registered_from !== null && $date < $this->registered_from->toDateString()) {
            return false;
        }

        return $this->registered_until === null || $date <= $this->registered_until->toDateString();
    }
}
