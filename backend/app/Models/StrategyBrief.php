<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Strategy\Office\BriefKinds;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What was told about a company for a span of days, as it was known when it was written.
 *
 * It holds everything whoever may read all of it would see. What a reader gets of it is said by
 * `Office\BriefReader` alone, and no answer takes `sections` or `charts` from here.
 *
 * @property list<array<string, mixed>> $sections
 * @property list<array<string, mixed>> $charts
 * @property array<string, mixed> $coverage
 */
class StrategyBrief extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const BY_SCHEDULE = 'schedule';

    public const BY_A_PERSON = 'person';

    public const BY_AN_EVENT = 'event';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['sections', 'charts', 'digest'];

    protected function casts(): array
    {
        return [
            'edition' => 'integer', 'days_from' => 'immutable_date', 'days_to' => 'immutable_date', 'sections' => 'array', 'charts' => 'array',
            'coverage' => 'array', 'made_at' => 'immutable_datetime',
        ];
    }

    public function isOfAnEvent(): bool
    {
        return $this->kind === BriefKinds::EVENT;
    }

    /** @return HasMany<StrategyBriefMark, $this> */
    public function marks(): HasMany
    {
        return $this->hasMany(StrategyBriefMark::class, 'brief_id');
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
