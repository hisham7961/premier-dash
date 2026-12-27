<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\GroupSum;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Brick\Math\RoundingMode;

/**
 * Several companies beside each other, and together where that is true. A figure is added only where each of them tells
 * the same one, at a rate that is named, and what they have with each other is taken out where a report of the group
 * knows it. The sum of a group is a sum and no purse: what one company holds is not there for another to spend.
 */
final class CompaniesView implements View
{
    use OfTower;

    public const KEY = 'tower.companies';

    /** What can be asked of every company, whatever it does. The books first, then the shops, then the banks. */
    private const FIGURES = ['ledger_revenue', 'revenue', 'gross_profit', 'store_sales', 'received', 'operating_expenses'];

    /** So many stand beside each other in one block. */
    private const BESIDE = 5;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'tower', self::say('companies.title'), self::say('companies.about'), permissions: [], asks: ['D09.02', 'D09.14', 'S12.1.4'], datasets: [...TowerMoved::DATASETS, 'orders', 'movements']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $currency = $ask->currency ?? FigureNow::currencyOf(reset($companies));
        $open = MetricRegistry::readableBy($ask->reader, self::FIGURES);
        [$from, $until] = [$ask->days->startDate(), $ask->days->endDate()];
        $told = $own = [];

        foreach ($open === [] ? [] : $companies as $id => $one) {
            $own[$id] = FigureNow::currencyOf($one);
            $told[$id] = app(FigureNow::class)->of($id, $open, $from, $until, $own[$id]);
        }

        $sums = count($companies) < 2 ? [] : self::sums($ask, $open, $told, $companies, $currency);

        return Building::for($ask)
            ->block('one', self::say('blocks.beside'), static fn (): ?Sentences => count($companies) > 1 ? null : new Sentences('one', self::say('blocks.beside'), [['said' => self::say('companies.only_one'), 'tone' => Block::UNKNOWN, 'link' => null]]))
            ->block('beside', self::say('blocks.beside'), static fn (): ?Table => count($companies) < 2 ? null : self::each($told, $open, $companies, $own))
            ->block('alike', self::say('blocks.alike'), static fn (): ?Beside => self::alike($told, $companies, $currency))
            ->block('sums', self::say('blocks.sums'), static fn (): ?Table => self::whole('sums', [self::column('figure', isMain: true), self::figures('sum', true), self::column('of'), self::figures('between'), self::column('missing')], $sums, self::say('companies.no_purse')))
            ->block('rates', self::say('blocks.rates'), static fn (): ?Sentences => self::rates($ask, $told, $companies, $currency))
            ->answer(self::coverageOf($ask, $told, $companies), self::onlyBooks($ask), self::say('companies.method', ['currency' => $currency]), now()->toImmutable());
    }

    /** Each in its own currency, as its own page tells it. */
    private static function each(array $told, array $open, array $companies, array $own): Table
    {
        $shown = array_slice(array_values(array_filter($open, static fn (string $one): bool => array_any($told, static fn (array $its): bool => $its[$one]->isAvailable()))), 0, 4);
        $rows = [];

        foreach ($companies as $id => $one) {
            $rows[] = self::row('company-'.$id, [
                'company' => self::whose($one), 'currency' => $own[$id] ?? '', ...array_combine($shown, array_map(static fn (string $figure): Metric => $told[$id][$figure], $shown)),
            ], self::view('health', $id));
        }

        $figure = static fn (string $one): Column => new Column($one, self::say('as_told', ['what' => ['en' => MetricRegistry::get($one)->label, 'ar' => MetricRegistry::get($one)->labelAr]]), Column::FIGURE, $one === ($shown[0] ?? null));

        return self::whole('beside', [self::column('company', isMain: true), self::column('currency', isMain: $shown === []), ...array_map($figure, $shown)], $rows, self::say('companies.beside_says'));
    }

    /**
     * Beside each other by share only, and only among companies of one kind of business: two amounts of different houses
     * say which is larger and not which does better.
     */
    private static function alike(array $told, array $companies, string $currency): ?Beside
    {
        if (count($companies) < 2) {
            return null;
        }

        $kinds = [];

        foreach ($companies as $id => $one) {
            $kind = app(EnterpriseHealth::class)->modelOf($one);
            $kind === null || $kinds[$kind][] = $id;
        }

        usort($kinds, static fn (array $one, array $other): int => count($other) <=> count($one));
        $same = array_slice($kinds[0] ?? [], 0, self::BESIDE);

        if (count($same) < 2) {
            return null;
        }

        $values = array_filter(array_combine($same, array_map(static fn (int $id): ?Metric => self::margin($told[$id] ?? []), $same)));

        return count($values) < 2 ? null : new Beside('alike', self::say('blocks.alike'), array_map(static fn (int $id): array => ['key' => 'c'.$id, 'title' => self::whose($companies[$id]), 'link' => self::view('health', $id)], $same), [[
            'key' => 'margin', 'title' => self::say('companies.margin'), 'values' => array_combine(array_map(static fn (int $id): string => 'c'.$id, $same), array_map(static fn (int $id): Metric => $values[$id] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $same)), 'better' => null,
        ]], self::say('companies.alike_says'));
    }

    /** @param  array<string, Metric>  $its */
    private static function margin(array $its): ?Metric
    {
        [$profit, $sales] = [($its['gross_profit'] ?? null)?->money(), ($its['revenue'] ?? null)?->money()];

        return $profit === null || $sales === null || ! $sales->isPositive() ? null : Unit::on(Metric::ok($profit->amount->multipliedBy(100)->dividedBy($sales->amount, 1, RoundingMode::HalfUp))->asSureAs($its['gross_profit'], $its['revenue']), Unit::PERCENT);
    }

    /** @return list<array<string, mixed>> */
    private static function sums(Ask $ask, array $open, array $told, array $companies, string $currency): array
    {
        $rows = [];

        foreach ($open as $figure) {
            $by = array_map(static fn (array $its): Metric => $its[$figure], $told);
            $some = array_filter($by, static fn (Metric $one): bool => $one->money() !== null);

            // One company alone is no sum, and which books tell more than one figure of the same money is told by its name.
            if (count($some) < 2) {
                continue;
            }

            $sum = app(GroupSum::class)->of($figure, $by, $companies, $currency, $ask->days->startDate(), $ask->days->endDate(), $ask->has(P::FINANCE_VIEW_CONSOLIDATION));
            $its = MetricRegistry::get($figure);
            $rows[] = self::row($figure, array_filter([
                'figure' => self::say('as_told', ['what' => ['en' => $its->label, 'ar' => $its->labelAr]]), 'sum' => $sum['sum'], 'of' => self::say('companies.so_many_of', ['n' => count($some) - count($sum['without_rate']), 'all' => count($companies)]), 'between' => $sum['between'],
                'missing' => self::sentence(array_map(static fn (int $id): Said => self::say(in_array($id, $sum['without_rate'], true) ? 'companies.no_rate' : 'companies.tells_nothing', ['company' => self::whose($companies[$id])]), [...$sum['silent'], ...$sum['without_rate']])),
            ], static fn (mixed $cell): bool => $cell !== null));
        }

        return $rows;
    }

    private static function rates(Ask $ask, array $told, array $companies, string $currency): ?Sentences
    {
        $all = [];

        foreach (count($companies) < 2 ? [] : array_keys(reset($told) ?: []) as $figure) {
            foreach (app(GroupSum::class)->of($figure, array_map(static fn (array $its): Metric => $its[$figure], $told), $companies, $currency, $ask->days->startDate(), $ask->days->endDate(), false)['rates'] as $one) {
                $all[$one['from'].$one['to']] = $one;
            }
        }

        return $all === [] ? null : new Sentences('rates', self::say('blocks.rates'), array_values(array_map(static fn (array $one): array => ['said' => self::say('companies.rate', $one), 'tone' => null, 'link' => null], $all)));
    }

    /** @return list<Covered> */
    private static function coverageOf(Ask $ask, array $told, array $companies): array
    {
        return array_values(array_map(static function (LegalEntity $one) use ($told): Covered {
            $is = array_any($told[(int) $one->id] ?? [], static fn (Metric $its): bool => $its->isAvailable());

            return new Covered((int) $one->id, 'tower', null, self::whose($one), $is ? Covered::COMPLETE : Covered::PARTIAL, seenAt: now()->toImmutable(), why: $is ? null : self::say('companies.tells_nothing', ['company' => self::whose($one)]));
        }, $companies));
    }
}
