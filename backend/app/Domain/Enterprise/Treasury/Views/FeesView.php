<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Treasury\Exchanges;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Enterprise\Treasury\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Liquidity\MoneyCosts;
use App\Models\LegalEntity;

/** What it cost to be paid, to hold money and to exchange it, each cost once however often it was told. */
final class FeesView implements View
{
    use OfMoney;

    public const KEY = 'treasury.fees';

    private const FIGURES = ['payments' => 'payment_fees', 'payouts' => 'payout_fees', 'disputes' => 'dispute_fees', 'bank' => 'bank_fees'];

    public function __construct(private readonly Exchanges $exchanges, private readonly Holdings $holdings, private readonly WhatStandsOut $standsOut, private readonly Payouts $payouts) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('fees.title'), self::say('fees.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D05.09'], ['charges', 'payouts', 'movements', 'disputes']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        // Without the right to what stands at the bank nothing there is asked about, and what the bank took is told as closed.
        $banks = $ask->has(P::FINANCE_VIEW_BANK_BALANCES) ? $this->holdings->banks($ask->companies) : [];
        ['exchanges' => $exchanged, 'is_all' => $isAll] = $this->exchanges->of($companies, $banks, $ask->days->startDate(), $ask->days->endDate());
        $costs = $this->costs($ask, $companies, $exchanged);
        $leftOut = self::leftOut($ask, $this->holdings);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::atAGlance($ask, $companies, $costs))
            ->block('questions', self::say('blocks.questions'), fn (): ?Sentences => $this->questions($ask, $companies, $banks))
            ->block('costs', self::say('blocks.costs'), static fn (): Table => self::parts($ask, $companies, $costs))
            ->block('left_out', self::say('blocks.left_out'), static fn (): ?Sentences => self::whoIsLeftOut($ask, $companies, $leftOut))
            ->answer(self::coverage($ask, ['charges', 'movements'], $leftOut), $isAll ? [] : [self::say('gaps.too_many_exchanges', ['n' => Exchanges::MOST])], method: self::say('fees.method'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $exchanged  as `Exchanges::of` gives them
     * @return array<int, array{rate: ?Metric, total: Metric, parts: array<string, array{amount: Metric, is_counted: bool}>}>
     */
    private function costs(Ask $ask, array $companies, array $exchanged): array
    {
        $spreads = [];

        foreach ($exchanged as $one) {
            $spreads[$one['company']][] = $one['cost'];
        }

        return array_combine(array_keys($companies), array_map(function (int $id, LegalEntity $company) use ($ask, $spreads): array {
            $told = self::figures($ask, $company, [...array_values(self::FIGURES), ...$ask->isAboutOne() ? ['payment_fee_rate'] : []]);
            $currency = self::currency($ask, $company);

            // A fee nobody told of is not nought, and a cost of exchanging that was not worked out is not either.
            return ['rate' => $told['payment_fee_rate'] ?? null] + MoneyCosts::of(array_map(static fn (string $one): Metric => $told[$one], self::FIGURES) + ['exchange' => ($spreads[$id] ?? []) === [] ? Metric::unavailable(Unavailable::NO_ACTIVITY) : Liquidity::total($spreads[$id], $currency)], $currency, $this->keptAlone($ask, $company, $told));
        }, array_keys($companies), $companies));
    }

    /**
     * What payers kept of their payouts where nobody told the fees of the payments behind them.
     *
     * @param  array<string, Metric>  $told
     */
    private function keptAlone(Ask $ask, LegalEntity $company, array $told): ?Metric
    {
        if (! $told['payment_fees']->isAvailable() || ! $told['payout_fees']->isAvailable()) {
            return null;
        }

        $of = ['payment_fees' => [], 'payout_fees' => []];

        foreach (self::by($ask, $company, array_keys($of), 'source', 500)->rows as $row) {
            foreach (array_keys($of) as $one) {
                $fee = $row->metrics[$one] ?? null;

                if (isset($row->keys['source']) && $fee?->money()?->isZero() === false) {
                    $of[$one][(int) $row->keys['source']] = $fee;
                }
            }
        }

        $twice = $this->payouts->whosePaymentsAreOf((int) $company->id, array_keys($of['payment_fees']), $ask->days->startDate(), $ask->days->endDate());

        return ($alone = array_diff_key($of['payout_fees'], $of['payment_fees'], array_flip($twice))) === [] ? null : Liquidity::total(array_values($alone), self::currency($ask, $company));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $costs
     */
    private static function atAGlance(Ask $ask, array $companies, array $costs): Figures|Table
    {
        if (! $ask->isAboutOne()) {
            return new Table('at_a_glance', self::say('blocks.at_a_glance'), [self::column('company', isMain: true), new Column('total', self::say('tiles.costs'), Column::FIGURE)], array_values(array_map(static fn (int $id, LegalEntity $one): array => self::row('company-'.$id, ['company' => self::whose($one), 'total' => $costs[$id]['total']], self::view('fees', $id)), array_keys($companies), $companies)), all: count($companies));
        }

        $its = $costs[$ask->companies[0]];

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile('costs', self::say('tiles.costs'), $its['total'], isMoreBetter: false, says: self::say('tiles.costs_says')), new Tile('payment_fee_rate', self::say('tiles.payment_fee_rate'), $its['rate'], isMoreBetter: false, says: self::say('tiles.payment_fee_rate_says')),
        ]);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $costs
     */
    private static function parts(Ask $ask, array $companies, array $costs): Table
    {
        $rows = [];

        foreach ($costs as $id => $of) {
            foreach ($of['parts'] as $part => $one) {
                $rows[] = self::row("{$part}-{$id}", ['cost' => self::say('costs.'.$part)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$id])]) + [
                    'amount' => $one['amount'], 'counted' => self::say($one['is_counted'] ? 'counted.yes' : ($one['amount']->isAvailable() ? 'counted.told_twice' : 'counted.not_told')),
                ], $part === 'exchange' ? self::view('currencies', $id) : null);
            }
        }

        return new Table('costs', self::say('blocks.costs'), array_values(array_filter([self::column('cost', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('amount', Column::FIGURE), self::column('counted')])), $rows, all: count($rows));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks
     */
    private function questions(Ask $ask, array $companies, array $banks): ?Sentences
    {
        $said = [];

        // Of several companies each is looked at on its own page.
        if (! $ask->isAboutOne()) {
            return null;
        }

        foreach ($this->standsOut->in($companies, $this->holdings->banksNow($ask->companies), $ask->days, $this->holdings->today($ask->companies))['questions'] as $one) {
            if (in_array($one->kind, ['fee_new', 'fee_higher'], true)) {
                $company = (int) $banks[$one->source]->legal_entity_id;
                $said[] = ['said' => WhatStandsOut::said($one, $companies[$company], $banks[$one->source]->name), 'tone' => Block::WATCH, 'link' => WhatStandsOut::link($one, $company)];
            }
        }

        return $said === [] ? null : new Sentences('questions', self::say('blocks.questions'), array_slice($said, 0, 8));
    }
}
