<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mirror of account.journal. journal.type bank|cash identifies liquidity accounts.
 */
class Journal extends Model
{
    use CompanyScoped, HasFactory;

    /** Odoo's own kinds of journal. */
    public const TYPES = ['sale', 'purchase', 'bank', 'cash', 'credit', 'general'];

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

    /** @return array{en: string, ar: string} */
    public static function describeType(?string $type): array
    {
        return match ($type) {
            'sale' => ['en' => 'Sales', 'ar' => 'المبيعات'],
            'purchase' => ['en' => 'Purchases', 'ar' => 'المشتريات'],
            'bank' => ['en' => 'Bank', 'ar' => 'البنك'],
            'cash' => ['en' => 'Cash', 'ar' => 'الصندوق'],
            'credit' => ['en' => 'Credit card', 'ar' => 'بطاقة ائتمان'],
            'general' => ['en' => 'General', 'ar' => 'عام'],
            default => ['en' => 'Not recorded', 'ar' => 'غير مسجَّل'],
        };
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
