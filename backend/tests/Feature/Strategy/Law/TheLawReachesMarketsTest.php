<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Law;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Markets\EntryDesk;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChangesTheLaw;
use Tests\Support\MarketsWorld;
use Tests\TestCase;

/** A paper on going into a market is read against the law of that market each time, so a change holds at once. */
final class TheLawReachesMarketsTest extends TestCase
{
    use ChangesTheLaw;
    use MarketsWorld;
    use RefreshDatabase;

    #[Test]
    public function a_paper_says_that_the_law_reads_otherwise_in_its_market_and_a_paper_elsewhere_does_not(): void
    {
        $this->travelTo('2026-07-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE, P::LEGAL_VIEW]);
        $this->theLawIsRead();
        $this->weAre($this->ours);
        $this->country('KW');
        $this->country('OM');
        [$here, $there] = [$this->paperIn('KW'), $this->paperIn('OM')];
        $this->assertSame([false, false], [$this->isOld($here), $this->isOld($there)]);

        $rule = $this->aRuleComes('KW');
        $this->assertInstanceOf(LegalRuleVersion::class, $rule);
        $this->assertSame([true, false], [$this->isOld($here), $this->isOld($there)]);
        $this->itIsTakenBack($rule);
        $this->assertSame([false, false], [$this->isOld($here), $this->isOld($there)]);

        $rule = $this->aRuleComes('OM');
        $under = $this->paperIn('OM');
        $this->assertSame([false, true, false], [$this->isOld($here), $this->isOld($there), $this->isOld($under)]);
        $this->travelTo('2026-07-20 08:00:00');
        $this->itIsReplaced($rule, '2026-07-16');
        $this->assertSame([false, true], [$this->isOld($here), $this->isOld($under)]);
    }

    private function paperIn(string $country): int
    {
        $line = static fn (string $key, string $kind, string $for, string $amount): array => ['key' => $key, 'name' => $key, 'kind' => $kind, 'what_for' => $for, 'currency' => 'KWD', 'basis' => 'assumed', 'amounts' => [$amount]];
        $market = $this->markets[$country] ??= $this->named($country);

        return (int) $this->say('POST', 'market-entries', [
            'market_id' => $market, 'name' => 'Going into '.$country,
            'plan' => ['currency' => 'KWD', 'starts_on' => '2026-08-01', 'months' => 1, 'lines' => [$line('shop', 'outlay', 'premises', '100'), $line('sold', 'revenue', 'sales', '600')]],
            'asks' => array_map(static fn (string $key): array => ['key' => $key, 'state' => 'settled', 'note' => 'Looked into'], EntryDesk::ASKS),
        ])->assertCreated()->json('data.id');
    }

    private function isOld(int $paper): bool
    {
        return in_array('law_is_read_otherwise_now', array_column($this->say('GET', 'market-entries/'.$paper)->assertOk()->json('data.holds_back'), 'what'), true);
    }

    /** @var array<string, int> */
    private array $markets = [];
}
