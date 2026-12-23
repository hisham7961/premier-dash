<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadByHolders;
use App\Models\Scopes\ConsolidationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One adding-together of books over one period, as it was worked out.
 *
 * Two kinds that are never called by one name. A combined view adds what each company has, less the
 * dealings somebody verified, and is for running the business. A formal consolidation is of the whole
 * group under an approved structure, policy and set of accounts, and there is none until all three
 * are approved.
 */
#[ScopedBy([ConsolidationScope::class])]
class ConsolidationRun extends Model implements ReadByHolders
{
    public const COMBINED = 'combined';

    public const FORMAL = 'formal';

    public const KINDS = [self::COMBINED, self::FORMAL];

    public const ONE_COMPANY = 'company';

    public const COMPANIES = 'companies';

    public const ONE_ACCOUNT = 'connection';

    public const ACCOUNTS = 'connections';

    public const WHOLE_GROUP = 'group';

    public const REACHES = [self::ONE_COMPANY, self::COMPANIES, self::ONE_ACCOUNT, self::ACCOUNTS, self::WHOLE_GROUP];

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    /** There are no figures, and the reasons are kept. */
    public const WITHHELD = 'withheld';

    public const FAILED = 'failed';

    public const STATES = [self::QUEUED, self::RUNNING, self::COMPLETED, self::WITHHELD, self::FAILED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reach_ids' => 'array',
            'period_from' => 'immutable_date',
            'period_to' => 'immutable_date',
            'withheld' => 'array',
            'totals' => 'array',
            'reconciliation' => 'array',
            'coverage' => 'array',
            'is_complete' => 'boolean',
            'is_reconciled' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** Every company added into it, because a total less what a reader knows is the books of the rest. */
    public function whereHeld(Builder $records, array $held): void
    {
        $records->whereIn('consolidation_runs.id', ConsolidationScope::whole('consolidation_run_companies', 'consolidation_run_id', $held));
    }

    public function isFormal(): bool
    {
        return $this->kind === self::FORMAL;
    }

    public function isOver(): bool
    {
        return ! in_array($this->state, [self::QUEUED, self::RUNNING], true);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ConsolidationGroup::class, 'consolidation_group_id');
    }

    public function companies(): HasMany
    {
        return $this->hasMany(ConsolidationRunCompany::class)->orderBy('id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ConsolidationRunRate::class)->orderBy('company_id')->orderBy('basis')->orderBy('period');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConsolidationRunLine::class)->orderBy('position');
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(ConsolidationStructure::class, 'consolidation_structure_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ConsolidationPolicy::class, 'consolidation_policy_id');
    }

    public function chart(): BelongsTo
    {
        return $this->belongsTo(ConsolidationChart::class, 'consolidation_chart_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }
}
