<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Reporting\Statements\DocumentPosting;
use App\Domain\Reporting\Statements\DocumentPostings;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;

/**
 * Takes a dealing between two companies out of both, once somebody verified that the two documents are
 * one dealing and while neither has changed since.
 *
 * What one earned and what the other spent on it go, on the accounts each was entered on, and so does
 * what was still owed on it at the last day. Where the two sides do not come to the same, the
 * difference stays in the report on a line of its own: taking a dealing out never moves the result or
 * the net worth by itself, and what is not explained is not made to disappear.
 *
 * Tax is left where it is, because it is owed to an authority and not to each other. What was bought
 * for stock is taken from the cost of goods, on a line that says so. A profit still in that stock is
 * for an entry of the group: which goods are left is a question nothing here can answer.
 */
final readonly class Eliminations
{
    public function __construct(private DocumentPostings $postings) {}

    /**
     * @param  list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>}>  $pairs
     * @param  array<int, Taken>  $taken  the companies in the lines of the report
     */
    public function into(Sheet $sheet, array $pairs, array $taken, ConsolidationPolicy $policy, Rates $rates, Placing $placing, string $to): void
    {
        $results = $open = [];

        foreach ($taken as $company => $one) {
            $moves = [];

            foreach ($pairs as $pair) {
                foreach (['sold', 'bought'] as $side) {
                    if ($pair[$side]['company'] === $company) {
                        $moves[] = $pair[$side]['move'];
                    }
                }
            }

            foreach ($moves === [] ? [] : $this->postings->of($company, $moves) as $posting) {
                $results[$company][$posting->moveOdooId][] = $posting;
            }

            foreach ($moves === [] ? [] : $this->postings->openAt($company, $moves, $to) as $posting) {
                $open[$company][$posting->moveOdooId][] = $posting;
            }
        }

        foreach ($pairs as $pair) {
            [$sold, $bought] = [$pair['sold'], $pair['bought']];
            [$seller, $buyer] = [$taken[$sold['company']], $taken[$bought['company']]];
            // Of two shares the smaller: what a company taken by half did with the group is in the report by half.
            $share = $seller->share->isLessThan($buyer->share) ? $seller->share : $buyer->share;
            $match = (int) $pair['match']->id;

            $this->result(
                $sheet, $match, $share,
                [$seller, $results[$sold['company']][$sold['move']] ?? []], [$buyer, $results[$bought['company']][$bought['move']] ?? []],
                $policy, $rates, $placing, $to,
            );
            $this->owed(
                $sheet, $match, $share,
                [$seller, $open[$sold['company']][$sold['move']] ?? []], [$buyer, $open[$bought['company']][$bought['move']] ?? []],
                $rates, $placing,
            );
        }
    }

    /**
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $sold
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $bought
     */
    private function result(Sheet $sheet, int $match, BigDecimal $share, array $sold, array $bought, ConsolidationPolicy $policy, Rates $rates, Placing $placing, string $to): void
    {
        $left = Total::nought();
        $goods = Placing::own('goods_bought_inside', ConsolidationAccount::COST_OF_SALES);
        $count = 0;

        foreach ([[$sold, Part::SOLD], [$bought, Part::BOUGHT]] as [[$taken, $postings], $kind]) {
            foreach ($postings as $posting) {
                $place = $placing->of($taken->company, $posting->account);

                if ($place === null || $posting->on < $taken->from || $posting->on > $to) {
                    continue;
                }

                // By what the account is to its own company, wherever the group has placed it. What was
                // earned on the one side, and what it cost on the other. The cost of the goods a seller
                // hands over is its own, and stays.
                $own = AccountClass::of($posting->account->type, $posting->account->group) ?? $place->class;
                $place = match (true) {
                    $kind === Part::SOLD => $own === ConsolidationAccount::INCOME ? $place : null,
                    in_array($own, [ConsolidationAccount::COST_OF_SALES, ConsolidationAccount::EXPENSE], true) => $place,
                    $own === ConsolidationAccount::ASSET && $posting->isGoods => $goods,
                    default => null,
                };

                if ($place === null) {
                    continue;
                }

                $rate = $rates->of($taken->company, $taken->currency, (string) $policy->flows_rate, $policy->flows_rate === ConsolidationPolicy::MONTHLY_AVERAGE ? substr($posting->on, 0, 7) : $posting->on);
                $part = $this->takenOut($kind, $taken, $posting, $place, $share, $rate, $match);
                $sheet->add($place, $part);
                $count++;
                // What income loses the difference gains, and what a cost loses it gives up.
                $left = $left->plus(Total::of([$part])->times(BigDecimal::of($place->class === ConsolidationAccount::INCOME ? -1 : 1)));
            }
        }

        if ($count > 0) {
            $this->difference($sheet, Placing::own('difference_in_dealings', ConsolidationAccount::INCOME, Sections::DIFFERENCES), $match, $left);
        }
    }

    /**
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $sold
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $bought
     */
    private function owed(Sheet $sheet, int $match, BigDecimal $share, array $sold, array $bought, Rates $rates, Placing $placing): void
    {
        $left = Total::nought();
        $count = 0;

        foreach ([$sold, $bought] as [$taken, $postings]) {
            foreach ($postings as $posting) {
                $place = $placing->of($taken->company, $posting->account);

                if ($place === null || ! in_array($place->class, ConsolidationAccount::BALANCES, true)) {
                    continue;
                }

                $part = $this->takenOut(Part::OWED, $taken, $posting, $place, $share, $rates->closing($taken->company, $taken->currency), $match);
                $sheet->add($place, $part);
                $count++;
                $left = $left->plus(Total::of([$part])->times(BigDecimal::of($place->class === ConsolidationAccount::ASSET ? -1 : 1)));
            }
        }

        if ($count > 0) {
            $this->difference($sheet, Placing::own('difference_in_balances', ConsolidationAccount::ASSET), $match, $left);
        }
    }

    /** One line of a document turned round, on the account it was entered on. */
    private function takenOut(string $kind, Taken $taken, DocumentPosting $posting, Place $place, BigDecimal $share, Rate $rate, int $match): Part
    {
        $local = $posting->net->multipliedBy(-$place->sign());

        return new Part(
            ConsolidationRunPart::ELIMINATIONS, $kind, $taken->company, $posting->account, $taken->currency, $local, $rate->basis, $rate->value, $share,
            $rate->value?->multipliedBy($local)->multipliedBy(Taken::ofHundred($share)), $rate->missing, match: $match,
        );
    }

    /** Stated for every pair that does not come out even, and for none that does. */
    private function difference(Sheet $sheet, Place $place, int $match, Total $left): void
    {
        if ($left->amount()?->isZero() !== true) {
            $sheet->add($place, new Part(ConsolidationRunPart::ELIMINATIONS, Part::DIFFERENCE, amount: $left->amount(), missing: $left->missing, match: $match));
        }
    }

    /**
     * The verified pairs that still hold, and the ones that do not because a document changed.
     *
     * @param  iterable<ConsolidationMatch>  $matches
     * @param  array<int, array<string, mixed>>  $documents
     * @return array{0: list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>}>, 1: list<ConsolidationMatch>}
     */
    public static function standing(iterable $matches, array $documents): array
    {
        $hold = $changed = [];

        foreach ($matches as $match) {
            [$sold, $bought] = [$documents[(int) $match->seller_invoice_id] ?? null, $documents[(int) $match->buyer_invoice_id] ?? null];

            if ($sold !== null && $bought !== null && hash_equals((string) $match->documents_digest, Documents::digestOf($sold, $bought))) {
                $hold[] = ['match' => $match, 'sold' => $sold, 'bought' => $bought];
            } else {
                $changed[] = $match;
            }
        }

        return [$hold, $changed];
    }
}
