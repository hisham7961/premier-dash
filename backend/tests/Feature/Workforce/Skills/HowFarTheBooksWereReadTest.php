<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Told;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** Of days nobody has read there is no figure and no nought, and what is told carries the day it is known to. */
final class HowFarTheBooksWereReadTest extends TestCase
{
    use RefreshDatabase;
    use SkillWorld;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in the middle of a month, so that every clock of these companies has the same day.
        $this->travelTo('2026-06-20T09:00:00Z');
        $this->openTheSkills();
        $this->aMonthOfBooks();
    }

    private function lastReadOn(string $moment, ?string $which = null): void
    {
        DB::table('sync_checkpoints')->when($which !== null, fn ($rows) => $rows->where('odoo_connection_id', $this->books[$which]->odoo_connection_id))->update(['last_success_at' => $moment]);
        $this->app->forgetScopedInstances();
    }

    private function one(SkillResult $result, string $key): Figure
    {
        return array_find($result->figures, static fn (Figure $one): bool => $one->key === $key) ?? $this->fail($key.' is not told');
    }

    #[Test]
    public function days_after_the_last_reading_are_not_known_and_a_balance_is_as_old_as_the_reading(): void
    {
        $this->lastReadOn('2026-05-21T09:00:00Z');
        $result = $this->use($this->oursOffice, 'financial_analysis', ['range' => 'this_month']);
        $why = 'books_not_read_since:2026-05-21';

        foreach (['net_invoiced_sales', 'operating_expenses', 'net_profit'] as $key) {
            $this->assertSame([null, $why], [$this->one($result, $key)->value, $this->one($result, $key)->unknown], $key);
        }

        $cash = $this->one($result, 'cash');
        $this->assertSame(['-40.000', '2026-05-21'], [$cash->value, $cash->asOf]);
        $this->assertContains($why, $result->unknown);
        $this->assertSame(['covered' => 0, 'of' => 20, 'what' => 'days'], $result->coverage);
        $this->assertSame('The books were last read from Odoo on 2026-05-21. Nothing is known of the days after it.', Told::why($why)['en']);
        $this->assertStringContainsString('2026-05-21', Told::why($why)['ar']);
        // No statement is drawn up of days that were not read.
        $this->assertSame([], $result->tables);
    }

    #[Test]
    public function days_that_were_read_in_part_give_their_figure_with_the_day_it_is_known_to(): void
    {
        $this->lastReadOn('2026-05-21T09:00:00Z');
        $may = ['from' => '2026-05-01', 'to' => '2026-05-31'];
        $result = $this->use($this->oursOffice, 'financial_analysis', $may);
        $sales = $this->one($result, 'net_invoiced_sales');
        $this->assertSame(['1000.500', '2026-05-21', '2026-05-01/2026-05-21'], [$sales->value, $sales->asOf, $sales->basis]);
        // Twenty days were read to their end, of thirty-one.
        $this->assertSame(['covered' => 20, 'of' => 31, 'what' => 'days'], $result->coverage);
        $this->assertContains('2026-05-21', array_column($result->sources, 'as_of'));

        // Read once May was over, it is all of May. How old the reading is by now says nothing about it.
        $this->lastReadOn('2026-06-02T09:00:00Z');
        $whole = $this->use($this->oursOffice, 'financial_analysis', $may);
        $this->assertSame([null, '2026-05-31'], [$whole->coverage, $this->one($whole, 'net_invoiced_sales')->asOf]);
        $this->assertSame([], array_filter($whole->unknown, static fn (string $one): bool => str_starts_with($one, 'books_not_read')));
    }

    #[Test]
    public function a_month_that_is_going_on_is_known_to_today_and_one_to_come_not_at_all(): void
    {
        $now = $this->use($this->oursOffice, 'financial_analysis', ['range' => 'this_month']);
        $this->assertSame(['2026-06-20', '0.000'], [$this->one($now, 'net_invoiced_sales')->asOf, $this->one($now, 'net_invoiced_sales')->value]);
        $this->assertNull($now->coverage);

        $later = $this->use($this->oursOffice, 'financial_analysis', ['from' => '2030-01-01', 'to' => '2030-01-31']);
        $this->assertSame([null, 'not_yet_measured'], [$this->one($later, 'net_invoiced_sales')->value, $this->one($later, 'net_invoiced_sales')->unknown]);
    }

    #[Test]
    public function what_a_tool_a_statement_or_a_file_is_made_of_goes_by_the_same_reading(): void
    {
        $this->lastReadOn('2026-05-21T09:00:00Z');
        $cash = $this->use($this->oursOffice, 'cash_forecast');
        $this->assertSame([SkillResult::DONE, '2026-05-21'], [$cash->state, $this->one($cash, 'opening_cash')->asOf]);
        $this->assertContains('books_not_read_since:2026-05-21', $cash->unknown);

        $june = ['from' => '2026-06-01', 'to' => '2026-06-15'];

        foreach (['financial_reports' => ['report' => 'financial_summary'], 'report_file' => ['report' => 'sales_by_product'], 'product_analysis' => []] as $skill => $input) {
            $result = $this->use($this->oursOffice, $skill, $input + $june);
            $this->assertSame([[], [], []], [$result->tables, array_filter(self::amounts($result), is_string(...)), $result->made], $skill);
            $this->assertContains('books_not_read_since:2026-05-21', $result->unknown, $skill);
        }
    }

    #[Test]
    public function each_account_of_a_company_goes_by_its_own_reading(): void
    {
        $this->lastReadOn('2026-05-21T09:00:00Z', 'gulf');
        $result = $this->use($this->twoBooksOffice, 'financial_analysis', ['range' => 'this_month']);
        $this->assertSame('books_not_read_since:2026-05-21', $this->one($result, 'net_invoiced_sales@c'.$this->books['gulf']->id)->unknown);
        $this->assertSame(['2026-06-20', null], [($riyadh = $this->one($result, 'net_invoiced_sales@c'.$this->books['riyadh']->id))->asOf, $riyadh->unknown]);
    }
}
