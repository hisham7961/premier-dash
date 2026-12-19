<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.fiscal.position — why a document was taxed the way it was.
 *
 * `foreign_vat` is the only evidence the mirror holds that the company is registered in a
 * given jurisdiction. The tax settings screen checks the owner's own answer against it and
 * says so when the two disagree, rather than silently preferring either.
 */
class FiscalPosition extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'fiscal_positions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'auto_apply' => 'boolean',
            'vat_required' => 'boolean',
            'active' => 'boolean',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
