<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;

/** The lines of a report while it is worked out, each with every part it is made of. */
final class Sheet
{
    /** The share of what a company earned that is only influenced. It is income of the group, and nobody's sale. */
    private const INFLUENCED = 'own:share_of_result';

    /** @var array<string, array{place: Place, parts: list<Part>}> */
    private array $lines = [];

    public function add(Place $place, Part $part): void
    {
        $this->lines[$place->line] ??= ['place' => $place, 'parts' => []];
        $this->lines[$place->line]['parts'][] = $part;
    }

    /** @return list<array{place: Place, parts: list<Part>}> in the order they are read */
    public function lines(): array
    {
        $lines = array_values($this->lines);
        $order = array_flip(Sections::ALL);

        usort($lines, static fn (array $a, array $b): int => [$order[$a['place']->section], $a['place']->rank, $a['place']->line]
            <=> [$order[$b['place']->section], $b['place']->rank, $b['place']->line]);

        return $lines;
    }

    public function has(string $key): bool
    {
        return isset($this->lines[$key]);
    }

    /** @return array<int, true> the pairs of documents something was taken out for */
    public function matches(): array
    {
        $found = [];

        foreach ($this->lines as $line) {
            foreach ($line['parts'] as $part) {
                if ($part->match !== null) {
                    $found[$part->match] = true;
                }
            }
        }

        return $found;
    }

    /** One line on all its sides. A line nobody wrote is nought. */
    public function line(string $key): Total
    {
        return Total::of($this->lines[$key]['parts'] ?? []);
    }

    /** What one section comes to on one side of the report: the companies, what was taken out, or the group's own entries. */
    public function total(string $section, string $side): Total
    {
        $total = Total::nought();

        foreach ($this->lines as $line) {
            if ($line['place']->section === $section) {
                $total = $total->plus(self::side($line['parts'], $side));
            }
        }

        return $total;
    }

    /** @param  list<Part>  $parts */
    public static function side(array $parts, string $side): Total
    {
        return Total::of(array_filter($parts, static fn (Part $part): bool => $part->side === $side));
    }

    /**
     * Everything the report states of itself: what is owned and owed, the net worth, and how the result
     * of the period came about. Each on its three sides and altogether.
     *
     * @return array<string, array<string, Total>> what => side => total, with `all` for the three together
     */
    public function totals(): array
    {
        $totals = [];

        foreach (ConsolidationRunPart::SIDES as $side) {
            $of = fn (string $section): Total => $this->total($section, $side);
            $margin = $of(Sections::INCOME)->minus($of(Sections::COST_OF_SALES));
            $result = $margin->minus($of(Sections::EXPENSES))->plus($of(Sections::DIFFERENCES));

            foreach ([
                'assets' => $of(Sections::ASSETS),
                'liabilities' => $of(Sections::LIABILITIES),
                'equity' => $of(Sections::EQUITY),
                'net_worth' => $of(Sections::EQUITY)->plus($result),
                'income' => $of(Sections::INCOME),
                'gross_profit' => $this->gross($margin, $side),
                'expenses' => $of(Sections::EXPENSES),
                'result' => $result,
            ] as $what => $total) {
                $totals[$what][$side] = $total;
                $totals[$what]['all'] = ($totals[$what]['all'] ?? Total::nought())->plus($total);
            }
        }

        return $totals;
    }

    /**
     * What the companies kept of their sales. A company that is only influenced has a result here and
     * neither sales nor their cost. Where no cost of sales was posted at all there is no gross profit to
     * state: with a cost of nought it would be all of the income.
     */
    private function gross(Total $margin, string $side): Total
    {
        $influenced = self::side($this->lines[self::INFLUENCED]['parts'] ?? [], $side);
        $isUnknown = $side === ConsolidationRunPart::COMPANIES && $this->companiesUnder(Sections::COST_OF_SALES) === [];

        return $margin->minus($influenced)->plus($isUnknown ? new Total(BigDecimal::zero(), [Reason::of('no_cost_basis')]) : Total::nought());
    }

    /**
     * Companies with income and no cost of sales, where others have entered one. There is a gross profit
     * then, and all of their income is in it.
     *
     * @return list<int>
     */
    public function withoutCostOfSales(): array
    {
        $entered = $this->companiesUnder(Sections::COST_OF_SALES);

        return $entered === [] ? [] : array_values(array_diff($this->companiesUnder(Sections::INCOME), $entered));
    }

    /**
     * Companies with expenses of a kind neither Odoo nor an approval says, on no account of the group. They are
     * among the expenses here, and some may be the cost of what was sold.
     *
     * @return list<int>
     */
    public function withExpensesOfUnknownKind(): array
    {
        $found = [];

        foreach ($this->lines as $line) {
            foreach ($line['place']->class === ConsolidationAccount::EXPENSE && $line['place']->code === null ? $line['parts'] : [] as $part) {
                if ($part->side === ConsolidationRunPart::COMPANIES && $part->account?->accountOdooId !== null && $part->account->type === null) {
                    $found[] = $part->company;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** @return list<int> the companies that have accounts of their own there */
    private function companiesUnder(string $section): array
    {
        $found = [];

        foreach ($this->lines as $key => $line) {
            if ($line['place']->section === $section && $key !== self::INFLUENCED) {
                array_push($found, ...array_column(array_filter($line['parts'], static fn (Part $part): bool => $part->side === ConsolidationRunPart::COMPANIES), 'company'));
            }
        }

        return array_values(array_unique($found));
    }
}
