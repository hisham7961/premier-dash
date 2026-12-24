<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Ai\Budget\ResearchPurse;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\FreeLimits;
use App\Domain\Research\Limits\PaysForResearch;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\Limits\UsedUp;
use App\Models\ResearchPause;
use App\Models\ResearchUsage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What is read for nothing: how much of it, when, for whom, and who makes it stand still. */
final class WhatResearchMayTakeTest extends TestCase
{
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function free_reading_ends_at_the_limits_an_administrator_set_in_every_window(): void
    {
        $this->freePages(run: 3, day: 5, month: 6);
        CarbonImmutable::setTestNow('2027-01-10 09:00:00');

        $first = $this->research($this->ours, 'one');
        $this->assertTrue($first->take(Allowance::PAGES, 3));
        $this->assertFalse($first->take(Allowance::PAGES, 1));
        $this->assertSame([Allowance::PAGES, Unit::RUN], [$first->why(), $first->usedUp()?->window]);

        $second = $this->research($this->ours, 'two');
        $this->assertTrue($second->take(Allowance::PAGES, 2));
        $this->assertFalse($second->take(Allowance::PAGES, 1));
        $this->assertSame(Unit::DAY, $second->usedUp()?->window);

        CarbonImmutable::setTestNow('2027-01-11 09:00:00');
        $third = $this->research($this->ours, 'three');
        $this->assertTrue($third->take(Allowance::PAGES, 1));
        $this->assertFalse($third->take(Allowance::PAGES, 1));
        $this->assertSame(Unit::MONTH, $third->usedUp()?->window);

        // Another company has all of its own left, and a run that is over was not charged for what it did not get.
        $this->assertTrue($this->research($this->twoBooks)->take(Allowance::PAGES, 3));
        $this->assertSame(6, $this->taken());
    }

    #[Test]
    public function a_run_that_stops_and_is_taken_up_again_does_not_begin_anew(): void
    {
        $this->freePages(run: 3, day: 50, month: 60);
        $this->research($this->ours, 'the same')->take(Allowance::PAGES, 2);

        $this->assertFalse($this->research($this->ours, 'the same')->take(Allowance::PAGES, 2));
        $this->assertTrue($this->research($this->ours, 'the same')->take(Allowance::PAGES, 1));
    }

    #[Test]
    public function a_budget_for_one_kind_of_work_or_one_watchlist_bounds_nothing_else(): void
    {
        $this->budgetFor($this->ours, ['module' => ResearchModule::COMPETITORS, 'month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::DAY => 2]]]);
        [$one, $other] = [(int) $this->aWatchlist($this->ours)->id, (int) $this->aWatchlist($this->ours, 'Pharmacies')->id];
        $this->budgetFor($this->ours, ['module' => ResearchModule::WATCHLISTS, 'watchlist_id' => $one, 'month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::DAY => 1]]]);

        $this->assertFalse($this->research($this->ours, 'a', ResearchModule::COMPETITORS)->take(Allowance::PAGES, 3));
        $this->assertTrue($this->research($this->ours, 'b', ResearchModule::MARKETS)->take(Allowance::PAGES, 3));
        $this->assertFalse($this->research($this->ours, 'c', ResearchModule::WATCHLISTS, $one)->take(Allowance::PAGES, 2));
        $this->assertTrue($this->research($this->ours, 'd', ResearchModule::WATCHLISTS, $other)->take(Allowance::PAGES, 2));
    }

    /** The lock is what makes two processes add up: it comes before the sum, and one company does not wait for another. */
    #[Test]
    public function what_was_taken_is_added_up_behind_a_lock_of_the_company(): void
    {
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql.' '.json_encode($query->bindings);
        });
        $this->research($this->ours)->take(Allowance::PAGES, 1);

        $lock = array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'pg_advisory_xact_lock')));
        $this->assertCount(1, $lock);
        $this->assertStringContainsString((string) $this->ours->id, $lock[0]);
        $sum = array_key_first(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'research_usage')));
        $this->assertLessThan($sum, array_search($lock[0], $asked, true));
    }

    #[Test]
    public function reading_can_stand_still_for_one_company_or_for_all_while_the_rest_goes_on(): void
    {
        $pauses = app(ResearchPauses::class);
        $this->readingAs($this->owner, fn () => $pauses->companyIs($this->ours, ResearchPause::READING, $this->owner, 'The site asked us to'));

        $here = $this->research($this->ours);
        $this->assertFalse($here->take(Allowance::PAGES, 1));
        $this->assertSame(UsedUp::PAUSED, $here->why());
        $this->assertTrue($this->research($this->ours, 'a search')->take(Allowance::SEARCHES, 1));
        $this->assertTrue($this->research($this->twoBooks)->take(Allowance::PAGES, 1));

        $this->readingAs($this->owner, function () use ($pauses): void {
            $pauses->companyIs($this->ours, null, $this->owner);
            $pauses->everywhereIs(ResearchPause::RESEARCH, $this->owner, 'A look at all of it');
        });
        $this->assertFalse($this->research($this->twoBooks, 'later')->take(Allowance::SEARCHES, 1));
        $this->assertTrue($this->research($this->twoBooks, 'own records', ResearchModule::PLANNING)->take(Allowance::SECONDS, 1));

        $this->readingAs($this->owner, fn () => $pauses->everywhereIs(null, $this->owner));
        $this->assertTrue($this->research($this->ours, 'again')->take(Allowance::PAGES, 1));
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.company_paused', 'user_id' => $this->owner->id]);
    }

    #[Test]
    public function research_keeps_to_the_hours_of_the_company_and_to_the_last_day_that_was_approved(): void
    {
        CarbonImmutable::setTestNow('2027-01-10 09:00:00'); // Noon in Kuwait.
        $this->budgetFor($this->ours, ['from_hour' => 22, 'until_hour' => 6, 'until' => '2027-01-12', 'max_age_seconds' => 3600, 'priority' => 2]);

        $noon = $this->research($this->ours, 'noon');
        $this->assertFalse($noon->take(Allowance::PAGES, 1));
        $this->assertSame([UsedUp::OUTSIDE_HOURS, '2027-01-10T19:00:00+00:00'], [$noon->why(), $noon->usedUp()?->again?->utc()->toIso8601String()]);

        CarbonImmutable::setTestNow('2027-01-10 20:00:00');
        $night = $this->research($this->ours, 'night');
        $this->assertTrue($night->take(Allowance::PAGES, 1));
        $this->assertSame([3600, 2], [$night->maxAge, $night->priority]);

        CarbonImmutable::setTestNow('2027-01-13 09:00:00');
        $after = $this->research($this->ours, 'after');
        $this->assertTrue($after->take(Allowance::PAGES, 1));
        $this->assertFalse($after->take(Allowance::MONEY, 10_000));
    }

    /** A copy that is there already costs nothing, and is told so that somebody sees what it saved. */
    #[Test]
    public function what_is_kept_already_or_was_refused_is_counted_beside_what_was_taken(): void
    {
        $this->assertInstanceOf(ResearchPurse::class, app(PaysForResearch::class));
        $run = $this->research($this->ours);
        $run->triedAgain();
        $run->triedAgain();

        $this->assertSame(2, $this->unattended($this->ours, static fn (): int => (int) ResearchUsage::query()->where('unit', Unit::RETRIES)->sum('amount')));
        $this->assertSame(0, $this->unattended($this->twoBooks, static fn (): int => ResearchUsage::query()->count()));
    }

    private function freePages(int $run, int $day, int $month): void
    {
        app(FreeLimits::class)->set([Allowance::PAGES => [Unit::RUN => $run, Unit::DAY => $day, Unit::MONTH => $month]], $this->owner);
    }

    private function taken(): int
    {
        return $this->unattended($this->ours, static fn (): int => (int) ResearchUsage::query()->where('unit', Allowance::PAGES)->sum('amount'));
    }
}
