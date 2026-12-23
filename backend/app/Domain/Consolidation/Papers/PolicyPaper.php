<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationPolicy;
use Illuminate\Database\Eloquent\Model;

/** The currency of a group, which rate each class of account takes, and what is laid side by side. */
final readonly class PolicyPaper implements Paper
{
    public function model(): string
    {
        return ConsolidationPolicy::class;
    }

    public function operation(): string
    {
        return ApprovalOperation::CONSOLIDATION_POLICY_APPROVE;
    }

    public function called(): string
    {
        return 'policy';
    }

    public function refuses(ConsolidationGroup $group, array $given): array
    {
        $company = $given['rate_company_id'] ?? null;

        return match (true) {
            $given['rate_source'] === ConsolidationPolicy::ONE_COMPANYS_RATES && $company === null => ['say_whose_rates'],
            $given['rate_source'] === ConsolidationPolicy::ONE_COMPANYS_RATES && ! in_array((int) $company, $group->companyIds(), true) => ['company_not_of_the_group'],
            default => [],
        };
    }

    public function write(Model $paper, array $given): void
    {
        $one = $given['rate_source'] === ConsolidationPolicy::ONE_COMPANYS_RATES;

        $paper->fill([
            'effective_from' => $given['effective_from'],
            'note' => $given['note'] ?? null,
            'currency_code' => strtoupper((string) $given['currency_code']),
            'balances_rate' => ConsolidationPolicy::CLOSING,
            'flows_rate' => $given['flows_rate'],
            'equity_rate' => $given['equity_rate'],
            'rate_source' => $given['rate_source'],
            'rate_company_id' => $one ? (int) $given['rate_company_id'] : null,
            'period_alignment' => $given['period_alignment'],
            'minority_method' => $given['minority_method'] ?? null,
        ])->save();
        $paper->unsetRelations();
    }

    /** Nothing: whatever a draft of this can hold is a policy somebody may approve. */
    public function missing(Model $paper): array
    {
        return [];
    }

    public function payload(Model $paper): array
    {
        /** @var ConsolidationPolicy $paper */
        return [
            'group' => (int) $paper->consolidation_group_id,
            'version' => (int) $paper->version,
            'effective_from' => $paper->effective_from->toDateString(),
            'note' => $paper->note,
            'currency' => $paper->currency_code,
            'balances_rate' => $paper->balances_rate,
            'flows_rate' => $paper->flows_rate,
            'equity_rate' => $paper->equity_rate,
            'rate_source' => $paper->rate_source,
            'rate_company_id' => $paper->rate_company_id === null ? null : (int) $paper->rate_company_id,
            'period_alignment' => $paper->period_alignment,
            'minority_method' => $paper->minority_method,
        ];
    }
}
