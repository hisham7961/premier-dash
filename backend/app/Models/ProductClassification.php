<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one market classes one product under one scheme, from a day to a day.
 *
 * It is never edited. A product classed differently from a day has a second row, a mistake is set
 * aside with what took its place, and both stay readable.
 */
class ProductClassification extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
            'set_aside_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProductComplianceProfile::class, 'product_compliance_profile_id');
    }

    /** The accepted text the class was read in. */
    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function isSetAside(): bool
    {
        return $this->set_aside_at !== null;
    }

    /** Whether it says how the product is classed on a day. A day nobody recorded is no limit. */
    public function holdsOn(CarbonImmutable $day): bool
    {
        $on = $day->toDateString();

        return ! $this->isSetAside()
            && ($this->effective_from === null || $this->effective_from->toDateString() <= $on)
            && ($this->effective_to === null || $this->effective_to->toDateString() >= $on);
    }
}
