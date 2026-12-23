<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\DeclaredDividend;
use App\Domain\Intelligence\Audit\DeclaredDividends;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Models\LegalGovernanceAct;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The dividends on the register of decisions of a company's legal entity.
 *
 * Here because it joins two modules that may not import each other. The entity is reached through its
 * verified link to the company, the same link that lets a reader of the company reach it. A draft is
 * no decision, and one that was taken back allows nothing.
 */
final class RecordedDividends implements DeclaredDividends
{
    public function of(int $companyId): ?array
    {
        $entities = DB::table('legal_entity_companies')
            ->where('company_id', $companyId)
            ->where('link_state', 'verified')
            ->pluck('legal_entity_id');

        if ($entities->isEmpty()) {
            return null;
        }

        $acts = DB::table('legal_governance_acts')
            ->whereIn('legal_entity_id', $entities->all())
            ->where('kind', GovernanceActKind::DIVIDEND_DECLARATION)
            ->whereIn('record_state', [LegalGovernanceAct::RECORDED, LegalGovernanceAct::SUPERSEDED])
            ->orderBy('id')
            ->selectRaw("id, record_state, superseded_by_act_id, supersedes_act_id, decided_on, particulars->>'total_amount' as amount, particulars->>'currency' as currency")
            ->get()->keyBy('id');

        return $acts
            ->filter(static fn (object $act): bool => $act->record_state === LegalGovernanceAct::RECORDED && $act->superseded_by_act_id === null && is_numeric($act->amount))
            ->map(static fn (object $act): DeclaredDividend => new DeclaredDividend(self::firstDecidedOn($act, $acts), (string) $act->amount, (string) $act->currency))
            ->values()->all();
    }

    /**
     * What was paid out under a decision that another replaced since was allowed by the first of them.
     *
     * @param  Collection<int, object>  $acts
     */
    private static function firstDecidedOn(object $act, Collection $acts): ?string
    {
        $days = [];
        $seen = [];

        for ($one = $act; $one !== null && ! isset($seen[$one->id]); $one = $acts->get((int) ($one->supersedes_act_id ?? 0))) {
            $seen[$one->id] = true;

            if ($one->decided_on === null) {
                return null;
            }

            $days[] = substr((string) $one->decided_on, 0, 10);
        }

        return min($days);
    }
}
