<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Reporting\Statements\DocumentPosting;
use App\Domain\Reporting\Statements\DocumentPostings;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationMatch;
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
 * Of what is owed no more goes than the accounts of the two still show for each other. A payment that
 * nobody matched to its invoice in Odoo leaves the invoice open there, and the account shows nothing.
 *
 * Tax is left where it is, because it is owed to an authority and not to each other. What was bought
 * for stock is taken from the cost of goods, on a line that says so. A profit still in that stock is
 * for an entry of the group: which goods are left is a question nothing here can answer.
 */
final readonly class Eliminations
{
    public function __construct(private DocumentPostings $postings) {}

    /**
     * @param  array<int, Taken>  $taken  the companies in the lines of the report
     */
    public function into(Sheet $sheet, Dealings $dealings, array $taken, Rates $rates, Placing $placing, string $to): TakenOut
    {
        $results = $open = [];

        foreach ($taken as $company => $one) {
            $moves = [];

            foreach ($dealings->standing as $pair) {
                foreach (['sold' => 'bought', 'bought' => 'sold'] as $side => $opposite) {
                    if ($pair[$side]['company'] === $company) {
                        $moves[$pair[$side]['move']] = $pair[$side] + ['other' => $pair[$opposite]['company']];
                    }
                }
            }

            foreach ($moves === [] ? [] : $this->postings->of($company, array_keys($moves)) as $posting) {
                $results[$company][$posting->moveOdooId][] = $posting;
            }

            foreach ($moves === [] ? [] : $this->postings->openAt($company, array_keys($moves), $to) as $posting) {
                $document = $moves[$posting->moveOdooId];
                $open[$company][$dealings->with($document).'|'.$posting->account->type][] = [$document['on'], $posting, $document['other']];
            }
        }

        [$owed, $out] = self::upToTheAccounts($open, $dealings);

        foreach ($dealings->standing as $pair) {
            [$sold, $bought] = [$pair['sold'], $pair['bought']];
            [$seller, $buyer] = [$taken[$sold['company']], $taken[$bought['company']]];
            $match = (int) $pair['match']->id;

            // Sold before both were in the group it was sold to somebody else, and what each earned and spent on it stands.
            if ($seller->from === $buyer->from || $sold['on'] >= max($seller->from, $buyer->from)) {
                $this->result(
                    $sheet, $out, $match, [$seller, $results[$sold['company']][$sold['move']] ?? []], [$buyer, $results[$bought['company']][$bought['move']] ?? []],
                    $rates, $placing, $to,
                );
            }

            $this->owed(
                $sheet, $match, [$seller, $owed[$sold['company']][$sold['move']] ?? []], [$buyer, $owed[$bought['company']][$bought['move']] ?? []], $rates, $placing,
            );
        }

        return $out;
    }

    /**
     * What is open on the documents, as far as the accounts of the two still show it. Where they show
     * less, the oldest document is taken for the one that was paid.
     *
     * @param  array<int, array<string, list<array{0: string, 1: DocumentPosting, 2: int}>>>  $open  company => whom with and the kind of account => the day of each document, what is open on it and the company it is with
     * @return array{0: array<int, array<int, list<DocumentPosting>>>, 1: TakenOut} company => document => what is taken out of what is owed
     */
    private static function upToTheAccounts(array $open, Dealings $dealings): array
    {
        $owed = [];
        $out = new TakenOut;

        foreach ($open as $company => $groups) {
            foreach ($groups as $key => $documents) {
                [$with, $type] = explode('|', $key);
                $all = array_reduce($documents, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[1]->net), BigDecimal::zero());
                $shown = $dealings->owed($company, $with, $type);
                $isLeft = $shown->getSign() === $all->getSign();
                $over = $isLeft && $shown->abs()->isGreaterThanOrEqualTo($all->abs()) ? BigDecimal::zero() : $all->abs()->minus($isLeft ? $shown->abs() : 0);

                if ($over->isPositive()) {
                    $out->notMatched[] = ['company' => $company, 'other' => $documents[0][2], 'amount' => (string) $over, 'currency' => $documents[0][1]->account->currency];
                }

                usort($documents, static fn (array $a, array $b): int => [$a[0], $a[1]->moveOdooId] <=> [$b[0], $b[1]->moveOdooId]);

                foreach ($documents as [, $posting]) {
                    if ($over->isPositive() && $posting->net->getSign() === $all->getSign()) {
                        $less = $posting->net->abs()->isGreaterThan($over) ? $over : $posting->net->abs();
                        $over = $over->minus($less);
                        $posting = new DocumentPosting($posting->moveOdooId, $posting->account, $posting->on, $posting->isGoods, $posting->net->minus($less->multipliedBy($all->getSign())));
                    }

                    if (! $posting->net->isZero()) {
                        $owed[$company][$posting->moveOdooId][] = $posting;
                        $out->add($company, $with, $posting->account, $posting->net);
                    }
                }
            }
        }

        return [$owed, $out];
    }

    /**
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $sold
     * @param  array{0: Taken, 1: list<DocumentPosting>}  $bought
     */
    private function result(Sheet $sheet, TakenOut $out, int $match, array $sold, array $bought, Rates $rates, Placing $placing, string $to): void
    {
        $left = Total::nought();
        $goods = Placing::own('goods_bought_inside', ConsolidationAccount::COST_OF_SALES);
        $count = 0;

        foreach ([[$sold, Part::SOLD, $bought[0]], [$bought, Part::BOUGHT, $sold[0]]] as [[$taken, $postings], $kind, $other]) {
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

                $part = $this->takenOut($kind, $taken, $posting, $place, self::share($sold[0], $bought[0], $posting->on), $rates->flow($taken, $posting->on), $match);
                $sheet->add($place, $part);
                $out->dealtOn[$taken->company.':'.$other->company.':'.$place->code] = true;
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
    private function owed(Sheet $sheet, int $match, array $sold, array $bought, Rates $rates, Placing $placing): void
    {
        $left = Total::nought();
        $count = 0;

        foreach ([$sold, $bought] as [$taken, $postings]) {
            foreach ($postings as $posting) {
                $place = $placing->of($taken->company, $posting->account);

                if ($place === null || ! in_array($place->class, ConsolidationAccount::BALANCES, true)) {
                    continue;
                }

                $part = $this->takenOut(Part::OWED, $taken, $posting, $place, self::share($sold[0], $bought[0]), $rates->closing($taken->company, $taken->currency), $match);
                $sheet->add($place, $part);
                $count++;
                $left = $left->plus(Total::of([$part])->times(BigDecimal::of($place->class === ConsolidationAccount::ASSET ? -1 : 1)));
            }
        }

        if ($count > 0) {
            $this->difference($sheet, Placing::own('difference_in_balances', ConsolidationAccount::ASSET), $match, $left);
        }
    }

    /**
     * Of two shares the smaller: what a company taken by half did with the group is in the report by half.
     *
     * @param  string|null  $on  a day of the period, or null for what stands at the end of it
     */
    public static function share(Taken $one, Taken $other, ?string $on = null): BigDecimal
    {
        [$ours, $theirs] = [$one->shareOn($on), $other->shareOn($on)];

        return $ours->isLessThan($theirs) ? $ours : $theirs;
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
