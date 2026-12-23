<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Turn;
use App\Models\Concerns\WaitsForItsTurn;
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
    use WaitsForItsTurn;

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

    /** It is being made. */
    public const RUNNING = 'running';

    /** One that is still being made after this long was cut off. */
    public const CUT_OFF_AFTER_MINUTES = 30;

    /** It was begun and the process that made it was stopped. */
    public const CUT_OFF = [
        'en' => 'It stopped before it was finished.',
        'ar' => 'توقّف قبل أن يكتمل.',
    ];

    /** How often one turn is begun: a report that stops the whole run each time would keep the others from theirs. */
    public const BEGUN_AT_MOST = 2;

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
            'last_attempts' => 'integer',
        ];
    }

    /** It was begun and nobody finished it: a restart, a full memory, a power cut. */
    public function neverEnded(): bool
    {
        return $this->last_status === self::RUNNING
            && $this->last_run_at?->lessThan(now()->subMinutes(self::CUT_OFF_AFTER_MINUTES)) === true;
    }

    /** The day the last one was due, where it was made on a later one. */
    public function lateSince(): ?string
    {
        return Turn::lateSince($this->last_due_on?->toDateString(), $this->last_run_at?->toImmutable()->timezone(BusinessTime::zone()));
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
        return $this->turn($now) !== null;
    }

    /** The delivery to be made now: today's, or the last one where nobody was there to make it. */
    public function turn(?CarbonImmutable $now = null): ?Turn
    {
        return Recurrence::turn(
            (string) $this->cadence,
            ($now ?? CarbonImmutable::now())->timezone(BusinessTime::zone()),
            $this->waits_since,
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
