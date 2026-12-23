<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Governing;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationGroup;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * An entry of the group's own: balanced, with its reason and what it rests on, in the currency of the
 * group and on the group's accounts. It is in no company's books and nothing sends it there.
 */
final readonly class EntryPaper implements Paper
{
    public function __construct(private Governing $governing) {}

    public function model(): string
    {
        return ConsolidationAdjustment::class;
    }

    public function operation(): string
    {
        return ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE;
    }

    public function called(): string
    {
        return 'entry';
    }

    public function refuses(ConsolidationGroup $group, array $given): array
    {
        $today = BusinessTime::today()->toDateString();
        $policy = $this->governing->policy((int) $group->id, $today);
        $chart = $this->governing->chart((int) $group->id, $today);

        if ($policy === null || $chart === null) {
            return array_values(array_filter([$policy === null ? 'no_policy_in_force' : null, $chart === null ? 'no_accounts_in_force' : null]));
        }

        $codes = $chart->accounts->pluck('code')->all();
        $listed = $group->companyIds();
        $debit = $credit = BigDecimal::zero();
        $problems = [];

        foreach ($given['lines'] as $one) {
            [$owed, $had] = [BigDecimal::of((string) ($one['debit'] ?? '0')), BigDecimal::of((string) ($one['credit'] ?? '0'))];
            $debit = $debit->plus($owed);
            $credit = $credit->plus($had);
            $problems[] = match (true) {
                ! in_array($one['account_code'], $codes, true) => 'unknown:account',
                ($one['company_id'] ?? null) !== null && ! in_array((int) $one['company_id'], $listed, true) => 'company_not_of_the_group',
                $owed->isZero() === $had->isZero() => 'a_line_has_one_side',
                default => null,
            };
        }

        if (! $debit->isEqualTo($credit)) {
            $problems[] = 'entry_does_not_balance';
        }

        if ($given['kind'] === ConsolidationAdjustment::INVESTMENT
            && array_filter(array_column($given['lines'], 'company_id'), static fn (mixed $company): bool => $company !== null) === []) {
            $problems[] = 'say_whose_net_worth';
        }

        return array_values(array_unique(array_filter($problems)));
    }

    public function write(Model $paper, array $given): void
    {
        /** @var ConsolidationAdjustment $paper */
        $today = BusinessTime::today()->toDateString();
        $group = (int) $paper->consolidation_group_id;
        $classes = $this->governing->chart($group, $today)?->accounts->pluck('class', 'code') ?? collect();

        $paper->fill([
            'kind' => $given['kind'],
            'effective_on' => $given['effective_on'],
            'currency_code' => (string) $this->governing->policy($group, $today)?->currency_code,
            'reason' => trim((string) $given['reason']),
            'evidence' => trim((string) $given['evidence']),
        ])->save();
        $paper->lines()->delete();

        foreach (array_values($given['lines']) as $position => $one) {
            ConsolidationAdjustmentLine::query()->create([
                'consolidation_adjustment_id' => $paper->id,
                'account_code' => $one['account_code'],
                'account_class' => $classes[$one['account_code']] ?? ConsolidationAccount::ASSET,
                'company_id' => ($one['company_id'] ?? null) === null ? null : (int) $one['company_id'],
                'debit' => (string) ($one['debit'] ?? '0'),
                'credit' => (string) ($one['credit'] ?? '0'),
                'description' => $one['description'] ?? null,
                'position' => $position,
            ]);
        }

        $paper->unsetRelations();
    }

    public function missing(Model $paper): array
    {
        /** @var ConsolidationAdjustment $paper */
        $debit = $credit = BigDecimal::zero();

        foreach ($paper->lines as $line) {
            $debit = $debit->plus((string) $line->debit);
            $credit = $credit->plus((string) $line->credit);
        }

        $currency = $this->governing->policy((int) $paper->consolidation_group_id, BusinessTime::today()->toDateString())?->currency_code;

        return array_values(array_filter([
            $paper->lines->count() < 2 || ! $debit->isEqualTo($credit) ? 'entry_does_not_balance' : null,
            $currency !== $paper->currency_code ? 'entry_is_in_another_currency' : null,
            $paper->reverses_id !== null && ! $paper->reverses?->isApproved() ? 'what_it_reverses_is_not_in_force' : null,
            $paper->reverses !== null && self::written(self::stated($paper)) !== self::written(self::turned($paper->reverses)) ? 'it_does_not_turn_it_round' : null,
        ]));
    }

    /**
     * The lines of an entry with both sides changed over, as they would be sent.
     *
     * @return list<array{account_code: string, company_id: int|null, debit: string, credit: string, description: string|null}>
     */
    public static function turned(ConsolidationAdjustment $entry): array
    {
        return array_map(static fn (array $line): array => ['debit' => $line['credit'], 'credit' => $line['debit']] + $line, self::stated($entry));
    }

    /** @return list<array{account_code: string, company_id: int|null, debit: string, credit: string, description: string|null}> */
    private static function stated(ConsolidationAdjustment $entry): array
    {
        return $entry->lines->map(static fn (ConsolidationAdjustmentLine $one): array => [
            'account_code' => (string) $one->account_code,
            'company_id' => $one->company_id === null ? null : (int) $one->company_id,
            'debit' => (string) BigDecimal::of((string) $one->debit)->strippedOfTrailingZeros(),
            'credit' => (string) BigDecimal::of((string) $one->credit)->strippedOfTrailingZeros(),
            'description' => $one->description,
        ])->values()->all();
    }

    /**
     * What the lines do, whatever is said of each.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    private static function written(array $lines): array
    {
        return array_map(static fn (array $line): string => implode('|', [$line['account_code'], $line['company_id'], $line['debit'], $line['credit']]), $lines);
    }

    public function payload(Model $paper): array
    {
        /** @var ConsolidationAdjustment $paper */
        return [
            'group' => (int) $paper->consolidation_group_id,
            'number' => (int) $paper->number,
            'kind' => $paper->kind,
            'effective_on' => $paper->effective_on->toDateString(),
            'currency' => $paper->currency_code,
            'reason' => $paper->reason,
            'evidence' => $paper->evidence,
            'reverses' => $paper->reverses === null ? null : (int) $paper->reverses->number,
            'lines' => array_map(
                static fn (array $line, string $class): array => $line + ['account_class' => $class],
                self::stated($paper), $paper->lines->pluck('account_class')->all(),
            ),
        ];
    }
}
