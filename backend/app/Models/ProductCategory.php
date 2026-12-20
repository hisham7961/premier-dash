<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ConnectionScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Mirror of product.category.
 *
 * No `company_id`: Odoo keeps a category once per database and attributes it to no company, so
 * the Odoo account it was read from is the whole of its scope. `ConnectionScoped` is therefore
 * what `CompanyScoped` is for every other mirror here, and it is not optional — without it every
 * connected account's categories were readable by any caller, which is how the budget subject
 * picker came to list and store a category from an account the reader holds no company in.
 */
class ProductCategory extends Model
{
    use ConnectionScoped;
    use HasFactory;

    protected $table = 'product_categories';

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
}
