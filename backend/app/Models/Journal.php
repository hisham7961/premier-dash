<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.journal. journal.type bank|cash identifies liquidity accounts.
 */
class Journal extends Model
{
    use HasFactory, CompanyScoped;

    protected $table = 'journals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
