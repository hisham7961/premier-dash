<?php

declare(strict_types=1);

namespace App\Domain\Consolidation;

use App\Domain\Access\AuditLogger;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationGroupCompany;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Opening a group, naming it, and which companies are on its list. */
final readonly class GroupDesk
{
    /** Where a company is named, so that taking it off the list would leave something about nobody. */
    private const NAMED_IN = [
        'consolidation_members' => 'company_id',
        'consolidation_mappings' => 'company_id',
        'consolidation_adjustment_lines' => 'company_id',
        'consolidation_matches' => ['seller_company_id', 'buyer_company_id'],
        'consolidation_contacts' => 'is_company_id',
        'consolidation_run_companies' => 'company_id',
    ];

    public function __construct(private Holding $holding, private AuditLogger $audit) {}

    /**
     * @param  list<int>  $companies  with the head among them or not
     * @return array{0: ConsolidationGroup|null, 1: list<string>}
     */
    public function open(User $by, string $name, ?string $nameAr, int $head, array $companies): array
    {
        $companies = array_values(array_unique([$head, ...$companies]));

        if (! $this->holding->all($companies)) {
            return [null, ['unknown:company']];
        }

        if (count($companies) < 2) {
            return [null, ['one_company_is_no_group']];
        }

        return DB::transaction(function () use ($by, $name, $nameAr, $head, $companies): array {
            // One at a time for one head, so two people opening it together do not open two.
            DB::table('companies')->where('id', $head)->lockForUpdate()->get(['id']);

            if (DB::table('consolidation_groups')->where('company_id', $head)->whereNull('archived_at')->exists()) {
                return [null, ['head_has_a_group']];
            }

            $group = ConsolidationGroup::query()->create([
                'company_id' => $head, 'name' => $name, 'name_ar' => $nameAr, 'created_by' => $by->id,
            ]);

            foreach ($companies as $company) {
                ConsolidationGroupCompany::query()->create([
                    'consolidation_group_id' => $group->id, 'company_id' => $company, 'added_by' => $by->id,
                ]);
            }

            $this->audit->log('finance.consolidation.group_opened', $group, [], ['companies' => $companies], $by, $head);

            return [$group, []];
        });
    }

    /** @return list<string> */
    public function rename(ConsolidationGroup $group, User $by, string $name, ?string $nameAr): array
    {
        $problems = $this->holding->stopsChanging($group);

        if ($problems !== []) {
            return $problems;
        }

        $before = $group->getAttributes();
        $group->forceFill(['name' => $name, 'name_ar' => $nameAr])->save();

        if ($group->wasChanged()) {
            $this->audit->logChange('finance.consolidation.group_renamed', $group, $before, $by);
        }

        return [];
    }

    /** @return list<string> */
    public function add(ConsolidationGroup $group, User $by, int $company): array
    {
        if (! $this->holding->all([...$group->companyIds(), $company])) {
            return ['unknown:company'];
        }

        if ($group->archived_at !== null) {
            return ['group_is_put_away'];
        }

        if (in_array($company, $group->companyIds(), true)) {
            return ['already_in_the_group'];
        }

        ConsolidationGroupCompany::query()->create([
            'consolidation_group_id' => $group->id, 'company_id' => $company, 'added_by' => $by->id,
        ]);
        $this->audit->log('finance.consolidation.company_added', $group, [], ['company' => $company], $by, (int) $group->company_id);

        return [];
    }

    /** @return list<string> */
    public function remove(ConsolidationGroup $group, User $by, int $company): array
    {
        if (! $this->holding->whole($group) || ! in_array($company, $group->companyIds(), true)) {
            return ['unknown:company'];
        }

        if ($group->archived_at !== null) {
            return ['group_is_put_away'];
        }

        if ($company === (int) $group->company_id) {
            return ['head_stays'];
        }

        if ($this->isNamed($group, $company)) {
            return ['company_is_named_already'];
        }

        ConsolidationGroupCompany::query()->where('consolidation_group_id', $group->id)->where('company_id', $company)->delete();
        $this->audit->log('finance.consolidation.company_removed', $group, [], ['company' => $company], $by, (int) $group->company_id);

        return [];
    }

    /** Put away with everything in it. Nothing is deleted, and its head may have another. @return list<string> */
    public function archive(ConsolidationGroup $group, User $by): array
    {
        if (! $this->holding->whole($group)) {
            return ['unknown:consolidation_group'];
        }

        if ($group->archived_at === null) {
            $group->forceFill(['archived_at' => now()])->save();
            $this->audit->log('finance.consolidation.group_archived', $group, [], [], $by, (int) $group->company_id);
        }

        return [];
    }

    private function isNamed(ConsolidationGroup $group, int $company): bool
    {
        $of = static fn (string $documents) => DB::table($documents)->select('id')->where('consolidation_group_id', $group->id);
        $parents = [
            'consolidation_members' => ['consolidation_structure_id', $of('consolidation_structures')],
            'consolidation_mappings' => ['consolidation_chart_id', $of('consolidation_charts')],
            'consolidation_adjustment_lines' => ['consolidation_adjustment_id', $of('consolidation_adjustments')],
            'consolidation_run_companies' => ['consolidation_run_id', $of('consolidation_runs')],
            'consolidation_matches' => ['id', $of('consolidation_matches')],
            'consolidation_contacts' => ['id', $of('consolidation_contacts')],
        ];

        foreach (self::NAMED_IN as $table => $columns) {
            [$key, $own] = $parents[$table];

            foreach ((array) $columns as $column) {
                if (DB::table($table)->where($column, $company)->whereIn($key, $own)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
