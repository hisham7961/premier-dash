<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Governing;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * An entry of the group's own: balanced, with its reason and what it rests on, in the currency of the
 * group and on the group's accounts. It is in no company's books and nothing sends it there.
 *
 * Each line keeps what its account is called. Every version of the accounts from the day of the entry
 * on has to have that account, so that what one person picked, another approved and a report states are
 * the same one.
 *
 * What takes an entry back says what that one said and no more, in its currency and on its accounts.
 * So an entry can be taken back whatever the group's currency and accounts have become since.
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

    /** `reverses` in what was sent is the entry it takes back, put there by whoever looked it up. */
    public function refuses(ConsolidationGroup $group, array $given): array
    {
        if (($given['reverses'] ?? null) instanceof ConsolidationAdjustment) {
            return $given['effective_on'] < $given['reverses']->effective_on->toDateString() ? ['reversed_before_its_day'] : [];
        }

        $today = BusinessTime::today()->toDateString();
        $policy = $this->governing->policy((int) $group->id, $today);
        $chart = $this->governing->chart((int) $group->id, $today);

        if ($policy === null || $chart === null) {
            return array_values(array_filter([$policy === null ? 'no_policy_in_force' : null, $chart === null ? 'no_accounts_in_force' : null]));
        }

        $accounts = self::named($chart->accounts);
        $listed = $group->companyIds();
        $debit = $credit = BigDecimal::zero();
        $problems = [];

        foreach ($given['lines'] as $one) {
            [$owed, $had] = [BigDecimal::of((string) ($one['debit'] ?? '0')), BigDecimal::of((string) ($one['credit'] ?? '0'))];
            $debit = $debit->plus($owed);
            $credit = $credit->plus($had);
            $problems[] = match (true) {
                ! $accounts->has($one['account_code']) => 'unknown:account',
                ($one['company_id'] ?? null) !== null && ! in_array((int) $one['company_id'], $listed, true) => 'company_not_of_the_group',
                $owed->isZero() === $had->isZero() => 'a_line_has_one_side',
                default => null,
            };
        }

        if (! $debit->isEqualTo($credit)) {
            $problems[] = 'entry_does_not_balance';
        }

        $problems = array_values(array_unique(array_filter($problems)));

        return in_array('unknown:account', $problems, true)
            ? $problems
            : [...$problems, ...$this->amiss((int) $group->id, $given['kind'], $given['effective_on'], (string) $policy->currency_code, self::lines($given['lines'], $accounts))];
    }

    public function write(Model $paper, array $given): void
    {
        /** @var ConsolidationAdjustment $paper */
        $today = BusinessTime::today()->toDateString();
        $group = (int) $paper->consolidation_group_id;
        $back = $paper->reverses;

        $paper->fill([
            'kind' => $given['kind'],
            'effective_on' => $given['effective_on'],
            'currency_code' => (string) ($back ?? $this->governing->policy($group, $today))?->currency_code,
            'reason' => trim((string) $given['reason']),
            'evidence' => trim((string) $given['evidence']),
        ])->save();
        $paper->lines()->delete();
        $paper->lines()->saveMany(self::lines(
            $given['lines'], $back === null ? self::named($this->governing->chart($group, $today)?->accounts ?? collect()) : $back->lines->keyBy('account_code')->map(self::account(...)),
        ));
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

        $group = (int) $paper->consolidation_group_id;
        $balance = $paper->lines->count() < 2 || ! $debit->isEqualTo($credit) ? ['entry_does_not_balance'] : [];

        if ($paper->reverses_id !== null) {
            return [...$balance, ...self::notTurnedRound($paper)];
        }

        $isInItsCurrency = $this->governing->policy($group, BusinessTime::today()->toDateString())?->currency_code === $paper->currency_code;

        return [
            ...$balance,
            ...$isInItsCurrency ? [] : ['entry_is_in_another_currency'],
            ...$this->amiss($group, (string) $paper->kind, $paper->effective_on->toDateString(), (string) $paper->currency_code, $paper->lines),
        ];
    }

    /**
     * What an entry needs of what governs on its day and after it, asked while it is written and again
     * when it is put up and approved.
     *
     * @param  iterable<ConsolidationAdjustmentLine>  $lines
     * @return list<string>
     */
    private function amiss(int $group, string $kind, string $on, string $currency, iterable $lines): array
    {
        $lines = collect($lines);
        $policy = $this->governing->policy($group, $on);
        $isElsewhere = $this->governing->chartsFrom($group, $on)->contains(static function (ConsolidationChart $chart) use ($lines): bool {
            $accounts = $chart->accounts->keyBy('code');

            return $lines->contains(static fn (ConsolidationAdjustmentLine $line): bool => ! $line->isOn($accounts->get($line->account_code)));
        });

        return array_values(array_filter([
            // The equity it takes out is that company's, and whoever shares in the company is asked about it by that line.
            $kind === ConsolidationAdjustment::INVESTMENT && $lines->where('account_class', ConsolidationAccount::EQUITY)->whereNotNull('company_id')->isEmpty() ? 'say_whose_net_worth' : null,
            $policy !== null && $policy->currency_code !== $currency ? 'another_currency_on_its_day' : null,
            $isElsewhere ? 'account_is_not_the_same_throughout' : null,
        ]));
    }

    /** @return list<string> */
    private static function notTurnedRound(ConsolidationAdjustment $paper): array
    {
        $back = $paper->reverses;

        return array_values(array_filter([
            ! $back?->isApproved() ? 'what_it_reverses_is_not_in_force' : null,
            $back !== null && ($paper->currency_code !== $back->currency_code || self::written(self::stated($paper)) !== self::written(self::turned($back))) ? 'it_does_not_turn_it_round' : null,
            $back !== null && $paper->effective_on->toDateString() < $back->effective_on->toDateString() ? 'reversed_before_its_day' : null,
        ]));
    }

    /**
     * The accounts a line may be written on, by their codes.
     *
     * @param  Collection<int, ConsolidationAccount>  $accounts
     * @return Collection<string, array{account_class: string, account_name: string, account_name_ar: string}>
     */
    private static function named(Collection $accounts): Collection
    {
        return $accounts->keyBy('code')->map(static fn (ConsolidationAccount $one): array => [
            'account_class' => $one->class, 'account_name' => $one->name, 'account_name_ar' => $one->name_ar,
        ]);
    }

    /**
     * The lines somebody sent, as they are kept.
     *
     * @param  list<array<string, mixed>>  $given
     * @param  Collection<string, array<string, string|null>>  $accounts
     * @return list<ConsolidationAdjustmentLine>
     */
    private static function lines(array $given, Collection $accounts): array
    {
        $given = array_values($given);

        return array_map(static fn (array $one, int $position): ConsolidationAdjustmentLine => new ConsolidationAdjustmentLine([
            'account_code' => $one['account_code'],
            ...$accounts[$one['account_code']],
            'company_id' => ($one['company_id'] ?? null) === null ? null : (int) $one['company_id'],
            'debit' => (string) ($one['debit'] ?? '0'),
            'credit' => (string) ($one['credit'] ?? '0'),
            'description' => $one['description'] ?? null,
            'position' => $position,
        ]), $given, array_keys($given));
    }

    /**
     * The lines of an entry with both sides changed over, as they would be sent.
     *
     * @return list<array{account_code: string, company_id: int|null, debit: string, credit: string, description: string|null}>
     */
    public static function turned(ConsolidationAdjustment $entry): array
    {
        return array_map(static fn (array $line): array => array_replace($line, ['debit' => $line['credit'], 'credit' => $line['debit']]), self::stated($entry));
    }

    /** @return list<array<string, int|string|null>> each line with what its account is called and which class it is of */
    private static function stated(ConsolidationAdjustment $entry): array
    {
        return $entry->lines->map(static fn (ConsolidationAdjustmentLine $one): array => [
            'account_code' => (string) $one->account_code,
            'company_id' => $one->company_id === null ? null : (int) $one->company_id,
            'debit' => (string) BigDecimal::of((string) $one->debit)->strippedOfTrailingZeros(),
            'credit' => (string) BigDecimal::of((string) $one->credit)->strippedOfTrailingZeros(),
            'description' => $one->description,
            ...self::account($one),
        ])->values()->all();
    }

    /** @return array{account_class: string, account_name: string|null, account_name_ar: string|null} */
    private static function account(ConsolidationAdjustmentLine $line): array
    {
        return ['account_class' => (string) $line->account_class, 'account_name' => $line->account_name, 'account_name_ar' => $line->account_name_ar];
    }

    /**
     * What the lines do, whatever is said of each.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function written(array $lines): array
    {
        return array_map(static fn (array $line): array => array_diff_key($line, ['description' => true]), $lines);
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
            'lines' => self::stated($paper),
        ];
    }
}
