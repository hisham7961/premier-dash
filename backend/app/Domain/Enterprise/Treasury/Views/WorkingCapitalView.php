<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holding;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Enterprise\Treasury\OfTheBooks;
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
use App\Domain\Intelligence\Payables\WorkingCapital;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Where the money of a company rests, how long it is tied up, and what somebody could ask about it. No advice, and nothing is moved. */
final class WorkingCapitalView implements View
{
    use OfMoney;

    public const KEY = 'treasury.working_capital';

    /** So many days without a movement and money above the usual rests. */
    private const RESTS_DAYS = 60;

    private const OPEN = ['stock' => 'inventory_value'];

    private const OVER = ['sales' => 'invoiced_total_incl_tax', 'cost' => 'cost_of_sales'];

    public function __construct(private readonly Holdings $holdings, private readonly OfTheBooks $books, private readonly InOneCurrency $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('capital.title'), self::say('capital.about'), [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES], ['D05.08', 'D05.15'], ['balances', 'odoo:ledger', 'odoo:sales', 'odoo:products']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = $this->holdings->today($ask->companies);
        $worked = [];

        foreach ($companies as $id => $company) {
            // The days end today at the latest: what is open is of the last of them.
            $days = DateRange::of(min($ask->days->startDate(), $today[$id]), min($ask->days->endDate(), $today[$id]));
            $open = $this->books->on($ask->reader, $company, ['receivables', 'payables'], $days->endDate(), self::currency($ask, $company));
            $told = self::figures($ask, $company, array_values(self::OPEN + self::OVER), $days);
            $open += ['stock' => $told['inventory_value']];
            $worked[$id] = ['open' => $open, ...WorkingCapital::of($open, ['sales' => $told['invoiced_total_incl_tax'], 'cost' => $told['cost_of_sales']], $days->days())];
        }

        $leftOut = self::leftOut($ask, $this->holdings);
        $held = $ask->has(P::FINANCE_VIEW_BANK_BALANCES) ? $this->holdings->of($ask->companies) : [];

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::atAGlance($ask, $companies, $worked))
            ->block('rests', self::say('blocks.rests'), fn (): Table => $this->rests($ask, $companies, $worked, $held, $today))
            ->block('questions', self::say('blocks.capital_questions'), static fn (): ?Sentences => self::questions($companies, $worked, $held, $today, self::lastMoved($held), $held === [] ? [] : self::readUpTo($ask)))
            ->block('left_out', self::say('blocks.left_out'), static fn (): ?Sentences => self::whoIsLeftOut($ask, $companies, $leftOut))
            ->answer(self::coverage($ask, ['balances'], $leftOut), [self::say('capital.what_cannot_be_known')], self::say('capital.method'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $worked
     */
    private static function atAGlance(Ask $ask, array $companies, array $worked): Figures|Table
    {
        $parts = ['tied', 'stock_days', 'customer_days', 'supplier_days', 'cycle'];

        return $ask->isAboutOne()
            ? new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_map(static fn (string $one): Tile => new Tile($one, self::say('tiles.'.$one), $worked[$ask->companies[0]][$one], says: self::say('tiles.'.$one.'_says')), $parts))
            : new Table('at_a_glance', self::say('blocks.at_a_glance'), [self::column('company', isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('tiles.'.$one), Column::FIGURE), $parts)],
                array_values(array_map(static fn (int $id, LegalEntity $one): array => self::row('company-'.$id, ['company' => self::whose($one)] + array_intersect_key($worked[$id], array_flip($parts)), self::view('working_capital', $id)), array_keys($companies), $companies)), all: count($companies));
    }

    /**
     * Where the money of each company rests, each amount for itself.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $worked
     * @param  list<Holding>  $held
     * @param  array<int, string>  $today
     */
    private function rests(Ask $ask, array $companies, array $worked, array $held, array $today): Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $in = self::currency($ask, $company);
            $of = fn (bool $isWithAPayer, string $what): ?Metric => ($some = array_values(array_filter($held, static fn (Holding $one): bool => $one->company === $id && $one->isWithAPayer === $isWithAPayer))) === []
                ? null : Liquidity::total(array_map(fn (Holding $one): Metric => $this->rates->of($company, $one->position->{$what}, $in, $today[$id])['amount'], $some), $in);

            foreach (['banks' => $of(false, 'free'), 'restricted' => $of(false, 'restricted'), 'payers' => $of(true, 'onItsWay'), 'stock' => $worked[$id]['open']['stock'], 'customers' => $worked[$id]['open']['receivables'], 'suppliers' => $worked[$id]['open']['payables']] as $place => $amount) {
                $rows[] = self::row("{$place}-{$id}", ['place' => self::say('places.'.$place)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($company)]) + ['amount' => $amount, 'means' => self::say('places_mean.'.$place)]);
            }
        }

        return new Table('rests', self::say('blocks.rests'), array_values(array_filter([self::column('place', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('amount', Column::FIGURE), self::column('means')])), $rows, all: count($rows), says: self::say('capital.rests_say'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, mixed>>  $worked
     * @param  list<Holding>  $held
     * @param  array<int, string>  $today
     * @param  array<int, string>  $moved
     * @param  array<int, string>  $readUpTo
     */
    private static function questions(array $companies, array $worked, array $held, array $today, array $moved, array $readUpTo): ?Sentences
    {
        $said = [];
        $banks = array_filter($held, static fn (Holding $one): bool => ! $one->isWithAPayer);

        foreach ($banks as $one) {
            $with = ['account' => $one->name, 'company' => self::whose($companies[$one->company])];
            $free = $one->position->free->money();
            $last = $moved[$one->source] ?? null;

            if ($free?->isPositive() && $last !== null && $last < CarbonImmutable::parse($today[$one->company])->subDays(self::RESTS_DAYS)->toDateString()) {
                // Nothing moved as far as somebody looked. Where nobody looked lately that nothing moved is not known.
                $told = max((string) $one->position->day, $readUpTo[$one->source] ?? '');
                $said[] = $told >= CarbonImmutable::parse($today[$one->company])->subDays(self::FRESH_DAYS)->toDateString()
                    ? ['said' => self::say('use.rests', $with + ['amount' => self::inWords($free), 'day' => $last]), 'tone' => null, 'link' => null]
                    : ['said' => self::say('use.not_read', $with + ['day' => $told]), 'tone' => Block::UNKNOWN, 'link' => '/enterprise/treasury/accounts?entity='.$one->company];
            }

            $beside = $one->position->booked->money()?->isNegative() ? array_find($banks, static fn (Holding $other): bool => $other->company === $one->company && $other->position->currency === $one->position->currency && $other->position->free->money()?->isPositive() === true) : null;

            if ($beside !== null) {
                $said[] = ['said' => self::say('use.below_beside', $with + ['other' => $beside->name, 'amount' => self::inWords($beside->position->free)]), 'tone' => Block::WATCH, 'link' => null];
            }

            foreach ($one->marks as $mark) {
                if ($mark->until_day === null) {
                    $said[] = ['said' => self::say('use.no_end', $with + ['amount' => self::inWords(Money::fromDatabase($mark->amount, $mark->currency))]), 'tone' => null, 'link' => '/enterprise/treasury/accounts?entity='.$one->company];
                }
            }
        }

        foreach ($companies as $id => $company) {
            [$customers, $suppliers] = array_map(static fn (string $one): ?BigDecimal => ($days = $worked[$id][$one]->decimal()) === null ? null : BigDecimal::of($days), ['customer_days', 'supplier_days']);

            if ($customers !== null && $suppliers !== null && $customers->isGreaterThan($suppliers)) {
                $said[] = ['said' => self::say('use.customers_later', ['company' => self::whose($company), 'customers' => (string) $customers->toScale(0, RoundingMode::HalfUp), 'suppliers' => (string) $suppliers->toScale(0, RoundingMode::HalfUp)]), 'tone' => Block::WATCH, 'link' => null];
            }
        }

        return $said === [] ? null : new Sentences('questions', self::say('blocks.capital_questions'), array_slice($said, 0, 10), self::say('capital.questions_say'));
    }

    /** @return array<int, string> the day each source was last read whole on. One that was only brought in says nothing of a day after its last movement. */
    private static function readUpTo(Ask $ask): array
    {
        $read = array_filter(app(SaysHowFarItIsRead::class)->of($ask->companies, 'movements'), static fn (Reach $one): bool => ! $one->isNothingYet() && $one->readOn !== null);

        return array_combine(array_map(static fn (Reach $one): int => $one->source, $read), array_map(static fn (Reach $one): string => (string) $one->readOn, $read));
    }

    /**
     * @param  list<Holding>  $held
     * @return array<int, string> the last day something moved, by account
     */
    private static function lastMoved(array $held): array
    {
        return $held === [] ? [] : DB::table('fabric_movements')->whereIn('legal_entity_id', array_unique(array_map(static fn (Holding $one): int => $one->company, $held)))->whereIn('connect_source_id', array_unique(array_map(static fn (Holding $one): int => $one->source, $held)))
            ->whereNull('gone_at')->groupBy('connect_source_id')->selectRaw('connect_source_id, max(on_day) as last')->pluck('last', 'connect_source_id')->all();
    }
}
