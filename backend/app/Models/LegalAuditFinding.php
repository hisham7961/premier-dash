<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing the historical audit found, with all seven of the attributes owner §11 names.
 *
 * > *"Each finding must record its type, scope, evidence, methodology, confidence, affected periods
 * > and remediation."*
 *
 * The columns are those seven and the figures behind them, and nothing else. In particular there is
 * no `severity`: `LedgerCheck` fixes severity per check because its checks are about the ledger's
 * mechanics, where a ledger that does not balance is urgent at one entry. A historical compliance
 * finding has no such constant — a tax difference of a dinar and one of a hundred thousand are the
 * same *type* under the same rule, and a severity column would either be a figure-scaled judgement
 * (which the Data Quality Center's own docblock argues against at length) or a decoration. The
 * figures are published instead, and the reader judges.
 *
 * ## It never says what it found means
 *
 * R11.26. A finding states a condition and its evidence. Nothing in this table can hold a verdict:
 * there is no `conclusion`, no `is_violation`, no `opinion`, and `FindingType`'s vocabulary is
 * closed and contains no word that reads as an accusation. The one free-text pair —
 * `methodology` / `remediation` — is written by this platform from fixed sentences, not by a model
 * and not by a caller.
 *
 * ## `legal_audit_period_id` may be null
 *
 * Because `affected_periods` is the claim and the column is a filter. A coverage finding about the
 * eight quarters that predate the mirror belongs to all of them and to none in particular.
 */
class LegalAuditFinding extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'evidence' => 'array',
            'affected_periods' => 'array',
            'figures' => 'array',
            'rule_version_ids' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalAuditRun::class, 'legal_audit_run_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(LegalAuditPeriod::class, 'legal_audit_period_id');
    }

    /** Requests somebody recorded against this finding. Premier's own rows; see R11.25. */
    public function remediationRequests(): HasMany
    {
        return $this->hasMany(LegalAuditRemediationRequest::class, 'legal_audit_finding_id');
    }

    /**
     * The rule versions its evidence names, and the days each was read for where it says so.
     *
     * @return list<array{rule_version_id: int, from: ?string, to: ?string}>
     */
    public function rulesRead(): array
    {
        $read = [];

        foreach (is_array($this->evidence) ? $this->evidence : [] as $item) {
            foreach ($item['rules'] ?? array_map(static fn (int $id): array => ['rule_version_id' => $id], $item['rule_version_ids'] ?? []) as $rule) {
                $read[] = ['rule_version_id' => (int) $rule['rule_version_id'], 'from' => $rule['from'] ?? null, 'to' => $rule['to'] ?? null];
            }
        }

        return $read;
    }

    /** @return list<string> */
    public function affectedPeriodKeys(): array
    {
        $keys = is_array($this->affected_periods) ? $this->affected_periods : [];

        return array_values(array_map(strval(...), $keys));
    }
}
