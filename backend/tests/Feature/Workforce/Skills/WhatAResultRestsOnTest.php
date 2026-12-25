<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\ContractCheck;
use App\Domain\Workforce\Skills\HowFarRead;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Ways\MakesAFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** Which rights a skill reads with, and which ones what it brings back rests on. */
final class WhatAResultRestsOnTest extends TestCase
{
    use RefreshDatabase;
    use SkillWorld;

    private const MAY = ['from' => '2026-05-01', 'to' => '2026-05-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        Http::fake();
        Bus::fake();
        $this->aMonthOfBooks();
    }

    #[Test]
    public function figures_of_two_accounts_rest_on_the_same_rights_as_those_of_one(): void
    {
        foreach (['financial_analysis', 'profitability', 'expense_analysis', 'receivables_review', 'commerce'] as $skill) {
            $one = $this->use($this->oursOffice, $skill, self::MAY);
            $two = $this->use($this->twoBooksOffice, $skill, self::MAY);
            $this->assertSame([], array_values(array_diff($one->restsOn, $two->restsOn)), $skill);
        }

        $two = $this->use($this->twoBooksOffice, 'financial_analysis', self::MAY);
        // 100 and 100 again, less 40.
        $this->assertSame('160.00', self::amounts($two)['net_profit@c'.$this->books['gulf']->id]);
        $this->assertSame([], array_diff([P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_EXPENSES], $two->restsOn));
    }

    #[Test]
    public function each_statement_is_read_by_whoever_the_report_itself_permits_and_rests_on_the_journals_it_lays_open(): void
    {
        foreach (['financial_summary', 'profit_and_loss', 'balance_sheet', 'cash_flow_statement', 'trial_balance'] as $id) {
            foreach ([$this->insider, $this->owner] as $reader) {
                $result = $this->use($this->oursOffice, 'financial_reports', ['report' => $id] + self::MAY, $reader);
                $this->assertSame([SkillResult::DONE, [$id]], [$result->state, array_column($result->tables, 'key')], $id);
            }

            $this->assertSame([], array_diff(ReportCatalogue::get($id)->opensWith(), $result->restsOn), $id);
        }

        // The statement keeps to its own terms: without the right over payroll there is none, and no word of a reason that is not so.
        $this->takeAway(P::FINANCE_VIEW_PAYROLL_EXPENSES);
        $this->assertSame([SkillResult::REFUSED, 'not_permitted'], [($refused = $this->use($this->oursOffice, 'financial_reports', ['report' => 'profit_and_loss'] + self::MAY))->state, $refused->why]);
    }

    #[Test]
    public function the_facts_of_tax_are_told_to_whoever_may_see_tax_and_to_nobody_else(): void
    {
        $told = $this->use($this->oursOffice, 'tax_facts', self::MAY);
        $this->assertNotSame(SkillResult::REFUSED, $told->state, (string) $told->why);
        $this->assertContains(P::TAX_VIEW_EXPOSURE, $told->restsOn);

        $this->takeAway(P::TAX_VIEW_EXPOSURE);
        $refused = $this->use($this->oursOffice, 'tax_facts', self::MAY);
        $this->assertSame(['not_permitted', ['right:'.P::TAX_VIEW_EXPOSURE]], [$refused->why, $refused->unknown]);
    }

    #[Test]
    public function a_file_is_made_of_every_report_its_person_may_have_as_one_and_names_every_right_in_it(): void
    {
        $refused = [];

        foreach (MakesAFile::reports() as $id) {
            $report = ReportCatalogue::get($id);
            $result = $this->use($this->oursOffice, 'report_file', ['report' => $id, 'format' => in_array('xlsx', $report->formats, true) ? 'xlsx' : 'csv'] + self::MAY);

            if ($result->state !== SkillResult::DONE) {
                $refused[$id] = $result->why;

                continue;
            }

            $opened = $this->readingAs($this->insider, fn (): array => CompanyAuthority::whatOpened($this->insider, $report->fileOpensWith(), [(int) $this->books['ours']->id]));
            $this->assertSame([], array_diff($opened, $result->restsOn), $id);
        }

        $this->assertNotContains('not_permitted', $refused);
        $this->assertSame([], $refused);
    }

    #[Test]
    public function a_skill_that_names_fewer_rights_than_its_reports_and_figures_take_does_not_pass_its_check(): void
    {
        $check = app(ContractCheck::class);
        $all = app(SkillLibrary::class)->all();
        $with = static function (string $key, array $rights, array $opens) use ($all): Ability {
            $one = $all[$key];
            $is = $one->definition();
            $less = new SkillDefinition(...['permissions' => $rights] + get_object_vars($is));

            return new Ability($less, $one->act, $one->ways, $opens, $one->instead, $one->piece);
        };

        $this->assertSame(['its_report_needs_more_rights'], $check->of($with('financial_reports', [P::REPORTS_VIEW, P::FINANCE_VIEW], [P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_BANK_BALANCES])));
        $this->assertSame(['its_report_needs_more_rights', 'its_figures_need_more_rights'], $check->of($with('tax_facts', [P::REPORTS_VIEW, P::FINANCE_VIEW_TAX], [])));
        $this->assertSame(['its_report_needs_more_rights'], $check->of($with('report_file', $all['report_file']->definition()->permissions, array_values(array_diff($all['report_file']->opens, [P::PRODUCTS_VIEW_COST])))));
    }

    #[Test]
    public function every_report_says_which_books_it_is_read_from(): void
    {
        $this->assertSame([], array_keys(array_filter(ReportCatalogue::all(), static fn (ReportDefinition $one): bool => HowFarRead::sourcesOf($one) === null)));
    }
}
