<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the owner says about one company's tax. LOCAL only; never written to Odoo.
 *
 * It never decides a figure: where the owner's statement and Odoo's record disagree,
 * `TaxConsistency` reports the disagreement and the recorded figures stand.
 *
 * What it does decide, and the docblock that used to be here is why this is spelled out: the
 * registration and its dates and number, which `TaxConsistency` checks against Odoo's fiscal
 * positions; `reports_visible`, which withdraws the Reports Centre's tax section when every
 * company in scope has it off and none of them has tax on record
 * (`App\Domain\Tax\TaxReportVisibility`); and
 * `enabled_categories`, which narrows the return lines a tax may be assigned
 * (`App\Domain\Tax\EnabledTaxCategories`). That is the whole list. This class used to claim
 * "it decides presentation and which reports are offered" while six of its seven editable
 * fields were read by nothing at all.
 *
 * What a row said before it was changed is kept by the database: {@see CompanyTaxSettingVersion}.
 *
 * `presentation`, `prices_include_tax`, `show_tax_columns` and `reporting_currency` are
 * **retained data, not settings**. The owner decided on 2026-12-19 to take those four controls
 * off the screen rather than implement them; the columns stay because they hold answers the
 * owner gave, and they are cast below so that a row still reads as what it is. Nothing reads
 * them, nothing writes them, and no screen offers them. Do not reintroduce one without a
 * reader — `Tests\Architecture\TaxSettingFieldsAreReadTest` will say so.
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
            'reports_visible' => 'boolean',
            'enabled_categories' => 'array',
            // Retained columns. Cast so a stored row reads as what it is; see the class docblock.
            'prices_include_tax' => 'boolean',
            'show_tax_columns' => 'boolean',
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
            // Visible, deliberately: silence is not an instruction to hide a company's figures,
            // and `TaxReportVisibility` reads an unconfigured company the same way.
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
