<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One pass over one legal entity for one subject, and what it found.
 *
 * One row per entity, subject and slot, so a pass that is started twice finds the row and stops. A
 * pass that did not run says why, because a night nothing was looked at must not read as a night
 * nothing was wrong.
 */
class LegalMonitoringRun extends Model
{
    use LegalEntityScoped;

    /** The subject of a pass started by a rule, a source or a fact that moved. */
    public const RE_EVALUATION = 're_evaluation';

    /** One turn of a piece of work somebody set to come round again. */
    public const STANDING_TASK = 'standing_task';

    /** Duties of periods that were over before anybody looked, asked for once by the law of then. */
    public const LOOK_BACK = 'look_back';

    public const BY_SCHEDULE = 'schedule';

    public const BY_RULE = 'rule_change';

    public const BY_SOURCE = 'source_change';

    public const BY_FACT = 'fact_change';

    public const BY_DAYS_OFF = 'days_off_change';

    public const BY_REQUEST = 'asked';

    public const CAUSES = [self::BY_SCHEDULE, self::BY_RULE, self::BY_SOURCE, self::BY_FACT, self::BY_DAYS_OFF, self::BY_REQUEST];

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const FAILED = 'failed';

    public const REFUSED = 'refused';

    public const STATES = [self::RUNNING, self::FINISHED, self::FAILED, self::REFUSED];

    public const RESEARCH_OFF = 'off';

    public const RESEARCH_NOT_NEEDED = 'not_needed';

    public const RESEARCH_DONE = 'done';

    public const RESEARCH_AT_THE_CEILING = 'stopped_at_the_ceiling';

    public const RESEARCH_UNAVAILABLE = 'unavailable';

    public const RESEARCH = [
        self::RESEARCH_OFF, self::RESEARCH_NOT_NEEDED, self::RESEARCH_DONE, self::RESEARCH_AT_THE_CEILING, self::RESEARCH_UNAVAILABLE,
    ];

    protected $guarded = ['id'];

    protected $attributes = [
        'found' => 0, 'touched' => '[]', 'research' => self::RESEARCH_OFF,
        'company_ids' => '[]', 'read_own_entries' => false, 'left_out' => '[]', 'not_looked' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'touched' => 'array',
            'company_ids' => 'array',
            'read_own_entries' => 'boolean',
            'left_out' => 'array',
            'not_looked' => 'array',
            'found' => 'integer',
            'looked_from' => 'date',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /**
     * The latest look at each of these subjects for one entity, one that failed included.
     *
     * @param  list<string>  $subjects
     */
    public function scopeLatestOfEach(Builder $query, int $legalEntityId, array $subjects): Builder
    {
        return $query->whereIn('id', self::query()
            ->where('legal_entity_id', $legalEntityId)
            ->whereIn('subject', $subjects)
            ->selectRaw('distinct on (subject) id')
            ->orderBy('subject')->orderByDesc('started_at')->orderByDesc('id'));
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(LegalMonitoringFinding::class);
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(LegalSourceChange::class, 'legal_source_change_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }
}
