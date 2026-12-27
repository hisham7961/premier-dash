<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An amount at a bank that may not be used, as a person wrote it down: why, since when, until when, and the paper it stands in. */
class EnterpriseRestriction extends Model
{
    use LegalEntityScoped;

    public const STANDS = 'stands';

    public const ENDED = 'ended';

    public const STATES = [self::STANDS, self::ENDED];

    public const REASONS = ['pledge', 'guarantee', 'deposit', 'court', 'customers_money', 'project', 'tax', 'other'];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['from_day' => 'immutable_date', 'until_day' => 'immutable_date', 'is_left_out' => 'boolean', 'lock_version' => 'integer', 'ended_at' => 'immutable_datetime'];
    }

    /**
     * Those that hold on a day.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeHoldingOn(Builder $query, string $day): void
    {
        $query->where('state', self::STANDS)->where('from_day', '<=', $day)->where(static fn (Builder $its): Builder => $its->whereNull('until_day')->orWhere('until_day', '>=', $day));
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
