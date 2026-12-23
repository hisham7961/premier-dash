<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Access\CompanyContext;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationRun;
use Illuminate\Support\Facades\DB;

/**
 * Which companies a report is of, from what somebody chose: one, several, an Odoo account, several, or
 * the whole group.
 *
 * Every one of them has to be the reader's. A company that is not is never left out quietly, because
 * the report would then be of something other than what was asked: the question is answered as if it
 * named nothing.
 */
final readonly class Reach
{
    public function __construct(private CompanyContext $companies, private Holding $holding) {}

    /**
     * @param  list<int>  $ids  companies, or Odoo accounts
     * @return array{0: list<int>, 1: list<string>}
     */
    public function of(ConsolidationGroup $group, string $reach, array $ids): array
    {
        $listed = $group->companyIds();
        $ids = array_values(array_unique($ids));

        if ($reach === ConsolidationRun::WHOLE_GROUP) {
            return $this->held($listed, $ids === [] ? null : 'the_group_names_nothing_else');
        }

        $isOne = in_array($reach, [ConsolidationRun::ONE_COMPANY, ConsolidationRun::ONE_ACCOUNT], true);

        if ($isOne ? count($ids) !== 1 : count($ids) < 2) {
            return [[], [$isOne ? 'choose_one' : 'choose_more_than_one']];
        }

        if (in_array($reach, [ConsolidationRun::ONE_COMPANY, ConsolidationRun::COMPANIES], true)) {
            return $this->held($ids, array_diff($ids, $listed) === [] ? null : 'company_not_of_the_group');
        }

        $of = DB::table('companies')->whereIn('odoo_connection_id', $ids)->whereIn('id', $listed)->orderBy('id')
            ->pluck('odoo_connection_id', 'id')->map(intval(...))->all();
        $known = DB::table('companies')->whereIn('id', $this->companies->heldIds())->whereIn('odoo_connection_id', $ids)->distinct()->pluck('odoo_connection_id')->all();

        if (array_diff($ids, $known) !== []) {
            return [[], ['unknown:connection']];
        }

        return array_diff($ids, $of) === [] ? $this->held(array_keys($of), null) : [[], ['account_holds_none_of_the_group']];
    }

    /**
     * @param  list<int>  $companyIds
     * @return array{0: list<int>, 1: list<string>}
     */
    private function held(array $companyIds, ?string $otherwise): array
    {
        sort($companyIds);

        return match (true) {
            ! $this->holding->all($companyIds) => [[], ['unknown:company']],
            $otherwise !== null => [[], [$otherwise]],
            default => [$companyIds, []],
        };
    }
}
