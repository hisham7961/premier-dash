<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Assurance\LeakTold;
use App\Domain\Enterprise\Assurance\Missing;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Enterprise\Value\Ledger;
use App\Domain\Enterprise\Value\Views\OfWorth;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;

/**
 * What the two pages about missing money share: by kind and age with what is done about it, one by one, and what is no leak
 * and why. The four places money can be missing at stand beside each other, for one sale can be missing at two of them.
 */
trait OfLeaks
{
    use OfWorth;

    private static function defined(string $key, string $area, string $right): ViewDefinition
    {
        return new ViewDefinition($key, $area, self::say('leaks.title'), self::say('leaks.about_'.$area), [$right], ['D11.01', 'D11.01.a', 'S3.4.7'], ['orders', 'charges', 'bills', 'subscriptions', 'payouts'], isKept: false);
    }

    /** @param  list<string>|null  $of  only these kinds, or all of them */
    private static function told(Ask $ask, ?array $of = null): Answer
    {
        $companies = self::companies($ask);
        $all = $of ?? array_merge(...array_values(LeakKinds::PLACES));
        $kinds = array_values(array_intersect($all, LeakKinds::openTo($ask->reader)));
        $today = app(EntityClock::class)->today(reset($companies))->toDateString();
        $sums = $kinds === [] ? [] : Missing::sums($ask->companies, $kinds, $today);
        $suspected = array_values(array_filter($sums, static fn (object $one): bool => $one->is_suspected));
        $currency = self::currency($ask);

        return Building::for($ask)
            ->block('missing', self::say('blocks.missing'), static fn (): Figures => self::places($ask, $companies, $kinds, $suspected, $currency, $today))
            ->block('by_age', self::say('blocks.by_age'), static fn (): Block => self::byAge($ask, $companies, $suspected, $currency, $today) ?? self::nothing('by_age'))
            ->block('one_by_one', self::say('blocks.one_by_one'), static fn (): ?Table => $suspected === [] ? null : self::oneByOne($ask, $companies, $kinds))
            ->block('no_leak', self::say('blocks.no_leak'), static fn (): ?Table => self::noLeak($ask, $companies, array_values(array_filter($sums, static fn (object $one): bool => ! $one->is_suspected)), $currency, $today))
            ->answer(self::coverage($ask, ['orders', 'charges', 'bills', 'subscriptions', 'payouts']), self::unknown($companies, count(array_diff($all, $kinds))), self::say('leaks.method'));
    }

    private static function places(Ask $ask, array $companies, array $kinds, array $suspected, string $currency, string $today): Figures
    {
        $tiles = [];

        foreach (LeakKinds::PLACES as $place => $its) {
            if (array_intersect($its, $kinds) !== []) {
                $some = array_values(array_filter($suspected, static fn (object $one): bool => in_array($one->kind, $its, true)));
                $tiles[] = new Tile($place, self::say('places.'.$place), self::sum($some, 'exposure', $companies, $currency, $today), isMoreBetter: false, says: self::say('leaks.suspected_in', ['n' => array_sum(array_column($some, 'many'))]));
            }
        }

        $came = $kinds === [] ? [] : Missing::cameBack($ask->companies, $kinds, $ask->days->startDate(), $ask->days->endDate());
        $tiles[] = new Tile('recovered', self::say('tiles.recovered'), self::sum($came, 'amount', $companies, $currency, $ask->days->endDate()), isMoreBetter: true, says: self::say('tiles.recovered_says'));

        // What came in is a figure; that it came because of what was done is said by somebody who looked at it.
        if ($ask->has(P::ENTERPRISE_VIEW_OPERATIONS)) {
            $ledger = app(Ledger::class);
            $worth = $ledger->worth($ledger->of($ask->companies, $ask->days->startDate(), $ask->days->endDate())->where('kind', EnterpriseImprovement::LEAK), $companies, $currency)[EnterpriseValue::VERIFIED];
            $tiles[] = new Tile('verified', self::say('tiles.verified'), $worth->amount, isMoreBetter: true, says: self::say('tiles.verified_says'));
        }

        return new Figures('missing', self::say('blocks.missing'), $tiles, self::say('leaks.places_say'));
    }

    private static function byAge(Ask $ask, array $companies, array $suspected, string $currency, string $today): ?Table
    {
        [$groups, $rows] = [[], []];

        foreach ($suspected as $one) {
            $groups[$one->company.'-'.$one->kind][] = $one;
        }

        foreach ($groups as $at => $some) {
            $of = static fn (int $age): Metric => self::sum(array_values(array_filter($some, static fn (object $one): bool => (int) $one->age === $age)), 'exposure', $companies, $currency, $today);
            $rows[] = self::row('kind-'.$at, ['kind' => LeakTold::kind($some[0]->kind), 'company' => self::whose($companies[(int) $some[0]->company]), 'place' => self::say('places.'.LeakKinds::placeOf($some[0]->kind)), 'cases' => self::count(array_sum(array_column($some, 'many'))), 'followed' => self::count(array_sum(array_column($some, 'followed'))),
                'up_to_30' => $of(0), 'up_to_90' => $of(1), 'up_to_180' => $of(2), 'older' => $of(3)]);
        }

        return self::whole('by_age', [self::column('kind', isMain: true), self::ofWhom($ask), self::column('place'), self::figures('cases', true), self::figures('followed', true), self::figures('up_to_30'), self::figures('up_to_90'), self::figures('up_to_180'), self::figures('older')], $rows, self::say('leaks.by_age_says'));
    }

    private static function oneByOne(Ask $ask, array $companies, array $kinds): Table
    {
        ['rows' => $found, 'all' => $all] = Missing::suspected($ask->companies, $kinds, $ask->page, $ask->size);
        $columns = array_values(array_filter([self::column('kind', isMain: true), self::ofWhom($ask), self::column('about', isMain: true), self::figures('exposure', true), self::column('since', Column::DAY), self::column('done', Column::STATE, true)]));
        $rows = array_map(static fn (object $one): array => self::row($one->what.'-'.$one->id, [
            'kind' => LeakTold::kind($one->kind), 'company' => self::whose($companies[(int) $one->company]), 'about' => self::plain((string) $one->about_key), 'exposure' => Metric::ok(Money::fromDatabase($one->exposure, trim($one->currency))), 'since' => substr((string) $one->since, 0, 10),
            'done' => match (true) {
                $one->followed !== null => ['said' => self::say('stages.'.$one->stage), 'tone' => Block::GOOD], $one->is_asked => ['said' => self::say('leaks.is_asked'), 'tone' => Block::WATCH], default => ['said' => self::say('leaks.nobody'), 'tone' => Block::ACT],
            },
        ], $one->what === 'case' ? '/enterprise/cases/'.$one->id.'?entity='.$one->company : LeakTold::at((int) $one->id, (int) $one->company)), $found);

        return new Table('one_by_one', self::say('blocks.one_by_one'), $columns, self::fitted($columns, $rows), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: self::say('leaks.one_by_one_says'));
    }

    private static function noLeak(Ask $ask, array $companies, array $explained, string $currency, string $today): ?Table
    {
        [$groups, $rows] = [[], []];

        foreach ($explained as $one) {
            $groups[$one->company.'-'.$one->kind.'-'.$one->reason][] = $one;
        }

        foreach ($groups as $at => $some) {
            $rows[] = self::row('why-'.$at, ['kind' => LeakTold::kind($some[0]->kind), 'company' => self::whose($companies[(int) $some[0]->company]), 'reason' => self::say('reasons.'.$some[0]->reason), 'cases' => self::count(array_sum(array_column($some, 'many'))), 'amount' => self::sum($some, 'exposure', $companies, $currency, $today)]);
        }

        return self::whole('no_leak', [self::column('kind', isMain: true), self::ofWhom($ask), self::column('reason', isMain: true), self::figures('cases', true), self::figures('amount', true)], $rows, self::say('leaks.no_leak_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @return list<Said>
     */
    private static function unknown(array $companies, int $closed): array
    {
        return [
            ...($closed === 0 ? [] : [self::say('gaps.kinds_closed', ['n' => $closed])]),
            ...array_values(array_map(static fn (LegalEntity $one): Said => self::say('gaps.no_agreements', ['company' => self::whose($one)]), array_filter($companies, static fn (LegalEntity $one): bool => ! app(WhatWasPromisedUs::class)->isKnown((int) $one->id)))),
        ];
    }
}
