<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Markets;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\WithReasons;
use App\Domain\Strategy\Said;
use App\Models\StrategyMarket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** A market that is named again is the decision of whoever names it. The one before belongs to its history. */
final class WhoDecidedLastTest extends TestCase
{
    use MarketsWorld;
    use RefreshDatabase;

    #[Test]
    public function the_decision_before_is_told_to_whoever_may_read_it_and_the_others_learn_nothing_of_it(): void
    {
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS]);
        $who = $this->weAre($this->ours);
        $market = $this->unattended($this->ours, function () use ($who): int {
            $book = app(MarketBook::class);
            $market = $book->suggest($who, ['kind' => 'country', 'country' => 'OM'], [WithReasons::kept(Said::of('strategy_markets.because.customers', ['days' => 365]), [P::FINANCE_VIEW])]);
            $this->assertSame([], $book->decide($who, $market, StrategyMarket::SET_ASIDE, 'Too few of them pay', $this->owner));

            return (int) $market->id;
        });

        $this->say('POST', 'markets', ['kind' => 'country', 'country' => 'OM'])->assertCreated()->assertJsonPath('data.state.value', 'followed')
            ->assertJsonPath('data.decided_by', $this->insider->name)->assertJsonPath('data.answered_before', []);

        $sees = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::FINANCE_VIEW], [$this->books['ours']->id]));
        $before = $this->callAs($sees, 'GET', '/api/v1/strategy/companies/'.$this->ours->id.'/markets/'.$market)->assertOk()->json('data.answered_before');
        $this->assertSame([['set_aside', $this->owner->name, 'Too few of them pay']], array_map(static fn (array $one): array => [$one['state']['value'], $one['by'], $one['because']], $before));
    }
}
