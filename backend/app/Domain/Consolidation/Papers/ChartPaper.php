<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\CompanyAccounts;
use App\Domain\Consolidation\Governing;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMapping;
use Illuminate\Database\Eloquent\Model;

/**
 * The group's own accounts, and where each account of each company goes.
 *
 * What is signed is every account and a digest of every placing: hundreds of placings are read on the
 * page of the chart and not in a request, and one of them changing still ends the request.
 *
 * An account that approved entries of the group stand on stays what it was when they were approved.
 * Something new takes a code of its own.
 */
final readonly class ChartPaper implements Paper
{
    public function __construct(private CompanyAccounts $accounts, private Governing $governing) {}

    public function model(): string
    {
        return ConsolidationChart::class;
    }

    public function operation(): string
    {
        return ApprovalOperation::CONSOLIDATION_CHART_APPROVE;
    }

    public function called(): string
    {
        return 'chart';
    }

    public function refuses(ConsolidationGroup $group, array $given): array
    {
        $codes = array_map(static fn (array $one): string => mb_strtolower(trim((string) $one['code'])), $given['accounts'] ?? []);

        return count($codes) === count(array_unique($codes)) ? [] : ['account_code_twice'];
    }

    /** An account that stays keeps what was placed on it. One that goes lets its placings go. */
    public function write(Model $paper, array $given): void
    {
        /** @var ConsolidationChart $paper */
        $paper->fill(['effective_from' => $given['effective_from'], 'note' => $given['note'] ?? null])->save();

        if (! array_key_exists('accounts', $given)) {
            return;
        }

        $kept = [];

        foreach (array_values($given['accounts']) as $position => $one) {
            $account = ConsolidationAccount::query()->updateOrCreate(
                ['consolidation_chart_id' => $paper->id, 'code' => trim((string) $one['code'])],
                ['name' => trim((string) $one['name']), 'name_ar' => trim((string) $one['name_ar']), 'class' => $one['class'], 'position' => $position],
            );
            $kept[] = (int) $account->id;
        }

        $paper->accounts()->whereKeyNot($kept)->delete();
        $paper->unsetRelations();
    }

    public function missing(Model $paper): array
    {
        /** @var ConsolidationChart $paper */
        $problems = $paper->accounts->isEmpty() ? ['no_account_of_the_group'] : [];
        $classes = $paper->accounts->pluck('class', 'id');

        foreach ($paper->mappings as $placed) {
            $own = $this->accounts->of((int) $placed->company_id)[(int) $placed->account_odoo_id]['class'] ?? null;

            if (! AccountClass::fits($own, (string) $classes[$placed->consolidation_account_id])) {
                $problems[] = 'placed_where_it_does_not_belong';
            }
        }

        if ($this->takesAnAccountAway($paper)) {
            $problems[] = 'an_entry_stands_on_another';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Whether an entry that counts under this version stands on an account it does not have, or has as
     * something else. One that was taken back by the day this takes effect needs no account any more.
     */
    private function takesAnAccountAway(ConsolidationChart $paper): bool
    {
        $group = (int) $paper->consolidation_group_id;
        $from = $paper->effective_from->toDateString();
        $next = $this->governing->chartsFrom($group, $from)->first(static fn (ConsolidationChart $one): bool => $one->effective_from->toDateString() > $from);
        $entries = $next === null ? $this->governing->entries($group) : $this->governing->entries($group, $next->effective_from->subDay()->toDateString());
        $gone = $entries->whereNotNull('reverses_id')->filter(static fn (ConsolidationAdjustment $one): bool => $one->effective_on->toDateString() <= $from)->pluck('reverses_id');
        $accounts = $paper->accounts->keyBy('code');

        return $entries->whereNull('reverses_id')->whereNotIn('id', $gone)->contains(
            static fn (ConsolidationAdjustment $entry): bool => $entry->lines->contains(static fn (ConsolidationAdjustmentLine $line): bool => ! $line->isOn($accounts->get($line->account_code))),
        );
    }

    public function payload(Model $paper): array
    {
        /** @var ConsolidationChart $paper */
        $codes = $paper->accounts->pluck('code', 'id');
        $placings = $paper->mappings
            ->map(static fn (ConsolidationMapping $one): array => [(int) $one->company_id, (int) $one->account_odoo_id, (string) $codes[$one->consolidation_account_id]])
            ->sort()->values()->all();

        return [
            'group' => (int) $paper->consolidation_group_id,
            'version' => (int) $paper->version,
            'effective_from' => $paper->effective_from->toDateString(),
            'note' => $paper->note,
            'accounts' => $paper->accounts->map(static fn (ConsolidationAccount $one): array => [
                'code' => $one->code, 'name' => $one->name, 'name_ar' => $one->name_ar, 'class' => $one->class,
            ])->values()->all(),
            'mappings' => ['count' => count($placings), 'digest' => ApprovalDigest::of($placings)],
        ];
    }
}
