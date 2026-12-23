<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Models\ClosingExplanation;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * Answering for something a ledger check found that is right as it stands.
 *
 * A check that could not run cannot be explained away: there is no finding to explain, and nobody
 * knows what it would have said.
 */
final class ClosingExplanations
{
    public const EXPLAINED = 'legal.closing_finding_explained';

    private readonly ClosingGuard $guard;

    public function __construct(
        CompanyContext $companies,
        private readonly ClosingReadiness $readiness,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {
        $this->guard = new ClosingGuard($companies, $readiness);
    }

    /**
     * @param  string  $seen  digest of the finding the person was looking at
     * @return array{0: ClosingExplanation|null, 1: list<string>}
     */
    public function explain(ClosingPeriod $period, string $check, string $seen, string $explanation, User $by): array
    {
        $problems = $this->problems($period, $by);

        if (trim($explanation) === '') {
            $problems[] = 'missing:explanation';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $finding = $this->finding($period, $check);

        if ($finding === null) {
            return [null, ['unknown:finding']];
        }

        if (! hash_equals((string) $finding['finding_digest'], strtolower($seen))) {
            return [null, ['finding_changed']];
        }

        $row = ClosingExplanation::query()->updateOrCreate(
            ['closing_period_id' => $period->id, 'check_key' => $check, 'finding_digest' => $finding['finding_digest']],
            [
                'company_id' => $period->company_id,
                'explanation' => trim($explanation),
                'explained_by' => $by->id,
                'explained_at' => now(),
            ],
        );

        $this->audit->log(self::EXPLAINED, $row, [
            'closing_period_id' => (int) $period->id,
            'check' => $check,
            'finding_digest' => (string) $finding['finding_digest'],
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: (int) $period->company_id);

        return [$row, []];
    }

    /**
     * Take back the explanation of what a check finds now. The finding holds the close again.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function withdraw(ClosingPeriod $period, string $check, User $by): array
    {
        $problems = $this->problems($period, $by);

        if ($problems !== []) {
            return [false, $problems];
        }

        $id = $this->finding($period, $check)['explanation']['id'] ?? null;
        $row = $id === null ? null : ClosingExplanation::query()->where('closing_period_id', '=', $period->id)->find($id);

        if (! $row instanceof ClosingExplanation) {
            return [false, ['unknown:explanation']];
        }

        $this->audit->log(self::EXPLAINED.'_withdrawn', $row, [
            'closing_period_id' => (int) $period->id,
            'check' => $check,
            'finding_digest' => (string) $row->finding_digest,
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: (int) $period->company_id);

        $row->delete();

        return [true, []];
    }

    /** @return list<string> */
    private function problems(ClosingPeriod $period, User $by): array
    {
        $problems = $this->guard->problemsWriting($period, $by);

        // Explaining a finding means reading it, and reading it costs the financial permission.
        if (! $by->hasPermission(Permissions::FINANCE_VIEW)) {
            $problems[] = 'not_permitted';
        }

        return $problems;
    }

    /** @return array<string, mixed>|null */
    private function finding(ClosingPeriod $period, string $check): ?array
    {
        foreach ($this->readiness->for($period)['reconciliation']['findings'] as $finding) {
            if (($finding['key'] ?? null) === $check && ($finding['finding_digest'] ?? null) !== null) {
                return $finding;
            }
        }

        return null;
    }
}
