<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\DatedPayments;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Models\LegalExecutiveStep;
use Brick\Math\BigDecimal;

/**
 * The finance chief: whether there is cash for what falls due, by the statement the cash page shows.
 *
 * The taxes of the entity are in that statement already, but for those nobody can put an amount or a
 * day to: with one of those left out it is not said that the cash holds. The statement is asked for each
 * set of books by itself, in the money that book is kept in, so nothing here is converted and nothing
 * is added across.
 */
final readonly class Liquidity implements ExecutiveStep
{
    public function __construct(private OnBehalfOf $behalf, private CompanyContext $companies) {}

    public function key(): string
    {
        return 'liquidity';
    }

    public function role(): string
    {
        return ExecutiveRoles::CFO;
    }

    public function task(): string
    {
        return 'cash_planning';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW];
    }

    public function opens(): array
    {
        return [
            Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW, Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ];
    }

    public function take(StepAt $at): StepTold
    {
        $told = new StepTold('cash_flow', MetricRegistry::version());

        if ($at->readsOwnBooks()) {
            return $told->found('own_books_no_cash', [], StepTold::UNKNOWN)->doubt('own_books_no_cash');
        }

        foreach ($at->books as $book) {
            $id = (int) $book->id;
            $days = (int) $at->run->days_ahead;
            /** @var CashFlowStatement|null $statement */
            $statement = $this->behalf->company($at->by, $id, fn (): CashFlowStatement => app(CashFlowEngine::class)->statement(
                MetricContext::from($this->companies, EngineReading::range([], 'today'), strtoupper((string) $book->currency_code), false),
                Horizon::of(BusinessTime::today(), $days, Horizon::suggestGrain($days)),
                Stratum::EXPECTED,
                Scenario::BASE,
            ));

            if ($statement === null) {
                $told->doubt('books_not_read');

                continue;
            }

            $this->told($told, $statement, $id, self::leavesATaxOut($statement) || self::isSilentOnATax($statement, $at, $id));
        }

        return $at->books->isEmpty() ? $told->withoutBooks($at) : $told;
    }

    /** Whether the statement names a tax and has it in no balance, for want of its amount, its day or word that it was paid. */
    private static function leavesATaxOut(CashFlowStatement $statement): bool
    {
        foreach ($statement->inputs['taxes']['items'] ?? [] as $tax) {
            if (match ($tax['standing']) {
                TaxLiability::NO_SOURCE, TaxLiability::PAYMENT_NOT_RECORDED => true,
                TaxLiability::OWED => $tax['placement'] === DatedPayments::UNDATED && $tax['counted'] === null,
                default => false,
            }) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the tax adviser, who went before, found a tax of these books that the statement does not
     * answer for. That is one without a figure, unless the books or another period speak for it, and one
     * the statement does not name at all, because only a rule charges it and it has no day.
     */
    private static function isSilentOnATax(CashFlowStatement $statement, StepAt $at, int $book): bool
    {
        $last = $statement->horizon->to()->toDateString();
        $named = [];

        foreach ($statement->inputs['taxes']['items'] ?? [] as $tax) {
            $named[implode('|', [$tax['label'], $tax['place'], $tax['period']['from'], $tax['period']['to']])] = $tax['standing'];
        }

        foreach ($at->before->get('taxes')?->figures ?? [] as $figure) {
            $with = $figure['with'];

            if ($figure['key'] !== 'tax_owed' || (int) $figure['company_id'] !== $book || ($with['on'] !== null && $with['on'] > $last)) {
                continue;
            }

            $owed = $figure['amount']['value'];
            $standing = $named[implode('|', [$with['tax']['en'], $with['place']['en'], $with['from'], $with['to']])] ?? null;

            if ($owed === null ? ! in_array($standing, TaxLiability::SPOKEN_FOR, true) : $standing === null && BigDecimal::of($owed)->isPositive()) {
                return true;
            }
        }

        return false;
    }

    private function told(StepTold $told, CashFlowStatement $statement, int $book, bool $lacksATax): void
    {
        // It counts in days, weeks or months, and the week or month that today falls in began before it does.
        $first = $statement->horizon->from->toDateString();
        $from = static fn (?string $bucket): ?string => $bucket === null ? null : max($bucket, $first);

        $told->figure('opening_cash', $statement->opening, LegalExecutiveStep::MEASURED, $book);

        // What the taxes take out of it, as the statement counts them: those on a return that was
        // handed in, and those only worked out, which it keeps beside the balance and not in it.
        foreach (['filed' => 'tax_out_filed', 'worked_out' => 'tax_out_worked_out'] as $kind => $key) {
            $amount = $statement->inputs['taxes'][$kind]['in_window'] ?? null;

            if ($amount instanceof Metric) {
                $told->figure($key, $amount, $kind === 'filed' ? LegalExecutiveStep::MEASURED : LegalExecutiveStep::ESTIMATED, $book);
            }
        }

        $told->figure('minimum_cash', $statement->minimum, LegalExecutiveStep::ESTIMATED, $book, ['days_from' => $from($statement->minimumOn)]);
        $told->figure('closing_cash', $statement->closing, LegalExecutiveStep::ESTIMATED, $book);

        if ($statement->hasAssumptions) {
            $told->figure('closing_cash_with_assumptions', $statement->closingWithAssumptions, LegalExecutiveStep::ESTIMATED, $book);
        }

        if (! $statement->closing->isAvailable()) {
            $told->doubt('figure:closing_cash', ['figure' => 'closing_cash']);
        }

        if ($statement->hasShortfall()) {
            $told->found('cash_short', ['on' => $from($statement->firstShortfall())], StepTold::OPEN, null, $book);
        } elseif ($statement->shortfallOnlyWithAssumptions()) {
            $told->found('cash_short_with_assumptions', ['on' => $from($statement->shortfallsWithAssumptions[0]['bucket'] ?? null)], StepTold::OPEN, null, $book);
        } elseif ($statement->closing->isAvailable() && ! $lacksATax) {
            $told->found('cash_holds', [], StepTold::PLAIN, null, $book);
        }

        if ($lacksATax) {
            $told->found('tax_not_in_cash', [], StepTold::UNKNOWN, null, $book)->doubt('tax_not_in_cash');
        }
    }
}
