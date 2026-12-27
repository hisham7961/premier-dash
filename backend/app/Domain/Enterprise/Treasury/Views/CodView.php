<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\OpenCases;
use App\Domain\Enterprise\Treasury\Payout;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Liquidity\Ageing;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/** Cash that carriers take at the door: on the road, taken, handed over, and what of it is late or less than it should be. */
final class CodView implements View
{
    use OfMoney;

    public const KEY = 'treasury.cod';

    private const FIGURES = ['cod_to_collect', 'cod_collected', 'cod_with_carriers', 'cod_handed_over'];

    public function __construct(private readonly Payouts $payouts, private readonly Holdings $holdings) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('cod.title'), self::say('cod.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D05.11'], ['parcels', 'payouts', 'movements']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = $this->holdings->today($ask->companies);
        $cases = OpenCases::of($ask->companies, 'cod');

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::glance($ask, $companies, self::FIGURES, 'cod', ['cod_handed_over']))
            ->block('carrier', self::say('blocks.carrier'), static fn (): ?Table => self::divided($ask, $companies, 'carrier', self::FIGURES, 'carrier'))
            ->block('ageing', self::say('blocks.ageing'), static fn (): ?Table => self::ageing($cases, $companies, $today))
            ->block('handed_over', self::say('blocks.handed_over'), fn (): ?Table => $this->handedOver($ask, $companies), P::FINANCE_VIEW_BANK_BALANCES)
            ->block('cases', self::say('blocks.cases'), static fn (): ?Table => self::cases($ask, $companies, $cases, $today))
            ->answer(self::coverage($ask, ['parcels', 'payouts']), count($cases) < OpenCases::MOST ? [] : [self::say('gaps.too_many_cases', ['n' => OpenCases::MOST])], method: self::say('cod.method'));
    }

    /**
     * Cash that was taken and that no carrier has handed over, by how late it is.
     *
     * @param  list<array<string, mixed>>  $cases
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function ageing(array $cases, array $companies, array $today): ?Table
    {
        $open = [];

        foreach ($cases as $one) {
            if ($one['observed']->money() === null && $one['expected']->money()?->isPositive()) {
                $open[$one['company']][] = ['amount' => $one['expected']->money(), 'due' => $one['due']];
            }
        }

        return self::byAge($open, $companies, $today, self::say('cod.ageing_says'));
    }

    /**
     * What carriers handed over, with the fee they kept of it, and whether the bank shows it.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function handedOver(Ask $ask, array $companies): ?Table
    {
        $found = $this->payouts->of($ask->companies, $ask->days->startDate(), $ask->days->endDate(), true);

        return $found === [] ? null : self::table($ask, 'handed_over', [
            self::column('payout', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('carrier'), self::column('state', Column::STATE), self::column('expected', Column::FIGURE), self::column('told', Column::FIGURE), self::column('arrived', Column::FIGURE), self::column('difference', Column::FIGURE), self::column('day', Column::DAY),
        ], array_map(static fn (Payout $one): array => self::row('payout-'.$one->id, ['payout' => $one->reference ?? $one->key] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one->company])]) + [
            'carrier' => $one->payer, 'state' => Column::state(self::say('payout_states.'.$one->state), in_array($one->state, [Payout::FAILED, Payout::SHORT, Payout::LATE], true) ? Block::ACT : null),
            'expected' => $one->settled->expected, 'told' => $one->settled->told, 'arrived' => $one->settled->arrived, 'difference' => $one->settled->difference, 'day' => $one->day,
        ], self::wayOf('payout', $one->source, $one->key, $one->company)), $found), self::say('cod.handed_over_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $cases
     * @param  array<int, string>  $today
     */
    private static function cases(Ask $ask, array $companies, array $cases, array $today): ?Table
    {
        return $cases === [] ? null : self::table($ask, 'cases', [
            self::column('parcel', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('state', Column::STATE), self::column('reason'), self::column('expected', Column::FIGURE), self::column('arrived', Column::FIGURE), self::column('day', Column::DAY), self::column('due', Column::DAY), self::column('late', Column::FIGURE),
        ], array_map(static function (array $one) use ($ask, $companies, $today): array {
            $late = Ageing::late($one['due'], $today[$one['company']]);

            return self::row('case-'.$one['id'], ['parcel' => $one['counted'] === null ? $one['key'] : self::say('cod.of_a_day', ['n' => $one['counted'], 'day' => (string) $one['day']])] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one['company']])]) + [
                'state' => Column::state(Said::of('enterprise_ties.states.'.$one['state']), $one['state'] === 'explained' ? null : Block::ACT), 'reason' => Said::of('enterprise_ties.reasons.'.$one['reason']),
                'expected' => $one['expected'], 'arrived' => $one['observed'], 'day' => $one['day'], 'due' => $one['due'], 'late' => $late === null ? null : Metric::ok(max(0, $late)),
            ], self::caseOf($one['id'], $one['company']), $late > 0 ? Block::WATCH : null);
        }, $cases), self::say('cod.cases_say'));
    }
}
