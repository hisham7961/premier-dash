<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Costs\Division;
use App\Domain\Workforce\Costs\OfficeDay;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Costs\Outlook;
use App\Models\AiSpend;
use App\Models\WorkforceCostShare;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** What was paid comes to the ledger to the last digit, however it is told apart, divided or looked ahead from. */
final class WhatItCameToTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-20 09:00:00');
        $this->openTheBooksOfCost();
    }

    #[Test]
    public function every_way_of_telling_it_apart_comes_to_the_same_sum_as_the_ledger(): void
    {
        $this->budget($this->oursOffice, '50');
        $this->budget($this->twoBooksOffice, '50');
        $layla = $this->employ($this->oursOffice, as: ['template_key' => 'a', 'template_version' => 1]);
        $omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar']);
        $order = $this->order($this->oursOffice, $layla);
        $this->paid($this->employeeFor($this->oursOffice, $layla, $order), '0.333333');
        $this->paid($this->employeeFor($this->oursOffice, $omar), '0.000001');
        $this->paid($this->employeeFor($this->oursOffice, null), '0.100007');
        $this->held($this->employeeFor($this->oursOffice, $omar), 500_001);
        app(BudgetKeeper::class)->settle($this->held($this->employeeFor($this->oursOffice, $layla), 250_000), null, null, null);
        $this->paid($this->employeeFor($this->twoBooksOffice, $this->employ($this->twoBooksOffice)), '9');

        $this->inOffice($this->oursOffice, $this->insider, function (): void {
            $ledger = app(OfficeLedger::class);
            $between = $this->march($this->oursOffice);
            $whole = $ledger->sum($ledger->rows($this->oursOffice, between: $between));
            self::assertSame((string) DB::table('ai_spend')->where('workforce_office_id', $this->oursOffice->id)->where('state', '<>', 'released')->selectRaw('sum('.AiSpend::CHARGE.') as s')->value('s'), $whole['total']);
            self::assertSame(['0.433341', '0.250000', '0.500001', '1.183342'], [$whole['actual'], $whole['estimated'], $whole['held'], $whole['total']]);

            foreach (array_keys(OfficeLedger::BY) as $what) {
                $rows = $ledger->by($this->oursOffice, $what, $between);
                $sum = array_reduce($rows, static fn (BigDecimal $so, array $row): BigDecimal => $so->plus($row['total']), BigDecimal::zero());
                self::assertSame($whole['total'], $sum->toScale(6)->__toString(), $what);
                self::assertSame($whole['calls'], array_sum(array_column($rows, 'calls')), $what);
            }
        });
    }

    #[Test]
    public function a_group_divides_by_the_rule_of_the_day_and_the_parts_come_to_the_whole(): void
    {
        $this->budget($this->groupOffice, '50');
        $acting = $this->employeeFor($this->groupOffice, $this->employ($this->groupOffice));
        [$ours, $two] = $companies = $this->groupOffice->companyIds();
        self::assertCount(2, $companies);
        $this->travelTo('2027-03-05 09:00:00');
        $this->paid($acting, '1');
        $this->travelTo('2027-03-10 09:00:00');
        $decide = fn (array $says): array => $this->inOffice($this->groupOffice, $this->owner, fn (): array => app(Division::class)->decide($this->groupOffice, $says + ['because' => 'Invented'], $this->owner))[1];
        self::assertSame(['from_today_on'], $decide(['how' => 'equal', 'from_on' => '2027-03-09']));
        self::assertSame([], $decide(['how' => 'equal', 'from_on' => '2027-03-10']));
        $this->paid($acting, '0.333333');
        self::assertSame(['parts_for_every_company'], $decide(['how' => 'by_parts', 'parts' => [$ours => 1], 'from_on' => '2027-03-15']));
        self::assertSame(['parts_for_every_company'], $decide(['how' => 'by_parts', 'parts' => [$ours => 1, $two => 2, (int) $this->theirs->id => 1], 'from_on' => '2027-03-15']));
        self::assertSame([], $decide(['how' => 'by_parts', 'parts' => [$ours => 1, $two => 2], 'from_on' => '2027-03-15']));
        $this->travelTo('2027-03-16 09:00:00');
        $this->paid($acting, '1');

        $told = $this->inOffice($this->groupOffice, $this->owner, fn (): array => app(Division::class)->of($this->groupOffice, $this->march($this->groupOffice)));
        // Before a rule: undivided. 0.333333 in two: 0.166667 and 0.166666. One dollar, one to two: 0.333333 and 0.666667.
        self::assertSame(['shares' => [$ours => '0.500000', $two => '0.833333'], 'undivided' => '1.000000', 'total' => '2.333333'], $told);
        // The office of the company shows neither its part nor that there is one.
        self::assertSame('0.000000', $this->inOffice($this->oursOffice, $this->owner, fn (): string => app(OfficeLedger::class)->sum(app(OfficeLedger::class)->rows($this->oursOffice))['total']));
        self::assertSame([], $this->inOffice($this->oursOffice, $this->owner, fn (): array => WorkforceCostShare::query()->get()->all()));
    }

    #[Test]
    public function parts_of_any_amount_come_to_it_exactly(): void
    {
        foreach ([['0.000001', [1 => 1, 2 => 1, 3 => 1]], ['1', [1 => 1, 2 => 1, 3 => 1]], ['17.123457', [1 => 7, 2 => 0, 3 => 13, 4 => 1]], ['0', [1 => 5]]] as [$amount, $parts]) {
            $divided = Division::divided(BigDecimal::of($amount), $parts);
            self::assertTrue(BigDecimal::of($amount)->isEqualTo(array_reduce($divided, static fn (BigDecimal $so, BigDecimal $one): BigDecimal => $so->plus($one), BigDecimal::zero())), $amount);
        }
    }

    #[Test]
    public function the_month_is_looked_ahead_to_from_real_use_alone(): void
    {
        $outlook = fn (): array => $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(Outlook::class)->ofTheMonth($this->oursOffice));
        self::assertSame(['unavailable', 'not_enough_use', null], [$outlook()['state'], $outlook()['why'], $outlook()['basis']]);

        $this->budget($this->oursOffice, '50');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        // The first day is not whole. Then fourteen days: one dollar a day in the first week, two in the second.
        foreach (range(5, 19) as $day) {
            $this->travelTo(sprintf('2027-03-%02d 09:00:00', $day));
            $this->paid($acting, $day <= 12 ? '1' : '2');

            if ($day === 12) {
                $this->travelTo('2027-03-12 10:00:00');
                self::assertSame('unavailable', $outlook()['state'], 'Six whole days are too few.');
            }
        }

        $this->travelTo('2027-03-20 09:00:00');
        $said = $outlook();
        // Spent: 8 x 1 + 7 x 2 = 22. A day: 21 / 14 = 1.5. Eleven days are left.
        self::assertSame(['estimated', '38.50', '33.00', '44.00', '22.000000', 11], [$said['state'], $said['amount'], $said['low'], $said['high'], $said['so_far'], $said['days_left']]);
        self::assertSame(['days' => 14, 'calls' => 14, 'from' => '2027-03-06', 'to' => '2027-03-19', 'estimated' => '0.000000'], $said['basis']);
        self::assertSame(['work_goes_on_as_before', 'prices_stay'], $said['assumes']);
        self::assertSame('unavailable', $this->inOffice($this->twoBooksOffice, $this->insider, fn (): array => app(Outlook::class)->ofTheMonth($this->twoBooksOffice))['state'], 'Another office lends no figures.');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function march(WorkforceOffice $office): array
    {
        $from = CarbonImmutable::parse('2027-03-01', app(OfficeDay::class)->zone($office));

        return [$from, $from->addMonth()];
    }
}
