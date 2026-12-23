<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\Cost\LegalCostEntries;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was paid of a fine, and what is still to pay.
 *
 * A payment is a legal cost that names the decision it was made on. A later decision takes over from
 * that one and not from the payment, so all of what was paid on one risk counts towards what is asked
 * for now. A fine on a tax is paid on the register of that tax and has nothing here.
 */
final readonly class FinePayments
{
    public function __construct(private LegalCostEntries $costs, private AuditLogger $audit) {}

    /**
     * Write down that some of it was paid, or say of a penalty among the costs already that it was this one.
     *
     * @param  array{legal_cost_id?: ?int, amount?: ?string, paid_on?: ?string, reference?: ?string}  $said
     * @return array{0: LegalCost|null, 1: list<string>}
     */
    public function pay(LegalRisk $risk, array $said, User $by): array
    {
        return DB::transaction(function () use ($risk, $said, $by): array {
            // Two payments of one fine are judged one after the other, each on what is then left.
            LegalRisk::query()->whereKey($risk->id)->lockForUpdate()->first(['id']);
            $fine = LegalRiskFine::query()->standing()->where('legal_risk_id', $risk->id)->first();

            if ($fine === null) {
                return [null, ['no_fine_stands']];
            }

            if ($fine->on_tax_register) {
                return [null, ['a_fine_on_a_tax_is_paid_there']];
            }

            [$cost, $problems] = ($said['legal_cost_id'] ?? null) === null
                ? $this->write($risk, $fine, $said, $by)
                : $this->take($fine, (int) $said['legal_cost_id'], $by);

            if ($cost !== null) {
                $this->say(RiskRegister::FINE_PAID, $risk, (int) $fine->id, $cost, $by);
            }

            return [$cost, $problems];
        });
    }

    /**
     * What was put down as paying this fine paid something else. It stays among the costs, and the fine is
     * open again by as much.
     *
     * @return array{0: LegalCost|null, 1: list<string>}
     */
    public function loosen(LegalRisk $risk, LegalCost $cost, User $by): array
    {
        return DB::transaction(function () use ($risk, $cost, $by): array {
            LegalRisk::query()->whereKey($risk->id)->lockForUpdate()->first(['id']);
            $fine = LegalRiskFine::query()->where('legal_risk_id', $risk->id)->whereKey($cost->refresh()->legal_risk_fine_id)->first();

            if ($fine === null) {
                return [null, ['it_paid_none_of_it']];
            }

            [$loose, $problems] = $this->costs->revise($cost, ['legal_risk_fine_id' => null], $by);

            if ($loose !== null) {
                $this->say(RiskRegister::FINE_PAYMENT_LOOSENED, $risk, (int) $fine->id, $loose, $by);
            }

            return [$loose, $problems];
        });
    }

    /**
     * The penalties among the costs that no fine names yet, for whoever has to say which one it was.
     *
     * @return Collection<int, LegalCost>
     */
    public static function loose(LegalRiskFine $fine): Collection
    {
        return LegalCost::query()
            ->where('legal_entity_id', $fine->legal_entity_id)
            ->where('category', LegalCostVocabulary::PENALTY_PAID)
            ->where('currency', $fine->currency)
            ->whereNull('legal_risk_fine_id')
            ->orderByRaw('coalesce(incurred_on, due_on) desc')->orderByDesc('id')
            ->limit(50)->get();
    }

    /** @return Collection<int, LegalCost> what was paid, and what is agreed to be paid on a later day, the latest first */
    public static function of(LegalRiskFine $fine): Collection
    {
        return LegalCost::query()
            ->where('legal_entity_id', $fine->legal_entity_id)
            ->whereIn('legal_risk_fine_id', LegalRiskFine::query()->where('legal_risk_id', $fine->legal_risk_id)->select('id'))
            ->with('recorder:id,name')
            ->orderByRaw('coalesce(incurred_on, due_on) desc')->orderByDesc('id')
            ->get();
    }

    /**
     * What nobody has paid, or put down to be paid on a day of its own.
     *
     * @param  int|null  $besides  a payment that is being written again, and does not count against itself
     */
    public static function left(LegalRiskFine $fine, ?int $besides = null): Metric
    {
        $left = $fine->money();
        $rates = null;

        foreach (self::of($fine) as $cost) {
            if ((int) $cost->id === $besides) {
                continue;
            }

            $paid = $cost->money();

            try {
                $left = $left->minus($paid->currency === $left->currency ? $paid : CurrencyConverter::make()->convert(
                    $paid, $left->currency, $cost->incurred_on ?? $cost->due_on, $rates ??= self::ratesFor((int) $fine->legal_entity_id),
                ));
            } catch (MissingExchangeRateException) {
                return Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'Part of this fine was paid in another currency and the exchange rate of that day is not on record, so what is left cannot be told.',
                    [],
                    'سُدِّد جزء من هذه الغرامة بعملة أخرى وسعر الصرف في ذلك اليوم غير مسجَّل، فلا يُعرف المتبقي.',
                );
            }
        }

        return Metric::ok($left->isNegative() ? Money::zero($left->currency) : $left);
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array{0: LegalCost|null, 1: list<string>}
     */
    private function write(LegalRisk $risk, LegalRiskFine $fine, array $said, User $by): array
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($risk->legal_entity_id);

        return $this->costs->record($entity, [
            'category' => LegalCostVocabulary::PENALTY_PAID,
            'state' => LegalCostVocabulary::INCURRED,
            'amount' => $said['amount'] ?? null,
            'currency' => (string) $fine->currency,
            'on_date' => $said['paid_on'] ?? null,
            'reference' => $said['reference'] ?? null,
            'legal_obligation_id' => $risk->legal_obligation_id,
            'legal_case_id' => $fine->legal_case_id,
            'legal_risk_fine_id' => (int) $fine->id,
        ], $by);
    }

    /** @return array{0: LegalCost|null, 1: list<string>} */
    private function take(LegalRiskFine $fine, int $costId, User $by): array
    {
        $cost = LegalCost::query()->whereKey($costId)->where('legal_entity_id', $fine->legal_entity_id)->first();

        return match (true) {
            $cost === null => [null, ['unknown:legal_cost_id']],
            $cost->legal_risk_fine_id !== null => [null, ['the_payment_is_of_another_fine']],
            default => $this->costs->revise($cost, ['legal_risk_fine_id' => (int) $fine->id], $by),
        };
    }

    /** The amount and what was written stay on the cost. */
    private function say(string $action, LegalRisk $risk, int $fineId, LegalCost $cost, User $by): void
    {
        $this->audit->log($action, $risk, [], [
            'legal_entity_id' => (int) $risk->legal_entity_id,
            'legal_risk_fine_id' => $fineId,
            'legal_cost_id' => (int) $cost->id,
            'paid_on' => ($cost->incurred_on ?? $cost->due_on)?->toDateString(),
        ], $by);
    }

    private static function ratesFor(int $entityId): ?int
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($entityId);
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        return $currency === null ? null : EntityBooks::ratesOf($companies, $currency);
    }
}
