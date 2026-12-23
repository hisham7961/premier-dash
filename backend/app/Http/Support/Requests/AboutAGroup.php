<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ConsolidationGroup;

/**
 * What is asked where the books of several companies are added together: who belongs, by which policy,
 * on which accounts, and what the group enters itself.
 *
 * Whoever may read one of these holds every company of the group, which is what being told of it takes.
 */
final class AboutAGroup implements SaysWhatIsAsked
{
    private const WORDS = 'consolidation.words.';

    public function say(Approval $request, array $asked, Said $said): void
    {
        $group = ConsolidationGroup::query()->find($request->consolidation_group_id);

        $said->words('group', $group === null ? null : ['en' => $group->name('en'), 'ar' => $group->name('ar')], $group === null ? null : '/finance/consolidation/'.$group->id);

        match ((string) $request->operation) {
            ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => $this->structure($asked, $said),
            ApprovalOperation::CONSOLIDATION_POLICY_APPROVE => $this->policy($asked, $said),
            ApprovalOperation::CONSOLIDATION_CHART_APPROVE => $this->chart($asked, $said),
            ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => $this->entry($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function structure(array $asked, Said $said): void
    {
        $this->version($asked, $said)
            ->items('group_members', array_map(fn (mixed $one): array => $this->member((array) $one, $said), (array) ($asked['members'] ?? [])))
            ->items('one_company_twice', array_map(fn (mixed $one): array => $this->ruling((array) $one, $said), (array) ($asked['rulings'] ?? [])))
            ->typed('note', $asked['note'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function policy(array $asked, Said $said): void
    {
        $this->version($asked, $said)
            ->typed('group_currency', $asked['currency'] ?? null)
            ->from('balances_at', self::WORDS.'balances_rate', $asked['balances_rate'] ?? null)
            ->from('results_at', self::WORDS.'flows_rate', $asked['flows_rate'] ?? null)
            ->from('equity_at', self::WORDS.'equity_rate', $asked['equity_rate'] ?? null)
            ->from('rates_from', self::WORDS.'rate_source', $asked['rate_source'] ?? null)
            ->typed('rates_of', $said->companyNamed($asked['rate_company_id'] ?? null))
            ->from('years', self::WORDS.'period_alignment', $asked['period_alignment'] ?? null)
            ->from('others_share', self::WORDS.'minority_method', $asked['minority_method'] ?? 'none')
            ->typed('note', $asked['note'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function chart(array $asked, Said $said): void
    {
        $this->version($asked, $said)
            ->items('group_accounts', array_map(static function (mixed $one): array {
                $one = (array) $one;

                return ['en' => $one['code'].' '.$one['name'], 'ar' => $one['code'].' '.$one['name_ar']];
            }, (array) ($asked['accounts'] ?? [])))
            ->count('accounts_placed', $asked['mappings']['count'] ?? null)
            ->typed('note', $asked['note'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function entry(array $asked, Said $said): void
    {
        $currency = (string) ($asked['currency'] ?? '');

        $said->typed('entry_number', $asked['number'] ?? null)
            ->from('kind', self::WORDS.'entry_kind', $asked['kind'] ?? null)
            ->day('counts_from', $asked['effective_on'] ?? null)
            ->typed('reverses_entry', $asked['reverses'] ?? null)
            ->items('entry_lines', array_map(function (mixed $one) use ($said, $currency): array {
                $one = (array) $one;
                $side = ($one['debit'] ?? '0') !== '0' && (string) ($one['debit'] ?? '') !== '' ? 'debit' : 'credit';

                return Said::both('entry_line_'.$side, [
                    'account' => (string) ($one['account_code'] ?? ''),
                    'amount' => trim((string) ($one[$side] ?? '').' '.$currency),
                    'company' => ($company = $said->companyNamed($one['company_id'] ?? null)) === null ? '' : ' ('.$company.')',
                ]);
            }, (array) ($asked['lines'] ?? [])))
            ->typed('why', $asked['reason'] ?? null)
            ->typed('evidence', $asked['evidence'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function version(array $asked, Said $said): Said
    {
        return $said->typed('version', $asked['version'] ?? null)->days('in_force', $asked['effective_from'] ?? null, null);
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array{en: string, ar: string}
     */
    private function member(array $one, Said $said): array
    {
        return Said::both('group_member', [
            'company' => (string) ($said->companyNamed($one['company_id'] ?? null) ?? ''),
            'share' => (string) ($one['ownership'] ?? ''),
            'control' => Said::listed(self::WORDS.'control', (string) ($one['control'] ?? '')),
            'method' => Said::listed(self::WORDS.'method', (string) ($one['method'] ?? '')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array{en: string, ar: string}
     */
    private function ruling(array $one, Said $said): array
    {
        return Said::both(($one['verdict'] ?? null) === 'same' ? 'one_company' : 'two_companies', [
            'first' => (string) ($said->companyNamed($one['company_id'] ?? null) ?? ''),
            'second' => (string) ($said->companyNamed($one['other_company_id'] ?? null) ?? ''),
            'counts' => (string) ($said->companyNamed($one['counts_company_id'] ?? null) ?? ''),
        ]);
    }
}
