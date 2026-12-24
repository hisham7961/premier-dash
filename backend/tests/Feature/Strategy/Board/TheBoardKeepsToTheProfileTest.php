<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** One question, asked again after the company said something else of itself in its profile. */
final class TheBoardKeepsToTheProfileTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theBoardIsReady(writer: [...self::WRITES, P::FINANCE_VIEW_BANK_BALANCES]);
    }

    /** A shop that takes 1000 before it brings anything, and then brings 400 less 100 in each of four months. */
    #[Test]
    public function the_advice_follows_the_budget_of_the_company(): void
    {
        $shop = self::north();
        $shop['project']['lines'][] = ['key' => 'fitting', 'kind' => 'outlay', 'basis' => 'quoted', 'currency' => 'KWD', 'from' => 1, 'to' => 1, 'amount' => '1000'];
        $decision = $this->opened(['options' => [$shop]]);
        $cash = fn (): array => collect(collect($this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$this->heard($decision)->id))->assertOk()->json('data.result.options'))->keyBy('key')['north']['marks'])->firstWhere('criterion', 'cash');

        foreach (['before it named one' => [null, false], 'one above what it takes' => ['1500', false], 'one below it' => ['500', true], 'and the one above it again' => ['1500', false]] as $when => [$budget, $isOver]) {
            $this->travel(1)->minutes();
            $this->says($budget === null ? [] : [Section::LIMITS => [new Statement('limit:budget', ['kind' => 'budget', 'amount' => $budget, 'currency' => 'KWD'], Standing::OWNER_STATED, isPublic: false, needs: [P::STRATEGY_VIEW_FINANCE])]]);
            $this->assertSame($isOver, ($cash()['why']['key'] ?? null) === 'strategy_board.marks.cash.over_the_budget', $when.': '.json_encode($cash()));
        }
    }

    /** @param  array<string, list<Statement>>  $more */
    private function says(array $more): void
    {
        $this->unattended($this->ours, function () use ($more): void {
            $made = StrategyProfileVersion::make($this->ours, [Section::GOALS => [new Statement('goal:1', ['name' => 'More shops'], Standing::OWNER_STATED, isPublic: false)], ...$more], $this->owner);
            app(Changes::class)->tell($this->ours, new Change(Change::PROFILE, now()->toImmutable(), 'strategy_profile_versions', (int) $made->id, array_keys($more)));
        });
    }
}
