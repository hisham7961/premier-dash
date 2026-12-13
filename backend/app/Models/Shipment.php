<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of stock.picking — incoming, outgoing and internal transfers.
 */
class Shipment extends Model
{
    use HasFactory, CompanyScoped;

    protected $table = 'shipments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'datetime',
            'date_done' => 'datetime',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
