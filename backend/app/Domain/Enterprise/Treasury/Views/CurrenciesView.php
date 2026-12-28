<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Exchanges;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Payables\OpenByCurrency;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;

/** What a company holds, waits for, is owed and owes in each currency, and what its banks' own rates cost beside the rate of the day. */
final class CurrenciesView implements View
{
    use OfMoney;

    public const KEY = 'treasury.currencies';

    public function __construct(private readonly Holdings $holdings, private readonly Exchanges $exchanges, private readonly InOneCurrency $rates, private readonly InsideOneCompany $inside) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('currencies.title'), self::say('currencies.about'), [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES], ['D05.06', 'S8.1.1'], ['balances', 'movements', 'odoo:ledger']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $leftOut = self::leftOut($ask, $this->holdings);
        $banks = $this->holdings->banks($ask->companies);
        ['exchanges' => $exchanged, 'is_all' => $isAll] = $this->exchanges->of($companies, $banks, $ask->days->startDate(), $ask->days->endDate());

        return Building::for($ask)
            ->block('by_currency', self::say('blocks.by_currency'), fn (): ?Table => $this->byCurrency($ask, $companies))
            ->block('exchanges', self::say('blocks.exchanges'), static fn (): ?Table => self::exchanged($ask, $companies, $banks, $exchanged))
            ->block('left_out', self::say('blocks.left_out'), static fn (): ?Sentences => self::whoIsLeftOut($ask, $companies, $leftOut))
            ->answer(self::coverage($ask, ['balances', 'movements'], $leftOut), $isAll ? [] : [self::say('gaps.too_many_exchanges', ['n' => Exchanges::MOST])], method: self::say('currencies.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function byCurrency(Ask $ask, array $companies): ?Table
    {
        $today = $this->holdings->today($ask->companies);
        $held = $days = [];

        foreach ($this->holdings->of($ask->companies) as $one) {
            $held[$one->company][$one->position->currency][$one->isWithAPayer ? 'waiting' : 'free'][] = $one->isWithAPayer ? $one->position->onItsWay : $one->position->free;

            if (! $one->isWithAPayer && $one->position->day !== null) {
                $days[$one->company][$one->position->currency][] = $one->position->day;
            }
        }

        $rows = [];

        foreach ($companies as $id => $company) {
            $home = $this->rates->ofTheCompany($company);
            $sees = $ask->has(P::FINANCE_VIEW_RECEIVABLES) && $ask->has(P::FINANCE_VIEW_PAYABLES) && EntityBooks::verifiedCompanies($company) !== [];
            $open = $sees ? $this->inside->run($company, static fn (): array => OpenByCurrency::now()) : [];

            foreach (array_unique([...array_keys($held[$id] ?? []), ...array_keys($open)]) as $currency) {
                $free = isset($held[$id][$currency]['free']) ? Liquidity::total($held[$id][$currency]['free'], $currency) : null;
                $turned = $free === null ? null : $this->rates->of($company, $free, $home, $today[$id]);
                $rows[] = self::row("currency-{$id}-{$currency}", ['currency' => $currency] + ($ask->isAboutOne() ? [] : ['company' => self::whose($company)]) + [
                    'free' => $free, 'coming' => isset($held[$id][$currency]['waiting']) ? Liquidity::total($held[$id][$currency]['waiting'], $currency) : null,
                    'owned' => isset($open[$currency]) ? Metric::ok($open[$currency]['owned']) : null, 'owed' => isset($open[$currency]) ? Metric::ok($open[$currency]['owed']) : null,
                    'in_own' => $turned['amount'] ?? null, 'rate_on' => $turned['rate_on'] ?? null, 'balance_of' => isset($days[$id][$currency]) ? min($days[$id][$currency]) : null,
                ]);
            }
        }

        return $rows === [] ? null : new Table('by_currency', self::say('blocks.by_currency'), array_values(array_filter([
            self::column('currency', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('free', Column::FIGURE), self::column('balance_of', Column::DAY), self::column('coming', Column::FIGURE), self::column('owned', Column::FIGURE), self::column('owed', Column::FIGURE), self::column('in_own', Column::FIGURE), self::column('rate_on', Column::DAY),
        ])), $rows, all: count($rows), says: self::say('currencies.by_currency_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks
     * @param  list<array<string, mixed>>  $found  as `Exchanges::of` gives them
     */
    private static function exchanged(Ask $ask, array $companies, array $banks, array $found): ?Table
    {
        return $found === [] ? null : self::table($ask, 'exchanges', [
            self::column('day', Column::DAY), $ask->isAboutOne() ? null : self::column('company'), self::column('account', isMain: true), self::column('original', Column::FIGURE), self::column('became', Column::FIGURE), self::column('bank_rate'), self::column('at_the_day', Column::FIGURE), self::column('rate_on', Column::DAY), self::column('spread', Column::FIGURE), self::column('percent', Column::FIGURE),
        ], array_map(static fn (array $one): array => self::row('exchange-'.$one['id'], ['day' => $one['day'], 'account' => $banks[$one['source']]->name] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one['company']])]) + [
            'original' => Metric::ok($one['original']), 'became' => Metric::ok($one['became']), 'bank_rate' => $one['rate'] === null ? null : rtrim(rtrim((string) $one['rate'], '0'), '.'), 'at_the_day' => $one['at_the_day'], 'rate_on' => $one['rate_on'], 'spread' => $one['cost'], 'percent' => $one['percent'],
        ], self::wayOf('movement', $one['source'], $one['key'], $one['company'])), $found), self::say('currencies.exchanges_say'));
    }
}
