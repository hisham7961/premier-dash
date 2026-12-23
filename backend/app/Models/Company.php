<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company discovered from res.company.
 *
 * Names, IDs, logos and currencies are always read from Odoo — never hardcoded. A company
 * added to the Odoo database later appears here after the next discovery run, with no code
 * change, and the owner can see it immediately.
 */
class Company extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_selected' => 'boolean',
            'deselected_at' => 'datetime',
            'sequence' => 'integer',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function users(): HasMany
    {
        return $this->hasMany(UserCompanyAccess::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    /**
     * What the UI shows: a local override if the owner set one, otherwise the Odoo name.
     * The override is presentation only and is never written back to Odoo.
     */
    /** One name in both languages: Odoo gives a company no other. */
    public function displayName(string $locale = 'en'): string
    {
        return $this->display_name_override ?: $this->name;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * The companies the owner has chosen to see in Premier (V3 §9, §11 step 8).
     *
     * Distinct from `active`, which mirrors Odoo's own `res.company.active` and is rewritten
     * by every sync. This one is local and the sync never touches it.
     */
    public function scopeSelected($query)
    {
        return $query->where('is_selected', true);
    }
}
