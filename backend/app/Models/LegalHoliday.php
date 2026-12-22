<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One official holiday, and where that date was read. */
class LegalHoliday extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['observed_on' => 'immutable_date'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(LegalHolidayYear::class, 'legal_holiday_year_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }
}
