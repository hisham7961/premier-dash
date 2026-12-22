<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something one pass found, by its kind, how many of it, and which records.
 *
 * Never a figure and never a name: those stay on the records, where their own permissions are.
 */
class LegalMonitoringFinding extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $attributes = ['how_many' => 1, 'about' => '[]'];

    protected function casts(): array
    {
        return ['how_many' => 'integer', 'about' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalMonitoringRun::class, 'legal_monitoring_run_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
