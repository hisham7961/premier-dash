<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One kind of business a company has been told it does — V3 §15.
 *
 * The owner's declaration, not Odoo's. Nothing in the sync path writes this table, for the
 * reason the migration gives at length: a column the sync rewrites cannot hold an answer the
 * owner gave.
 *
 * @property int $id
 * @property int $company_id
 * @property string $activity
 * @property int|null $enabled_by
 */
class CompanyBusinessActivity extends Model
{
    protected $fillable = ['company_id', 'activity', 'enabled_by'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
