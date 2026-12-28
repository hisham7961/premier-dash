<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\Rented;
use App\Domain\Enterprise\Operations\ThereTwice;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\WhatStandsOut as OfTheMoney;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\MoneyAnomalies\MoneyAnomalies;

/** What seems to be there twice: tools, suppliers, steps and payments. Each is a question, with what else could be behind it. */
final readonly class TwiceView implements View
{
    use OfWork;

    public const KEY = 'excellence.twice';

    public function __construct(private OfTheMoney $money, private Holdings $holdings) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('twice.title'), self::say('twice.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.12'], [...self::RESTS, 'resources', 'movements', 'balances']);
    }

    public function answer(Ask $ask): Answer
    {
        $looks = self::looks($ask);

        return Building::for($ask)
            ->block('tools_twice', self::say('blocks.tools_twice'), static fn (): Block => self::tools($ask) ?? self::nothing('tools_twice'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('suppliers_twice', self::say('blocks.suppliers_twice'), static fn (): Block => self::suppliers($ask) ?? self::nothing('suppliers_twice'), P::PURCHASES_VIEW)
            ->block('steps_twice', self::say('blocks.steps_twice'), static fn (): ?Table => self::steps($ask, $looks))
            ->block('payments_twice', self::say('blocks.payments_twice'), fn (): Block => $this->payments($ask) ?? self::nothing('payments_twice'), P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES)
            ->answer(self::coverage($ask, [...self::RESTS, 'resources']), [...self::gaps($ask, $looks), ...self::toolsUntold($ask)], self::say('twice.method'));
    }

    private static function tools(Ask $ask): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach (Rented::together(Rented::of($ask->companies)) as $at => $same) {
            $prices = array_filter(array_column($same, 'price'));
            $currencies = array_unique(array_map(static fn (mixed $one): string => $one->currency, $prices));
            $where = array_map(static fn (array $one): array => [$companies[$one['company']], $one['from']], $same);
            $said = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_unique(array_map(static fn (array $one): string => $ask->isAboutOne() ? $one[1] : $one[0]->displayName($locale).' ('.$one[1].')', $where)));
            $rows[] = self::row('tool-'.$at, [
                'what' => self::plain($same[0]['name']), 'where' => self::say('as_told', ['what' => ['en' => $said('en'), 'ar' => $said('ar')]]), 'times' => self::count(count($same)),
                'price' => count($prices) === count($same) && count($currencies) === 1 ? Metric::ok(array_reduce(array_slice(array_values($prices), 1), static fn ($sum, $one) => $sum->plus($one), reset($prices))) : self::money(null, null),
                'could_be' => self::say('twice.besides.tool'),
            ]);
        }

        return self::whole('tools_twice', [self::column('what', isMain: true), self::column('where', isMain: true), self::figures('times'), self::figures('price', true), self::column('could_be')], $rows, self::say('twice.tools_says'));
    }

    private static function suppliers(Ask $ask): ?Table
    {
        $rows = [];

        foreach (self::companies($ask) as $id => $company) {
            foreach (ThereTwice::suppliers($company) as $at => $one) {
                $rows[] = self::row("supplier-{$id}-{$at}", ['what' => self::plain($one['name']), 'company' => self::whose($company), 'same' => self::say('twice.same_'.$one['by']), 'times' => self::count($one['many']), 'could_be' => self::say('twice.besides.supplier')]);
            }
        }

        return self::whole('suppliers_twice', [self::column('what', isMain: true), self::ofWhom($ask), self::column('same', isMain: true), self::figures('times'), self::column('could_be')], $rows, self::say('twice.suppliers_says'));
    }

    /** @param  array<int, array<string, LookedAt>>  $looks */
    private static function steps(Ask $ask, array $looks): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                foreach (ThereTwice::steps($look) as $one) {
                    $rows[] = self::row("step-{$id}-{$process}-{$one['step']}", ['step' => Processes::step($process, $one['step']), 'process' => self::name($look), 'company' => self::whose($companies[$id]), 'times' => self::count($one['times']), 'cases' => self::count($one['cases']), 'could_be' => self::say('twice.besides.step')], self::view('process', $id, ['process' => $process]));
                }
            }
        }

        return self::whole('steps_twice', [self::column('step', isMain: true), self::column('process', isMain: true), self::ofWhom($ask), self::figures('times', true), self::figures('cases'), self::column('could_be')], $rows, self::say('twice.steps_says'));
    }

    /** What the money of the companies already asks: it is found there and told here, with the way to where it is settled. */
    private function payments(Ask $ask): ?Sentences
    {
        $companies = self::companies($ask);
        $banks = $this->holdings->banksNow($ask->companies);
        $said = [];

        foreach ($this->money->in($companies, $banks, $ask->days, $this->holdings->today($ask->companies))['questions'] as $one) {
            if ($one->kind === MoneyAnomalies::TWICE) {
                $company = (int) $banks[$one->source]->legal_entity_id;
                $said[] = ['said' => OfTheMoney::said($one, $companies[$company], (string) $banks[$one->source]->name), 'tone' => Block::WATCH, 'link' => OfTheMoney::link($one, $company)];
            }
        }

        return $said === [] ? null : new Sentences('payments_twice', self::say('blocks.payments_twice'), array_slice($said, 0, 20), self::say('twice.payments_says'));
    }
}
