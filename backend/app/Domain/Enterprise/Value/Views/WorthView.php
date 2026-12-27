<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Ledger;
use App\Domain\Enterprise\Value\Worth;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use Illuminate\Support\Collection;

/** What was thought, agreed on, carried out, measured and verified, beside each other and never added. What brought nothing or a loss stands as large as the rest. */
final readonly class WorthView implements View
{
    use OfWorth;

    public const KEY = 'excellence.value';

    public function __construct(private Ledger $ledger) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('value.title'), self::say('value.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.18', 'S11.1.4', 'D11.01.c'], [], isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $some = $this->ledger->of($ask->companies, $ask->days->startDate(), $ask->days->endDate());
        $currency = self::currency($ask);
        $worth = $this->ledger->worth($some, $companies, $currency);
        $closed = $this->ledger->closed($ask->companies);

        return Building::for($ask)
            ->block('words', self::say('blocks.words'), static fn (): Figures => new Figures('words', self::say('blocks.words'), array_map(static fn (string $one): Tile => new Tile($one, self::say('words.'.$one), $worth[$one]->amount, isMoreBetter: true, says: self::many($worth[$one])), EnterpriseValue::KINDS), self::say('value.words_say')))
            ->block('costs', self::say('blocks.costs'), static fn (): Table => self::costs($worth))
            ->block('companies', self::say('blocks.companies'), fn (): ?Table => $ask->isAboutOne() ? null : $this->byCompany($some, $companies, $currency))
            ->block('results', self::say('blocks.results'), static fn (): ?Table => self::results($ask, $some, $companies))
            ->answer([], [...($closed === 0 ? [] : [self::say('gaps.closed', ['n' => $closed])]), ...self::partly($worth)], self::say('value.method'));
    }

    private static function many(Worth $one): Said
    {
        return self::say($one->cut > 0 ? 'value.of_many_cut' : 'value.of_many', ['n' => $one->many, 'cut' => $one->cut]);
    }

    /** @param  array<string, Worth>  $worth */
    private static function costs(array $worth): Table
    {
        return self::whole('costs', [self::column('word', isMain: true), self::figures('amount', true), self::figures('cost', true), self::figures('net', true), self::figures('improvements')],
            array_map(static fn (string $one): array => self::row('word-'.$one, ['word' => self::say('words.'.$one), 'amount' => $worth[$one]->amount, 'cost' => $worth[$one]->cost, 'net' => $worth[$one]->net, 'improvements' => self::count($worth[$one]->many)]), EnterpriseValue::KINDS), self::say('value.costs_say'));
    }

    private function byCompany(Collection $some, array $companies, string $currency): Table
    {
        $rows = [];

        foreach ($companies as $id => $one) {
            $its = $this->ledger->worth($some->where('legal_entity_id', $id), [$id => $one], $currency);
            $rows[] = self::row('company-'.$id, ['company' => self::whose($one), ...array_map(static fn (Worth $each) => $each->amount, $its)], self::view('value', $id));
        }

        return self::whole('companies', [self::column('company', isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('words.'.$one), Column::FIGURE, in_array($one, [EnterpriseValue::ESTIMATED, EnterpriseValue::VERIFIED], true)), EnterpriseValue::KINDS)], $rows, self::say('value.companies_say'));
    }

    /** What came of those that were verified: the loss first, then what brought nothing, then what was won. */
    private static function results(Ask $ask, Collection $some, array $companies): ?Table
    {
        $order = ['lost' => 0, 'nothing' => 1, 'won' => 2];
        $rows = $some->whereNotNull('outcome')->sortBy(static fn (EnterpriseImprovement $one): array => [$order[$one->outcome], (int) $one->id])->map(static function (EnterpriseImprovement $one) use ($companies): array {
            $values = $one->values->keyBy('kind');

            return self::row('result-'.$one->id, [
                'title' => ImprovementTold::title($one), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'outcome' => ['said' => self::say('outcomes.'.$one->outcome), 'tone' => match ($one->outcome) {
                    'won' => Block::GOOD, 'nothing' => Block::WATCH, default => Block::ACT
                }],
                'estimated' => Ledger::amount($values->get(EnterpriseValue::ESTIMATED)), 'verified' => Ledger::amount($values->get(EnterpriseValue::VERIFIED)), 'net' => Ledger::net($values->get(EnterpriseValue::VERIFIED)),
            ], Improvements::page($one));
        })->values()->all();

        return $rows === [] ? null : self::table($ask, 'results', [self::column('title', isMain: true), self::ofWhom($ask), self::column('outcome', Column::STATE, true), self::figures('estimated'), self::figures('verified', true), self::figures('net')], $rows, self::say('value.results_say'));
    }

    /**
     * @param  array<string, Worth>  $worth
     * @return list<Said>
     */
    private static function partly(array $worth): array
    {
        $gaps = [];

        foreach ($worth as $word => $one) {
            $one->costless > 0 && $gaps[] = self::say('gaps.costless', ['n' => $one->costless, 'word' => self::say('words.'.$word)]);
            $one->moved > 0 && $gaps[] = self::say('gaps.moved', ['n' => $one->moved, 'word' => self::say('words.'.$word)]);
        }

        return $gaps;
    }
}
