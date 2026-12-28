<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Treasury\Movement;
use App\Domain\Enterprise\Treasury\Movements;
use App\Domain\Enterprise\Treasury\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\MoneyAnomalies\Question;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseMovementWord;
use App\Models\LegalEntity;
use App\Models\User;

/** What moved at the banks, what each movement settles, and what somebody should look at. */
final class MovementsView implements OffersItsOwn, View
{
    use OfMoney;

    public const KEY = 'treasury.movements';

    private const FIGURES = ['received', 'paid_from_bank', 'bank_net', 'received_from_payouts'];

    private const MOST_ASKED = 8;

    public function __construct(private readonly Movements $movements, private readonly Holdings $holdings, private readonly WhatStandsOut $standsOut, private readonly InOneCurrency $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('movements.title'), self::say('movements.about'), [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES], ['D05.01', 'D05.14'], ['movements', 'balances', 'payouts'], [Filter::STATE, Filter::SOURCE]);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('standing.'.$one)], ['open', 'explained', 'pending', 'reversed'])];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $banks = $this->holdings->banks($ask->companies);
        $leftOut = self::leftOut($ask, $this->holdings);
        $chosen = $ask->only(Filter::SOURCE) === null ? $banks : array_intersect_key($banks, [(int) $ask->only(Filter::SOURCE) => true]);
        [$from, $to] = [$ask->days->startDate(), $ask->days->endDate()];
        ['questions' => $questions, 'is_all' => $isAll] = $this->standsOut->in($companies, array_intersect_key($chosen, $this->holdings->banksNow($ask->companies)), $ask->days, $this->holdings->today($ask->companies));

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies, $banks))
            ->block('questions', self::say('blocks.questions'), static fn (): ?Sentences => self::questions($questions, $companies, $banks))
            ->block('movements', self::say('blocks.movements'), fn (): Table => $this->rows($ask, $companies, $chosen, $from, $to))
            ->block('left_out', self::say('blocks.left_out'), static fn (): ?Sentences => self::whoIsLeftOut($ask, $companies, $leftOut))
            ->answer(self::coverage($ask, ['movements', 'balances'], $leftOut), $isAll ? [] : [self::say('gaps.not_all_looked_at', ['n' => Movements::MOST_LOOKED_AT])], self::say('movements.method'));
    }

    /**
     * Money that went from one account of the company to another came in nowhere and went out nowhere. It is the same amount
     * whether the company is looked at alone or beside others.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks
     */
    private function atAGlance(Ask $ask, array $companies, array $banks): Figures|Table
    {
        $told = array_map(fn (LegalEntity $one): array => $this->withoutOwn($ask, $one, $banks, $ask->days), $companies);
        $says = array_column($told, 'says');

        if (! $ask->isAboutOne()) {
            return new Table('at_a_glance', self::say('blocks.at_a_glance'), [self::column('company', isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('tiles.'.$one), Column::FIGURE), self::FIGURES)],
                array_values(array_map(static fn (int $id, LegalEntity $one): array => self::row('company-'.$id, ['company' => self::whose($one), ...$told[$id]['figures']], self::view('movements', $id)), array_keys($companies), $companies)), all: count($companies),
                says: $says === [] ? null : self::say('tiles.'.(in_array('own_left_in', $says, true) ? 'own_left_in' : 'without_own')));
        }

        $its = $told[$ask->companies[0]];
        $before = $ask->against === null ? [] : $this->withoutOwn($ask, $companies[$ask->companies[0]], $banks, $ask->against)['figures'];

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_map(static fn (string $one): Tile => new Tile($one, self::say('tiles.'.$one), $its['figures'][$one], $before[$one] ?? null,
            says: self::say('tiles.'.(isset($its['says']) && in_array($one, ['received', 'paid_from_bank'], true) ? $its['says'] : $one.'_says'))), self::FIGURES));
    }

    /**
     * What came in and went out of one company without what it moved between its own accounts, each side at the rate its
     * movement was counted with.
     *
     * @param  array<int, object>  $banks
     * @return array{figures: array<string, Metric>, says?: string} what to say of the transfers, where there are any
     */
    private function withoutOwn(Ask $ask, LegalEntity $company, array $banks, DateRange $days): array
    {
        $figures = self::figures($ask, $company, self::FIGURES, $days);
        $own = $this->movements->betweenOwn([(int) $company->id], $banks, $days->startDate(), $days->endDate())[(int) $company->id] ?? null;

        if ($own === null) {
            return ['figures' => $figures];
        }

        $isAll = $own['are_all_seen'];
        $sides = ['in' => [], 'out' => []];

        foreach ($own['sides'] as $one) {
            $turned = $this->rates->of($company, Metric::ok($one['amount']->abs()), self::currency($ask, $company), $one['day'])['amount']->money();
            $turned === null ? $isAll = false : $sides[$one['amount']->isNegative() ? 'out' : 'in'][] = $turned;
        }

        $less = Liquidity::withoutOwn($figures['received'], $figures['paid_from_bank'], $sides['in'], $sides['out']);
        // Of a transfer only one side of which lies in the days the net knows one side too.
        $net = $sides['in'] === [] && $sides['out'] === [] ? $figures['bank_net'] : Liquidity::less($less['in'], $less['out']);

        return ['figures' => ['received' => $less['in'], 'paid_from_bank' => $less['out'], 'bank_net' => $net] + $figures, 'says' => $isAll ? 'without_own' : 'own_left_in'];
    }

    /**
     * @param  list<Question>  $questions
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks
     */
    private static function questions(array $questions, array $companies, array $banks): ?Sentences
    {
        $said = array_map(static fn (Question $one): array => ['said' => WhatStandsOut::said($one, $companies[(int) $banks[$one->source]->legal_entity_id], $banks[$one->source]->name), 'tone' => Block::WATCH, 'link' => WhatStandsOut::link($one, (int) $banks[$one->source]->legal_entity_id)],
            array_slice(array_values(array_filter($questions, static fn (Question $one): bool => isset($banks[$one->source]))), 0, self::MOST_ASKED));

        if (count($questions) > self::MOST_ASKED) {
            $said[] = ['said' => self::say('asks.more', ['n' => count($questions) - self::MOST_ASKED]), 'tone' => Block::WATCH, 'link' => null];
        }

        return $said === [] ? null : new Sentences('questions', self::say('blocks.questions'), $said, self::say('movements.questions_say'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks
     */
    private function rows(Ask $ask, array $companies, array $banks, string $from, string $to): Table
    {
        ['rows' => $rows, 'all' => $all] = $this->movements->page($ask->companies, $banks, $from, $to, $ask->only(Filter::STATE) === null ? null : (string) $ask->only(Filter::STATE), $ask->page, $ask->size);
        $words = $ask->has(P::ENTERPRISE_VIEW_BANK_DETAILS) && $rows !== [] ? Read::wordsOfTheBank($ask->companies, array_map(static fn (Movement $one): int => $one->id, $rows), $ask->reader) : null;

        return new Table('movements', self::say('blocks.movements'), array_values(array_filter([
            self::column('day', Column::DAY), $ask->isAboutOne() ? null : self::column('company'), self::column('account', isMain: true), self::column('amount', Column::FIGURE), self::column('kind'), self::column('settles'), self::column('state', Column::STATE), $words === null ? null : self::column('words'),
        ])), array_map(static fn (Movement $one): array => self::row('movement-'.$one->id, [
            'day' => $one->day, 'account' => $one->account, 'amount' => Metric::ok($one->amount), 'kind' => self::say('movement_kinds.'.$one->kind), 'settles' => self::settles($one),
            'state' => Column::state(self::say('standing.'.$one->standing()), $one->standing() === 'open' ? Block::WATCH : null),
        ] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one->company])]) + ($words === null ? [] : ['words' => $words[$one->id] ?? null]), self::wayOf('movement', $one->source, $one->key, $one->company)), $rows),
            $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: self::say($words === null ? 'movements.words_are_closed' : 'movements.rows_say'));
    }

    private static function settles(Movement $one): ?Said
    {
        return match (true) {
            $one->is !== null && in_array($one->is, EnterpriseMovementWord::KINDS, true) => self::say('is_a.'.$one->is),
            $one->settles !== null => self::say('settles.'.(in_array($one->settles['kind'], ['payout', 'charge', 'refund', 'invoice'], true) ? $one->settles['kind'] : 'other'), ['key' => $one->settles['key']]),
            default => null,
        };
    }
}
