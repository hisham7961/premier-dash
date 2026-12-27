<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holdings;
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

    public function __construct(private readonly Movements $movements, private readonly Holdings $holdings, private readonly WhatStandsOut $standsOut) {}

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
        $chosen = $ask->only(Filter::SOURCE) === null ? $banks : array_intersect_key($banks, [(int) $ask->only(Filter::SOURCE) => true]);
        [$from, $to] = [$ask->days->startDate(), $ask->days->endDate()];
        ['questions' => $questions, 'is_all' => $isAll] = $this->standsOut->in($companies, $chosen, $ask->days, $this->holdings->today($ask->companies));

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('questions', self::say('blocks.questions'), static fn (): ?Sentences => self::questions($questions, $companies, $banks))
            ->block('movements', self::say('blocks.movements'), fn (): Table => $this->rows($ask, $companies, $chosen, $from, $to))
            ->answer(self::coverage($ask, ['movements', 'balances']), $isAll ? [] : [self::say('gaps.not_all_looked_at', ['n' => Movements::MOST_LOOKED_AT])], self::say('movements.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        $told = self::glance($ask, $companies, self::FIGURES, 'movements');
        $moved = $ask->isAboutOne() ? $this->movements->betweenOwn($ask->companies, $ask->days->startDate(), $ask->days->endDate()) : [];

        if (! $told instanceof Figures || $moved === []) {
            return $told;
        }

        // Money that went from one account of the company to another came in nowhere and went out nowhere.
        $by = array_column($told->tiles, null, 'key');
        $less = Liquidity::withoutOwn($by['received']->value, $by['paid_from_bank']->value, $moved[$ask->companies[0]]);

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile('received', self::say('tiles.received'), $less['in'], says: self::say('tiles.without_own')), new Tile('paid_from_bank', self::say('tiles.paid_from_bank'), $less['out'], says: self::say('tiles.without_own')), $by['bank_net'], $by['received_from_payouts'],
        ]);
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
