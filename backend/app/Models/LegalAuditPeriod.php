<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One period's verdict in one sweep — the resumable unit, and the coverage record — V4 §11.
 *
 * Three states, and the third is why this is a row rather than a flag.
 *
 * | State | Means | What a reader must never read it as |
 * |---|---|---|
 * | `not_attempted` | nobody has reached it | clean |
 * | `examined` | it was judged, against the versions named on the row | — |
 * | `not_checked` | it could not be judged, and the row says why | clean |
 *
 * §35: *"unknown is not compliant and missing is not zero"*. A sweep that wrote a row only once it
 * had an answer would have no way to say "we never got there", and a run abandoned at year three of
 * six would present years four to six as a period with nothing wrong. So every period is written
 * when the run opens and promoted as a pass reaches it, and the database refuses an unreached row
 * that carries a result.
 *
 * ## The rule versions are on the period, not only on the findings
 *
 * R11.21 asks a historical conclusion to be reproducible. The conclusion "2024 Q2 was examined
 * against version 41 and nothing was found" needs the version as much as a finding does — more,
 * arguably, because an agreement nobody can reproduce is the one people act on without checking.
 * `rules_resolved_on` is the first date the rules were read at, which is the period's own first day
 * and not today's. A version that took over later in the period is named beside it, and decided the
 * sales from its own start.
 *
 * `compared` holds what was set beside what where that is more than one figure: each duty of a year, or
 * the tax of each company. Rows, days and codes, and never an amount.
 */
class LegalAuditPeriod extends Model
{
    use LegalEntityScoped;

    /** Enumerated when the run opened; nobody has reached it. Never clean. */
    public const NOT_ATTEMPTED = 'not_attempted';

    /** Judged, against the rule versions named on this row. */
    public const EXAMINED = 'examined';

    /** It could not be judged, and `reason` says why. Never clean. */
    public const NOT_CHECKED = 'not_checked';

    /** @var list<string> */
    public const STATES = [self::NOT_ATTEMPTED, self::EXAMINED, self::NOT_CHECKED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'rules_resolved_on' => 'date',
            'rule_version_ids' => 'array',
            'compared' => 'array',
            'settled_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalAuditRun::class, 'legal_audit_run_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(LegalAuditFinding::class, 'legal_audit_period_id');
    }

    public function wasExamined(): bool
    {
        return $this->state === self::EXAMINED;
    }

    /** @return list<int> */
    public function ruleVersionIds(): array
    {
        $ids = is_array($this->rule_version_ids) ? $this->rule_version_ids : [];

        return array_values(array_map(intval(...), $ids));
    }
}
