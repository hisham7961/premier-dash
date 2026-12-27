<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Planning\Commitment;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/** The words and the lines the pages of budgets share. */
trait OfPlans
{
    /** @param  array<string, string|int|array{en: string, ar: string}|Said>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_plan.'.$what, $with);
    }

    /** @return array<int, LegalEntity> by their number, in the order they were asked for */
    private static function companies(Ask $ask): array
    {
        $found = NamedCompanies::of($ask->companies);

        return array_filter(array_combine($ask->companies, array_map(static fn (int $one): ?LegalEntity => $found->get($one), $ask->companies)));
    }

    private static function whose(LegalEntity $company): Said
    {
        return self::say('as_told', ['what' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]]);
    }

    private static function currency(Ask $ask, LegalEntity $company): string
    {
        return $ask->currency ?? FigureNow::currencyOf($company);
    }

    /** What is planned, and for which part of the company. */
    private static function called(HeldPlan $one): Said
    {
        $figure = MetricRegistry::get($one->subject->measure);

        return self::say($one->isApproved() ? 'views.called' : 'views.called_unapproved', ['figure' => ['en' => $figure->label, 'ar' => $figure->labelAr], 'part' => ['en' => $one->label, 'ar' => $one->labelAr ?? $one->label], 'number' => (string) $one->number]);
    }

    private static function pageOf(HeldPlan $one, int $company): string
    {
        return $one->version === null ? '/budgets' : '/enterprise/budgets/'.$one->version.'?entity='.$company;
    }

    /**
     * Commitments this reader may be told of, and the kinds they may not.
     *
     * @param  list<Commitment>  $all
     * @return array{list<Commitment>, list<string>}
     */
    private static function open(Ask $ask, array $all): array
    {
        $open = array_values(array_filter($all, static fn (Commitment $one): bool => array_all($one->needs(), $ask->has(...))));

        return [$open, array_values(array_unique(array_map(static fn (Commitment $one): string => $one->kind, array_filter($all, static fn (Commitment $one): bool => ! in_array($one, $open, true)))))];
    }

    /**
     * @param  list<Commitment>  $some
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function listed(Ask $ask, string $key, array $some, array $companies, array $today, Said $says): ?Table
    {
        $all = count($some);
        $page = array_slice($some, ($ask->page - 1) * $ask->size, $ask->size);

        return $some === [] ? null : new Table($key, self::say('blocks.'.$key), array_values(array_filter([
            self::column('what', isMain: true), count($companies) === 1 ? null : self::column('company'), self::column('who'), self::column('day', Column::DAY), self::column('amount', Column::FIGURE), self::column('kind'), self::column('sure', Column::STATE),
        ])), array_map(static fn (Commitment $one): array => [
            'key' => $one->key, 'cells' => ['what' => $one->what, 'who' => $one->who, 'day' => $one->on, 'amount' => Metric::ok($one->amount), 'kind' => self::say('kinds.'.$one->kind),
                'sure' => $one->isLate($today[$one->company]) ? Column::state(self::say('sure.late'), Block::WATCH) : Column::state(self::say($one->isAssumed ? 'sure.assumed' : ($one->on === null ? 'sure.no_day' : 'sure.signed')))]
                + (count($companies) === 1 ? [] : ['company' => self::whose($companies[$one->company])]),
            'link' => $one->link, 'tone' => $one->isLate($today[$one->company]) ? Block::WATCH : null,
        ], $page), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: $says);
    }

    /**
     * Each with what of it counts beside the others, and without those another one stands for already.
     *
     * @param  list<Commitment>  $open
     * @return list<Commitment>
     */
    private static function onceEach(array $open): array
    {
        return array_values(array_map(static fn (Commitment $one): Commitment => $one->beside === null ? $one : $one->with($one->counted()), array_filter($open, static fn (Commitment $one): bool => $one->counted()->isPositive())));
    }

    /**
     * What a reader has to know of a list of commitments: what they may not see, what is left out so that it counts once,
     * and where nobody says for certain that two are one.
     *
     * @param  list<string>  $hidden
     * @param  list<Commitment>  $open
     */
    private static function toKnow(array $hidden, array $open): ?Sentences
    {
        $perhaps = count(array_filter($open, static fn (Commitment $one): bool => $one->isUnsure));
        $toldTwice = count(array_filter($open, static fn (Commitment $one): bool => ! $one->isUnsure && ! $one->counted()->isPositive()));
        $said = array_map(static fn (string $one): Said => self::say('views.hidden_kind', ['kind' => self::say('kinds.'.$one)]), $hidden);
        $toldTwice === 0 || $said[] = self::say('views.told_twice', ['n' => $toldTwice]);
        $perhaps === 0 || $said[] = self::say('views.perhaps_one', ['n' => $perhaps]);

        return $said === [] ? null : new Sentences('to_know', self::say('blocks.to_know'), array_map(static fn (Said $one): array => ['said' => $one, 'tone' => null, 'link' => null], $said));
    }

    private static function column(string $key, string $type = Column::WORDS, bool $isMain = false): Column
    {
        return new Column($key, self::say('columns.'.$key), $type, $isMain);
    }

    private static function covered(LegalEntity $company, bool $is, string $why): Covered
    {
        return new Covered((int) $company->id, 'budgets', null, self::whose($company), $is ? Covered::COMPLETE : Covered::UNAVAILABLE, why: $is ? null : self::say($why));
    }

    /** @return list<string> */
    private static function needs(): array
    {
        return [P::ENTERPRISE_VIEW_TREASURY];
    }
}
