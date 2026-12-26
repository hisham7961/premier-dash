<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One figure as a report told it, with the version of its rule, who was believed for it and up to where each was read. It
 * stays as it is whatever comes in later, and goes with the file it is about.
 */
class FabricToldFigure extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $attributes = ['spoke' => '[]', 'seen_to' => '{}'];

    protected function casts(): array
    {
        return ['from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'told' => 'array', 'spoke' => 'array', 'seen_to' => 'array', 'made_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ReportExport, $this> */
    public function reportExport(): BelongsTo
    {
        return $this->belongsTo(ReportExport::class);
    }
}
