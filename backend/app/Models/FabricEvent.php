<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something that happened in a company, told once: codes, numbers and moments, never the words of whoever told it. It is written and never changed. */
class FabricEvent extends Model
{
    use LegalEntityScoped;

    public const INFO = 'info';

    public const NOTICE = 'notice';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    /** From the mildest to the worst. */
    public const SEVERITIES = [self::INFO, self::NOTICE, self::WARNING, self::CRITICAL];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'connect_source_id' => 'integer', 'fabric_record_id' => 'integer', 'facts' => 'array', 'occurred_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime'];
    }

    /** Whether it is at least as grave as this. */
    public function isFrom(string $severity): bool
    {
        return array_search($this->severity, self::SEVERITIES, true) >= array_search($severity, self::SEVERITIES, true);
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return HasMany<FabricEventTurn, $this> */
    public function turns(): HasMany
    {
        return $this->hasMany(FabricEventTurn::class);
    }
}
