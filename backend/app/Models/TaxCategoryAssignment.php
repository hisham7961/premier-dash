<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The owner's statement that one of Odoo's taxes belongs to one reporting category.
 *
 * LOCAL only. It changes how a tax is grouped on a report and never what it came to.
 */
class TaxCategoryAssignment extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
