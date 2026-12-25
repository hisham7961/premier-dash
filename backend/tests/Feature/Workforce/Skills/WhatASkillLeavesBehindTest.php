<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Missing\EmptyPurse;
use App\Domain\Workforce\Missing\NoPulse;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\ReportExport;
use App\Models\StrategyDecision;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** What a skill leaves behind: once for one piece of work, and told also where the rest of it went wrong. */
final class WhatASkillLeavesBehindTest extends TestCase
{
    use RefreshDatabase;
    use SkillWorld;

    private const MAKES = ['decision_draft', 'opportunity_draft', 'plan_draft', 'report_file'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        $this->aMonthOfBooks();
    }

    private function forAnOrder(): ActingFor
    {
        $employee = $this->employeeWith($this->oursOffice, self::MAKES);

        return ActingFor::employee($employee, $this->insider, $this->oursOffice, self::everyRight(), $this->order($this->oursOffice, $employee));
    }

    #[Test]
    public function what_is_asked_twice_for_one_piece_of_work_is_made_once(): void
    {
        $acting = $this->forAnOrder();
        $desk = app(SkillDesk::class);

        foreach (self::MAKES as $skill) {
            $input = self::somethingFor($skill);
            $first = $desk->use($acting, $skill, $input);
            // The same words in another order are the same words.
            $second = $desk->use($acting, $skill, array_reverse($input, true));
            $this->assertCount(1, $first->made, $skill.' '.$first->why);
            $this->assertSame([SkillResult::DONE, $first->made], [$second->state, $second->made], $skill);
        }

        $this->assertSame(1, $this->pastTheDoors(static fn (): int => StrategyDecision::query()->withoutGlobalScopes()->count()));
        $this->assertSame(1, ReportExport::query()->withoutGlobalScopes()->count());

        // Another question, a changed plan and another piece of work are something else.
        $input = self::somethingFor('decision_draft');
        $this->assertNotSame([], $another = $desk->use($acting, 'decision_draft', ['question' => 'Should we close a shop?'] + $input)->made);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($acting->order->id)->update(['plan_version' => DB::raw('plan_version + 1')]));
        $this->assertNotEquals($another, $desk->use($acting, 'decision_draft', $input)->made);
        $this->pastTheDoors(fn () => $this->assertSame(3, StrategyDecision::query()->withoutGlobalScopes()->count()));

        // Without a piece of work each use is one of its own, as a person asks for it.
        $this->use($this->oursOffice, 'decision_draft', $input);
        $this->use($this->oursOffice, 'decision_draft', $input);
        $this->pastTheDoors(fn () => $this->assertSame(5, StrategyDecision::query()->withoutGlobalScopes()->count()));
    }

    #[Test]
    public function a_draft_whose_use_was_not_written_down_is_not_there_either(): void
    {
        $acting = $this->forAnOrder();
        WorkforceSkillUse::creating(static fn () => throw new \RuntimeException('The worker is gone'));

        try {
            app(SkillDesk::class)->use($acting, 'decision_draft', self::somethingFor('decision_draft'));
            $this->fail('It went on');
        } catch (\RuntimeException $gone) {
            $this->assertSame('The worker is gone', $gone->getMessage());
        } finally {
            WorkforceSkillUse::flushEventListeners();
        }

        $this->assertSame(0, $this->pastTheDoors(static fn (): int => StrategyDecision::query()->withoutGlobalScopes()->count()));
    }

    #[Test]
    public function what_was_made_with_a_right_that_is_gone_is_not_handed_over_again(): void
    {
        $acting = $this->forAnOrder();
        $input = ['report' => 'products', 'from' => '2026-05-01', 'to' => '2026-05-31'];
        $first = app(SkillDesk::class)->use($acting, 'report_file', $input);
        $this->assertContains(P::PRODUCTS_VIEW_COST, $first->restsOn);

        $this->takeAway(P::PRODUCTS_VIEW_COST);
        $second = app(SkillDesk::class)->use($acting, 'report_file', $input);
        $this->assertNotSame($first->made, $second->made);
        $this->assertNotContains(P::PRODUCTS_VIEW_COST, $second->restsOn);
    }

    #[Test]
    public function a_file_that_was_made_is_told_where_the_next_one_goes_wrong_and_is_not_made_again(): void
    {
        $employee = $this->employeeWith($this->twoBooksOffice, ['report_file']);
        $acting = ActingFor::employee($employee, $this->insider, $this->twoBooksOffice, self::everyRight(), $this->order($this->twoBooksOffice, $employee));
        $use = static fn (): SkillResult => app(SkillDesk::class)->use($acting, 'report_file', self::somethingFor('report_file'));
        $begun = 0;
        ReportExport::creating(static function () use (&$begun): void {
            ++$begun === 2 && throw new \RuntimeException('The disk is full');
        });

        try {
            $half = $use();
        } finally {
            ReportExport::flushEventListeners();
        }

        $this->assertSame([SkillResult::DONE, ['covered' => 1, 'of' => 2, 'what' => 'readings']], [$half->state, $half->coverage]);
        $this->assertContains('went_wrong', $half->unknown);
        $files = static fn (): array => ReportExport::query()->withoutGlobalScopes()->where('status', ReportExport::COMPLETED)->orderBy('id')->pluck('id')->all();
        $this->assertSame($files(), array_column($half->made, 'id'));
        $this->assertEquals($half->made, $this->pastTheDoors(static fn (): array => WorkforceSkillUse::query()->latest('id')->firstOrFail()->made));

        // Whoever goes on gets the one that is there and the one that was missing.
        $whole = $use();
        $this->assertSame([$half->made[0], 2, null], [$whole->made[0], count($whole->made), $whole->coverage]);
        $this->assertCount(2, $files());
    }

    #[Test]
    public function what_was_read_before_a_fault_stands(): void
    {
        $books = 0;
        $reading = new Reading('en');
        $this->inOffice($this->twoBooksOffice, $this->insider, function () use ($reading, &$books): void {
            $call = new SkillCall(ActingFor::person($this->insider, $this->twoBooksOffice), [], new NoPulse, new EmptyPurse);
            $parts = app(Parts::class)->eachBook($call, $reading, static function ($part) use ($reading, &$books): void {
                // The second set of books breaks while it is read.
                ++$books === 2 && DB::select('select 1 from no_such_table');
                $reading->metric('cash', ['en' => 'Cash', 'ar' => 'النقد'], '5.000', $part, 'books', null);
            });
            $this->assertSame(2, $parts);
        });
        $result = $reading->result(2);
        $this->assertSame([SkillResult::DONE, 1, ['went_wrong'], ['covered' => 1, 'of' => 2, 'what' => 'readings']], [$result->state, count($result->figures), $result->unknown, $result->coverage]);
    }
}
