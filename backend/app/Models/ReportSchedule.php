<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A standing instruction to produce a report. LOCAL only; never written to Odoo.
 *
 * It holds a question and a cadence, never an answer and never an authority: each delivery
 * revalidates the owner against the same rules a request from them would meet.
 */
class ReportSchedule extends Model
{
    use HasFactory;

    public const DAILY = Recurrence::DAILY;

    public const WEEKLY = Recurrence::WEEKLY;

    public const MONTHLY = Recurrence::MONTHLY;

    /** On the chosen day of the quarter's first month. */
    public const QUARTERLY = Recurrence::QUARTERLY;

    /** On the chosen day of January. */
    public const ANNUAL = Recurrence::ANNUAL;

    public const CADENCES = Recurrence::ALL;

    /** The cadences that name a day of the month. */
    public const ON_A_DAY_OF_THE_MONTH = [self::MONTHLY, self::QUARTERLY, self::ANNUAL];

    /** The latest day of the month a schedule may name, so every month has one. */
    public const LAST_SAFE_DAY = Recurrence::LAST_SAFE_DAY;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'definition_version' => 'integer',
            'hour' => 'integer',
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'enabled' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savedReport(): BelongsTo
    {
        return $this->belongsTo(SavedAnalysis::class, 'saved_report_id');
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /**
     * Whether this schedule's moment has come, read in business time.
     *
     * A schedule set for 07:00 means seven in the morning in Kuwait, whatever the server's
     * clock is set to. The comparison is on the hour rather than the minute because the
     * scheduler fires hourly: a schedule is due from its hour onwards, so a scheduler that
     * missed 07:00 still delivers at 08:00 instead of skipping the day.
     */
    public function isDue(?CarbonImmutable $now = null): bool
    {
        return Recurrence::isDue(
            (string) $this->cadence,
            ($now ?? CarbonImmutable::now())->timezone(BusinessTime::zone()),
            (int) $this->hour,
            $this->weekday,
            $this->day_of_month,
        );
    }

    /**
     * The name of the delivery this firing would be.
     *
     * Two firings in the same slot are the same delivery, which is how a duplicate is
     * recognised without a lock being held across the whole generation.
     */
    public function slotFor(?CarbonImmutable $now = null): string
    {
        return Recurrence::slot(
            (string) $this->cadence,
            ($now ?? CarbonImmutable::now())->timezone(BusinessTime::zone()),
        );
    }
}
