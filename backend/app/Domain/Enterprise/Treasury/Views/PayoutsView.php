<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\Payout;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\User;

/** What the payers owe the companies, what they say they sent and what of it the bank shows: due, late, short, held. */
final class PayoutsView implements OffersItsOwn, View
{
    use OfMoney;

    public const KEY = 'treasury.payouts';

    private const FIGURES = ['payments_not_settled', 'payouts_coming', 'settled', 'payouts_held'];

    public function __construct(private readonly Payouts $payouts, private readonly Holdings $holdings) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('payouts.title'), self::say('payouts.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D05.04', 'X5.3', 'S8.1.4'], ['payouts', 'charges', 'refunds', 'movements'],
            [Filter::STATE, Filter::SOURCE], sorts: [['key' => 'due', 'title' => self::say('columns.due')], ['key' => 'day', 'title' => self::say('columns.day')]]);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('payout_states.'.$one)], Payout::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = $this->holdings->today($ask->companies);
        $sees = $ask->has(P::FINANCE_VIEW_BANK_BALANCES);
        $all = $sees ? $this->payouts->of($ask->companies, $ask->days->startDate(), $ask->days->endDate()) : [];
        $found = array_values(array_filter($all, static fn (Payout $one): bool => ($ask->only(Filter::STATE) === null || $one->state === $ask->only(Filter::STATE)) && ($ask->only(Filter::SOURCE) === null || $one->source === (int) $ask->only(Filter::SOURCE))));

        // Without the right to what stands at the bank there is nothing to look at or to age, and the table says that it is closed.
        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::glance($ask, $companies, self::FIGURES, 'payouts', ['settled']))
            ->block('look_at', self::say('blocks.look_at'), static fn (): ?Sentences => self::lookAt($all, $companies, $today))
            ->block('ageing', self::say('blocks.ageing'), static fn (): ?Table => self::ageing($all, $companies, $today))
            ->block('payouts', self::say('blocks.payouts'), static fn (): Table => self::rows($ask, $companies, $found, $today), P::FINANCE_VIEW_BANK_BALANCES)
            ->answer(self::coverage($ask, ['payouts', 'charges', 'movements']), $all === [] || count($all) < Payouts::MOST ? [] : [self::say('gaps.too_many', ['n' => Payouts::MOST])], self::say('payouts.method'));
    }

    /**
     * @param  list<Payout>  $all
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function lookAt(array $all, array $companies, array $today): ?Sentences
    {
        $order = array_flip([Payout::FAILED, Payout::SHORT, Payout::LATE, Payout::HELD]);
        $some = array_values(array_filter($all, static fn (Payout $one): bool => isset($order[$one->state])));
        usort($some, static fn (Payout $one, Payout $other): int => [$order[$one->state], $one->due ?? ''] <=> [$order[$other->state], $other->due ?? '']);
        $said = array_map(static function (Payout $one) use ($companies, $today): array {
            $amount = $one->state === Payout::SHORT ? Metric::ok($one->settled->difference->money()?->abs() ?? Money::zero('KWD')) : $one->settled->expected;

            return ['said' => self::say('payout_look.'.$one->state, [
                'amount' => self::inWords($amount), 'payer' => $one->payer, 'payout' => $one->reference ?? $one->key, 'company' => self::whose($companies[$one->company]), 'days' => max(0, $one->late($today[$one->company]) ?? 0),
            ]), 'tone' => $one->state === Payout::HELD ? Block::WATCH : Block::ACT, 'link' => self::linkOf($one)];
        }, array_slice($some, 0, 5));

        if (count($some) > 5) {
            $said[] = ['said' => self::say('payout_look.more', ['n' => count($some) - 5]), 'tone' => Block::WATCH, 'link' => null];
        }

        // It is not told as late: the money may be there, and a person says so on the page of the payout.
        foreach ($companies as $id => $company) {
            $like = array_reverse(array_values(array_filter($all, static fn (Payout $one): bool => $one->company === $id && $one->state === Payout::TO_CONFIRM)));

            if ($like !== []) {
                $said[] = ['said' => self::say('payout_look.to_confirm', ['n' => count($like), 'company' => self::whose($company), 'payout' => $like[0]->reference ?? $like[0]->key]), 'tone' => Block::WATCH, 'link' => self::linkOf($like[0])];
            }
        }

        return $said === [] ? null : new Sentences('look_at', self::say('blocks.look_at'), $said);
    }

    /**
     * What has not come, by how late it is. One line for each company and currency, because they do not add up.
     *
     * @param  list<Payout>  $all
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function ageing(array $all, array $companies, array $today): ?Table
    {
        $open = [];

        foreach ($all as $one) {
            $amount = $one->settled->expected->money() ?? $one->settled->told->money();

            if ($amount !== null && in_array($one->state, Payout::OPEN, true) && $one->settled->link === null) {
                $open[$one->company][] = ['amount' => $amount, 'due' => $one->due];
            }
        }

        return self::byAge($open, $companies, $today, self::say('payouts.ageing_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<Payout>  $found
     * @param  array<int, string>  $today
     */
    private static function rows(Ask $ask, array $companies, array $found, array $today): Table
    {
        $press = array_flip(Payout::STATES);
        $turned = str_starts_with((string) $ask->sort, '-') ? -1 : 1;
        usort($found, static fn (Payout $one, Payout $other): int => match (ltrim((string) $ask->sort, '-')) {
            'due' => $turned * (($one->due ?? '9999') <=> ($other->due ?? '9999')),
            'day' => $turned * ($other->day <=> $one->day),
            default => [$press[$one->state], $one->due ?? '9999', $one->id] <=> [$press[$other->state], $other->due ?? '9999', $other->id],
        });

        return self::table($ask, 'payouts', [
            self::column('payout', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('payer'), self::column('state', Column::STATE), self::column('expected', Column::FIGURE), self::column('told', Column::FIGURE), self::column('arrived', Column::FIGURE),
            self::column('difference', Column::FIGURE), self::column('day', Column::DAY, sort: 'day'), self::column('due', Column::DAY, sort: 'due'), self::column('late', Column::FIGURE),
        ], array_map(static function (Payout $one) use ($ask, $companies, $today): array {
            $late = $one->late($today[$one->company]);

            return self::row('payout-'.$one->id, ['payout' => $one->reference ?? $one->key] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one->company])]) + [
                'payer' => $one->payer, 'state' => Column::state(self::say('payout_states.'.$one->state), self::tone($one->state)), 'expected' => $one->settled->expected, 'told' => $one->settled->told, 'arrived' => $one->settled->arrived,
                'difference' => $one->settled->difference, 'day' => $one->day, 'due' => $one->due, 'late' => $late === null ? null : Metric::ok(max(0, $late)),
            ], self::linkOf($one), in_array($one->state, [Payout::FAILED, Payout::SHORT, Payout::LATE], true) ? Block::ACT : null);
        }, $found), self::say('payouts.rows_say'));
    }

    private static function tone(string $state): ?string
    {
        return match ($state) {
            Payout::ARRIVED => Block::GOOD,
            Payout::FAILED, Payout::SHORT, Payout::LATE => Block::ACT,
            Payout::HELD, Payout::OVER, Payout::TO_CONFIRM => Block::WATCH,
            Payout::NOT_KNOWN => Block::UNKNOWN,
            default => null,
        };
    }

    private static function linkOf(Payout $one): string
    {
        return $one->case !== null ? '/enterprise/cases/'.$one->case.'?entity='.$one->company : self::wayOf('payout', $one->source, $one->key, $one->company);
    }
}
