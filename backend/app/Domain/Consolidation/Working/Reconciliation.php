<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Domain\Reporting\Statements\LedgerBalances;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Whether a report is what it says it is made of.
 *
 * Asked of the rows as they were stored and of the ledgers as they read once more, and never of the
 * numbers in hand while it was worked out. The companies at the closing rate, what translating them
 * did, what was taken out and what the group entered have to come to what is stated; what is owned has
 * to be what is owed and the net worth; each company's own books have to agree with themselves, and
 * with what was read of them. Whatever is left over is stated, and a report with something left over is
 * not reconciled.
 */
final readonly class Reconciliation
{
    public const AGREES = 'agrees';

    public const DIFFERS = 'differs';

    /** A figure it needs is missing, so nobody can say. That is no agreement. */
    public const NOT_POSSIBLE = 'not_possible';

    /** The sections each measure is made of, and which way each counts. */
    private const OF = [
        'assets' => [Sections::ASSETS => 1],
        'liabilities' => [Sections::LIABILITIES => 1],
        'equity' => [Sections::EQUITY => 1],
        'result' => [Sections::INCOME => 1, Sections::COST_OF_SALES => -1, Sections::EXPENSES => -1, Sections::DIFFERENCES => 1],
    ];

    public function __construct(private LedgerBalances $ledger) {}

    /**
     * @param  list<Worked>  $companies
     * @return array{is_reconciled: bool, measures: list<array<string, mixed>>, balance: array<string, mixed>, lines: array<string, mixed>, companies: list<array<string, mixed>>}
     */
    public function of(ConsolidationRun $run, array $companies, Placing $placing): array
    {
        $stored = $this->stored($run);
        $to = $run->period_to->toDateString();
        // Translating moves an amount between the result and the rest of the net worth, and makes none.
        $moved = Total::nought();

        foreach ($companies as $one) {
            $moved = $moved->plus($one->whole['result']->times($one->taken->factor()))->minus($one->atClosing['result']);
        }

        $measures = [];

        foreach (array_keys(self::OF) as $measure) {
            $atClosing = array_reduce($companies, static fn (Total $sum, Worked $one): Total => $sum->plus($one->atClosing[$measure]), Total::nought());
            $translation = match ($measure) {
                'result' => $moved,
                'equity' => Total::nought()->minus($moved),
                default => Total::nought(),
            };
            [$out, $entered, $stated] = [$stored[$measure][ConsolidationRunPart::ELIMINATIONS], $stored[$measure][ConsolidationRunPart::ADJUSTMENTS], $stored[$measure]['all']];

            $measures[] = [
                'measure' => $measure,
                'companies' => $atClosing->kept()['amount'], 'translation' => $translation->kept()['amount'],
                'eliminations' => $out->kept()['amount'], 'adjustments' => $entered->kept()['amount'], 'consolidated' => $stated->kept()['amount'],
            ] + self::compared($atClosing->plus($translation)->plus($out)->plus($entered), $stated);
        }

        $all = array_map(static fn (array $sides): Total => $sides['all'], $stored);
        $worth = $all['equity']->plus($all['result']);
        $found = [
            'measures' => $measures,
            'balance' => ['assets' => $all['assets']->kept()['amount'], 'liabilities' => $all['liabilities']->kept()['amount'], 'net_worth' => $worth->kept()['amount']]
                + self::compared($all['liabilities']->plus($worth), $all['assets']),
            'lines' => $this->lines($run),
            'companies' => array_map(fn (Worked $one): array => $this->company($one, $placing, $to), $companies),
        ];

        $states = [
            ...array_column($measures, 'state'), $found['balance']['state'], $found['lines']['state'],
            ...array_column($found['companies'], 'state'),
        ];

        return ['is_reconciled' => array_diff($states, [self::AGREES]) === []] + $found;
    }

    /** @return array{difference: string|null, state: string, missing: list<array{code: string, with: array<string, scalar|null>}>} */
    private static function compared(Total $made, Total $stated): array
    {
        $left = $stated->minus($made);
        $difference = $left->amount();

        return [
            'difference' => $left->kept()['amount'],
            'state' => match (true) {
                $difference === null => self::NOT_POSSIBLE,
                $difference->isZero() => self::AGREES,
                default => self::DIFFERS,
            },
            'missing' => $left->missing,
        ];
    }

    /** @return array<string, array<string, Total>> measure => side, and `all` */
    private function stored(ConsolidationRun $run): array
    {
        $rows = DB::table('consolidation_run_parts as p')
            ->join('consolidation_run_lines as l', 'l.id', '=', 'p.consolidation_run_line_id')
            ->where('p.consolidation_run_id', $run->id)
            ->groupBy('l.section', 'p.side')
            ->select('l.section', 'p.side')
            ->selectRaw('coalesce(sum(p.amount), 0) as amount')
            ->selectRaw('count(*) filter (where p.amount is null) as unknown')
            ->get()
            ->keyBy(static fn (object $one): string => $one->section.':'.$one->side);
        $stored = [];

        foreach (self::OF as $measure => $sections) {
            $stored[$measure]['all'] = Total::nought();

            foreach (ConsolidationRunPart::SIDES as $side) {
                $total = Total::nought();

                foreach ($sections as $section => $towards) {
                    $row = $rows->get($section.':'.$side);
                    $total = $row === null ? $total : $total->plus(new Total(
                        BigDecimal::of((string) $row->amount)->multipliedBy($towards),
                        (int) $row->unknown > 0 ? [Reason::of('parts_without_a_figure', ['section' => $section])] : [],
                    ));
                }

                $stored[$measure][$side] = $total;
                $stored[$measure]['all'] = $stored[$measure]['all']->plus($total);
            }
        }

        return $stored;
    }

    /**
     * Every line against its own parts, in the database and to the last place.
     *
     * @return array{checked: int, off: int, state: string}
     */
    private function lines(ConsolidationRun $run): array
    {
        $parts = DB::table('consolidation_run_parts')
            ->where('consolidation_run_id', $run->id)
            ->groupBy('consolidation_run_line_id')
            ->select('consolidation_run_line_id')
            ->selectRaw('case when count(*) filter (where amount is null) > 0 then null else sum(amount) end as amount')
            ->selectRaw('count(*) as parts');
        $lines = DB::table('consolidation_run_lines as l')
            ->leftJoinSub($parts, 'p', 'p.consolidation_run_line_id', '=', 'l.id')
            ->where('l.consolidation_run_id', $run->id)
            ->selectRaw('count(*) as checked')
            ->selectRaw('count(*) filter (where l.amount is distinct from p.amount or l.part_count is distinct from p.parts) as off')
            ->first();

        return ['checked' => (int) $lines->checked, 'off' => (int) $lines->off, 'state' => (int) $lines->off === 0 ? self::AGREES : self::DIFFERS];
    }

    /**
     * One company's books against themselves, and against what they say when they are read again.
     *
     * @return array<string, mixed>
     */
    private function company(Worked $worked, Placing $placing, string $to): array
    {
        $again = array_fill_keys(Worked::MEASURES, BigDecimal::zero());
        $sum = BigDecimal::zero();

        foreach ($this->ledger->accounts($worked->taken->company, $worked->taken->from, $to) as $account) {
            $place = $placing->of($worked->taken->company, $account);

            if ($place === null) {
                continue;
            }

            $sum = $sum->plus($account->closing);

            match (true) {
                $place->class === null => null,
                $place->section === Sections::ASSETS => $again['assets'] = $again['assets']->plus($account->closing),
                $place->section === Sections::LIABILITIES => $again['liabilities'] = $again['liabilities']->minus($account->closing),
                $place->section === Sections::EQUITY => $again['equity'] = $again['equity']->minus($account->closing),
                default => [$again['result'], $again['equity']] = [$again['result']->minus($account->movement()), $again['equity']->minus($account->opening)],
            };
        }

        $moved = [];

        foreach (Worked::MEASURES as $measure) {
            $difference = $again[$measure]->minus($worked->own[$measure]);

            if (! $difference->isZero()) {
                $moved[$measure] = (string) $difference;
            }
        }

        return [
            'company' => $worked->taken->company, 'currency' => $worked->taken->currency,
            // Everything entered on one side was entered on the other, so all of it comes to nought.
            'books_out_by' => (string) $sum->strippedOfTrailingZeros(),
            'moved_since' => $moved,
            'state' => $sum->isZero() && $moved === [] ? self::AGREES : self::DIFFERS,
        ];
    }
}
