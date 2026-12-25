<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Costs\Amounts;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** The numbers of `docs/v6/PERFORMANCE_BUDGET_AND_MODEL_ROUTING.md`: a page asks no more of the database when more was spent. */
final class WhatTheCostsAskOfTheDatabaseTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    /** Queries at the most, the doors in front of the address included. */
    private const PAGES = ['' => 100, '/by/deployment' => 50, '/entries' => 55, '/load' => 70, '/budgets' => 70];

    private const TO_BE_LET = 50;

    private const TO_BE_ASKED = 35;

    #[Test]
    public function a_page_costs_the_same_with_three_lines_and_with_sixty(): void
    {
        $this->openTheBooksOfCost();

        foreach (range(1, 4) as $version) {
            $this->budget($this->oursOffice, (string) (100 + $version));
        }

        $this->spend(3);
        $few = array_map($this->queriesOf(...), array_keys(self::PAGES));
        $this->spend(57);

        foreach (array_keys(self::PAGES) as $i => $page) {
            $many = $this->queriesOf($page);
            self::assertLessThanOrEqual(self::PAGES[$page], $many, $page);
            self::assertLessThanOrEqual($few[$i] + 2, $many, $page.' asks more when more was spent.');
        }
    }

    #[Test]
    public function to_be_let_and_to_be_asked_for_costs_little_also_three_pieces_deep(): void
    {
        $this->openTheBooksOfCost();
        $this->budget($this->oursOffice, '100');
        $layla = $this->employ($this->oursOffice, ['budget' => ['day' => '50', 'currency' => 'USD']]);
        $above = null;

        foreach (range(0, 3) as $depth) {
            $above = $this->order($this->oursOffice, $layla, ['parent_id' => $above?->id, 'depth' => $depth, 'limits' => ['money' => '40', 'currency' => 'USD']]);
        }

        $acting = $this->employeeFor($this->oursOffice, $layla, $above);
        $this->atWork($acting, function () use ($acting): void {
            $purse = app(PursesOfRuns::class)->ofRun(1, $acting, $next = new Amounts('0.01', 'USD', 10, 0, 1, 1));
            self::assertLessThanOrEqual(self::TO_BE_LET, $this->queries(static fn (): bool => $purse->allows($next)), 'to be let');
            self::assertNull($purse->why());
            self::assertLessThanOrEqual(self::TO_BE_ASKED, $this->queries(fn () => app(BudgetKeeper::class)->reserve($this->priced, $acting->user, 1_000, 0, 'workforce')), 'to be asked');
        });
    }

    private function spend(int $times): void
    {
        foreach (range(1, $times) as $i) {
            $layla = $this->employ($this->oursOffice, as: ['name_en' => 'Number '.$i]);
            $this->paid($this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla)), '0.01', 1_000);
        }
    }

    private function queriesOf(string $page): int
    {
        return $this->queries(fn () => $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/costs".$page)->assertOk());
    }

    private function queries(Closure $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $asked;
    }
}
