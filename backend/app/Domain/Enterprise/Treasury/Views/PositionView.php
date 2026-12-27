<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holding;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Liquidity\CompanyStands;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Liquidity\Position;
use App\Domain\Intelligence\Liquidity\Together;
use App\Domain\Money\Money;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;

/** The money that is there, what of it may be used and why not the rest, account by account and company by company. */
final class PositionView implements View
{
    use OfMoney;

    public const KEY = 'treasury.position';

    /** More currencies than these stand in the table alone. */
    private const TILES = 4;

    public function __construct(private readonly Holdings $holdings, private readonly CompanyFigures $books, private readonly InOneCurrency $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('position.title'), self::say('position.about'), [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES], ['D05.01', 'D05.05', 'S8.1.1', 'S3.3.4'],
            ['balances', 'movements', 'payouts', 'odoo:ledger'], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = $this->holdings->today($ask->companies);
        $all = $this->holdings->of($ask->companies);
        $banks = array_values(array_filter($all, static fn (Holding $one): bool => ! $one->isWithAPayer));
        $payers = array_values(array_filter($all, static fn (Holding $one): bool => $one->isWithAPayer));
        $stands = $ask->has(P::FINANCE_VIEW_PAYABLES) && $banks !== [] ? $this->stands($companies, $banks, $today) : [];

        return Building::for($ask)
            ->block('free', self::say('blocks.free'), static fn (): Figures => self::free($ask, $banks))
            ->block('look_at', self::say('blocks.look_at'), static fn (): ?Sentences => self::lookAt($companies, $banks, $today))
            ->block('from_booked', self::say('blocks.from_booked'), static fn (): ?Steps => self::steps($banks))
            ->block('companies', self::say('blocks.companies'), static fn (): ?Table => $stands === [] ? null : self::beside($companies, $stands), P::FINANCE_VIEW_PAYABLES)
            ->block('hidden', self::say('blocks.hidden'), static fn (): ?Sentences => $stands === [] ? null : self::hidden($companies, $stands))
            ->block('accounts', self::say('blocks.accounts'), static fn (): ?Table => $banks === [] ? null : self::accounts($ask, $companies, $banks))
            ->block('with_payers', self::say('blocks.with_payers'), static fn (): ?Table => $payers === [] ? null : self::withPayers($companies, $payers, $ask->isAboutOne()))
            ->block('restrictions', self::say('blocks.restrictions'), static fn (): ?Table => self::restrictions($companies, $all, $ask->isAboutOne()))
            ->block('leads', self::say('blocks.leads'), static fn (): Leads => self::leads(array_key_first($companies)))
            ->answer(self::coverageOfBalances($companies, $all, $today), method: self::say('position.method'));
    }

    /** @param  list<Holding>  $banks */
    private static function free(Ask $ask, array $banks): Figures
    {
        $by = [];

        foreach ($banks as $one) {
            $by[$one->position->currency][] = $one->position;
        }

        $tiles = [];

        foreach (array_slice($by, 0, self::TILES, true) as $currency => $positions) {
            $sum = static fn (string $part): Metric => Liquidity::total(array_column($positions, $part), $currency);
            $days = array_filter(array_column($positions, 'day'));
            $tiles[] = new Tile('free_'.strtolower($currency), self::say('tiles.free', ['currency' => $currency]), $sum('free'), says: match (true) {
                $days === [] => null,
                $ask->isAboutOne() => self::say('tiles.as_of', ['day' => min($days)]),
                default => self::say('tiles.a_sum', ['day' => min($days)]),
            });

            if (count($by) === 1) {
                $tiles[] = new Tile('restricted', self::say('tiles.restricted'), $sum('restricted'));
                $tiles[] = new Tile('pending', self::say('tiles.pending'), $sum('onItsWay'));
            }
        }

        return new Figures('free', self::say('blocks.free'), $tiles);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $banks
     * @param  array<int, string>  $today
     */
    private static function lookAt(array $companies, array $banks, array $today): ?Sentences
    {
        $said = [];

        foreach ($banks as $one) {
            $with = ['account' => $one->name, 'company' => self::whose($companies[$one->company])];
            $below = $one->position->missing->money();
            $link = '/enterprise/treasury/accounts?entity='.$one->company;

            if ($below?->isPositive()) {
                $said[] = ['said' => self::say($one->position->booked->money()?->isNegative() ? 'look_at.below' : 'look_at.more_held', $with + ['amount' => self::inWords($below)]), 'tone' => Block::ACT, 'link' => $link];
            }

            $age = $one->age($today[$one->company]);

            if ($age === null) {
                $said[] = ['said' => self::say('look_at.never', $with), 'tone' => Block::UNKNOWN, 'link' => $link];
            } elseif ($age > self::FRESH_DAYS) {
                $said[] = ['said' => self::say('look_at.old', $with + ['day' => (string) $one->position->day]), 'tone' => Block::WATCH, 'link' => $link];
            }
        }

        return $said === [] ? null : new Sentences('look_at', self::say('blocks.look_at'), $said);
    }

    /** @param  list<Holding>  $banks */
    private static function steps(array $banks): ?Steps
    {
        $positions = array_map(static fn (Holding $one): Position => $one->position, $banks);
        $steps = $positions === [] ? null : Liquidity::steps($positions);

        if ($steps === null || $steps['booked']->money()?->compareTo($steps['free']->money() ?? Money::zero($positions[0]->currency)) === 0) {
            return null;
        }

        return new Steps('from_booked', self::say('blocks.from_booked'), self::say('steps.booked'), $steps['booked'], array_values(array_filter(array_map(
            static fn (string $one): ?array => $steps[$one]->money()?->isZero() ? null : ['key' => $one, 'title' => self::say('steps.'.$one), 'value' => $steps[$one], 'share' => null, 'link' => null], ['held', 'restricted', 'other'],
        ))), self::say('steps.free'), $steps['free']);
    }

    /**
     * What each company may use beside what it owes its suppliers, in the currency it reckons in.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $banks
     * @param  array<int, string>  $today
     * @return array<string, list<CompanyStands>> by currency
     */
    private function stands(array $companies, array $banks, array $today): array
    {
        $found = [];

        foreach ($companies as $id => $company) {
            $currency = $this->rates->ofTheCompany($company);
            $its = array_values(array_filter($banks, static fn (Holding $one): bool => $one->company === $id));
            $free = Liquidity::total(array_map(fn (Holding $one): Metric => $this->rates->of($company, $one->position->free, $currency, $one->position->day ?? $today[$id])['amount'], $its), $currency);
            $found[$currency][] = new CompanyStands($id, $free, $this->books->metric($company, 'payables', DateRange::of($today[$id], $today[$id]))->metric);
        }

        return $found;
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<string, list<CompanyStands>>  $stands
     */
    private static function beside(array $companies, array $stands): Table
    {
        $rows = [];

        foreach ($stands as $currency => $some) {
            $short = Liquidity::together($some, $currency)->short;

            foreach ($some as $one) {
                $rows[] = self::row('company-'.$one->company, [
                    'company' => self::whose($companies[$one->company]), 'free' => $one->free, 'owed' => $one->due,
                    'enough' => Column::state(...match (true) {
                        isset($short[$one->company]) => [self::say('enough.no', ['amount' => self::inWords($short[$one->company])]), Block::ACT],
                        $one->free->money() === null || $one->due->money() === null => [self::say('enough.not_known'), Block::UNKNOWN],
                        default => [self::say('enough.yes'), Block::GOOD],
                    }),
                ], tone: isset($short[$one->company]) ? Block::ACT : null);
            }
        }

        return new Table('companies', self::say('blocks.companies'), [self::column('company', isMain: true), self::column('free', Column::FIGURE), self::column('owed', Column::FIGURE), self::column('enough', Column::STATE)], $rows, all: count($rows), says: self::say('position.companies_say'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<string, list<CompanyStands>>  $stands
     */
    private static function hidden(array $companies, array $stands): ?Sentences
    {
        if (count($companies) < 2) {
            return null;
        }

        $said = [['said' => self::say('position.not_free_to_move'), 'tone' => Block::WATCH, 'link' => null]];

        foreach ($stands as $currency => $some) {
            $together = Liquidity::together($some, $currency);

            if ($together->isHidden) {
                array_unshift($said, ['said' => self::say('position.sum_hides', ['sum' => self::inWords($together->free), 'companies' => self::namesOf($companies, $together)]), 'tone' => Block::ACT, 'link' => null]);
            }
        }

        return new Sentences('hidden', self::say('blocks.hidden'), $said);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @return array{en: string, ar: string}
     */
    private static function namesOf(array $companies, Together $together): array
    {
        $names = static fn (string $locale): array => array_map(static fn (int $one): string => $companies[$one]->displayName($locale), array_keys($together->short));

        return ['en' => implode(', ', $names('en')), 'ar' => implode('، ', $names('ar'))];
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $banks
     */
    private static function accounts(Ask $ask, array $companies, array $banks): Table
    {
        $has = static fn (string $part): bool => array_any($banks, static fn (Holding $one): bool => $one->position->{$part}->isAvailable());

        return self::table($ask, 'accounts', [
            self::column('account', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('bank'), self::column('free', Column::FIGURE), self::column('booked', Column::FIGURE),
            $has('restricted') ? self::column('restricted', Column::FIGURE) : null, $has('heldBack') ? self::column('held_back', Column::FIGURE) : null, $has('onItsWay') ? self::column('pending', Column::FIGURE) : null,
            $has('credit') ? self::column('credit', Column::FIGURE) : null, self::column('day', Column::DAY),
        ], array_map(static fn (Holding $one): array => self::row('account-'.$one->source.'-'.$one->position->currency, array_filter([
            'account' => $one->name, 'company' => $ask->isAboutOne() ? null : self::whose($companies[$one->company]), 'bank' => str($one->provider)->headline()->value(), 'free' => $one->position->free, 'booked' => $one->position->booked,
            'restricted' => $has('restricted') ? $one->position->restricted : null, 'held_back' => $has('heldBack') ? $one->position->heldBack : null, 'pending' => $has('onItsWay') ? $one->position->onItsWay : null, 'credit' => $has('credit') ? $one->position->credit : null,
        ], static fn (mixed $cell): bool => $cell !== null) + ['day' => $one->position->day], '/enterprise/treasury/accounts?entity='.$one->company, $one->position->missing->money()?->isPositive() ? Block::ACT : null), $banks), self::say('position.accounts_say'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $payers
     */
    private static function withPayers(array $companies, array $payers, bool $isAboutOne): Table
    {
        return new Table('with_payers', self::say('blocks.with_payers'), array_values(array_filter([self::column('payer', isMain: true), $isAboutOne ? null : self::column('company'), self::column('coming', Column::FIGURE), self::column('reserve', Column::FIGURE), self::column('day', Column::DAY)])),
            array_map(static fn (Holding $one): array => self::row('payer-'.$one->source.'-'.$one->position->currency, ['payer' => $one->name] + ($isAboutOne ? [] : ['company' => self::whose($companies[$one->company])]) + ['coming' => $one->position->onItsWay, 'reserve' => $one->position->heldBack, 'day' => $one->position->day], self::view('payouts', $one->company)), $payers),
            all: count($payers), says: self::say('position.payers_say'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $all
     */
    private static function restrictions(array $companies, array $all, bool $isAboutOne): ?Table
    {
        $rows = [];

        foreach ($all as $holding) {
            foreach ($holding->marks as $one) {
                /** @var EnterpriseRestriction $one */
                $rows[] = self::row('restriction-'.$one->id, array_filter([
                    'account' => $holding->name, 'company' => $isAboutOne ? null : self::whose($companies[$holding->company]), 'amount' => self::money($one->amount, $one->currency), 'reason' => self::say('reasons.'.$one->reason),
                    'about' => $one->about, 'paper' => $one->paper ?? self::say('no_paper'),
                ], static fn (mixed $cell): bool => $cell !== null) + ['until' => $one->until_day?->toDateString()], '/enterprise/treasury/accounts?entity='.$holding->company);
            }
        }

        return $rows === [] ? null : new Table('restrictions', self::say('blocks.restrictions'), array_values(array_filter([
            self::column('account', isMain: true), $isAboutOne ? null : self::column('company'), self::column('amount', Column::FIGURE), self::column('reason'), self::column('about'), self::column('paper'), self::column('until', Column::DAY),
        ])), $rows, all: count($rows));
    }

    private static function leads(int $company): Leads
    {
        $lead = static fn (string $key, string $link): array => ['key' => $key, 'title' => self::say('leads.'.$key), 'says' => self::say('leads.'.$key.'_says'), 'link' => $link];

        return new Leads('leads', self::say('blocks.leads'), [
            $lead('payouts', self::view('payouts', $company)), $lead('ahead', self::view('ahead', $company)), $lead('accounts', '/enterprise/treasury/accounts?entity='.$company),
        ]);
    }

    /**
     * An account is as fresh as its balance. A company without one is not covered at all.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Holding>  $all
     * @param  array<int, string>  $today
     * @return list<Covered>
     */
    private static function coverageOfBalances(array $companies, array $all, array $today): array
    {
        $lines = [];

        foreach ($all as $one) {
            $age = $one->age($today[$one->company]);
            $state = match (true) {
                $age === null => Covered::UNAVAILABLE,
                $age > self::FRESH_DAYS => Covered::STALE,
                default => Covered::COMPLETE,
            };
            $lines[] = new Covered($one->company, 'balances', $one->source, self::named($one->name.' '.$one->position->currency), $state, to: $one->position->day, why: $state === Covered::COMPLETE ? null : self::say('coverage.'.($age === null ? 'never' : 'old')));
        }

        foreach (array_diff_key($companies, array_flip(array_map(static fn (Holding $one): int => $one->company, array_filter($all, static fn (Holding $one): bool => ! $one->isWithAPayer)))) as $id => $company) {
            $lines[] = new Covered($id, 'balances', null, self::whose($company), Covered::UNAVAILABLE, why: self::say('coverage.none.balances'));
        }

        return $lines;
    }
}
