<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Mirror of uom.uom.
 *
 * Two quantities can be added only if their units share a `category_odoo_id`. Inside a category,
 * Odoo converts with the factor:
 *
 *     quantity_in_reference = quantity / factor  ==  quantity * factor_inv
 *
 * The reference unit of a category has factor 1. `reference_name` is filled by a post-sync pass
 * from the factor-1 unit in the same category, so a converted total can name what it is counted
 * in without a second join on every analytical query.
 *
 * Both ratios are Odoo's. Nothing in this application derives or adjusts them, and a unit with
 * neither a usable `factor_inv` nor a positive `factor` is treated as unconvertible rather than
 * assumed to be one.
 */
class UnitOfMeasure extends Model
{
    use HasFactory, MirrorsOdoo;

    protected $table = 'units_of_measure';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'factor' => 'decimal:12',
            'factor_inv' => 'decimal:12',
            'rounding' => 'decimal:6',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function isConvertible(): bool
    {
        return ($this->factor_inv !== null && (float) $this->factor_inv > 0.0)
            || ($this->factor !== null && (float) $this->factor > 0.0);
    }
}
