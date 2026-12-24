<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBrief;
use App\Models\StrategyParty;
use App\Models\StrategyResearchRun;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** The center is turned off for one company while its work waits in the queue and its answers are kept, and on again. */
final class WorkThatWaitedTest extends TestCase
{
    use LooksAround, SitsWithTheBoard {
        LooksAround::known insteadof SitsWithTheBoard;
        LooksAround::asked insteadof SitsWithTheBoard;
    }
    use RefreshDatabase;

    private const SHOP = 'bloom.example.test/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->theBoardIsReady(writer: [P::STRATEGY_PREPARE, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_RESEARCH]);
        $this->profile($this->ours, self::aShop());
        $this->profile($this->planned, self::aShop());
        $this->web([self::SHOP => self::shopPage('Bloom Cosmetics', '<p>Cosmetics for every day. Lipstick, face cream and more cosmetics.</p>', ['Lipstick' => '5.000'])]);
        $this->searchFinds(['' => ['https://'.self::SHOP]]);
        // A worker of its own, as an installation has it: what is asked for waits until somebody takes it.
        config(['queue.default' => 'database']);
    }

    #[Test]
    public function what_waited_does_nothing_while_it_is_off_and_goes_on_once_it_is_on_again(): void
    {
        // The other company of the owner has work of its own, which nobody turned off.
        $this->turnFor($this->planned, true);
        $elsewhere = $this->asksFor($this->planned);
        $asked = $this->asksFor($this->ours);
        [$went, $stayed, $page] = $this->joinsTwo();
        $this->assertGreaterThan(5, DB::table('jobs')->count());

        $this->turnFor($this->ours, false);
        $this->works();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(['asked', 0, 0], $this->stands($this->ours, $asked));
        $this->assertSame(['heard', 1], array_slice($this->stands($this->planned, $elsewhere), 0, 2));
        $this->assertSame([], $this->searched?->getArrayCopy() ?? []);
        $this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$asked['session']))->assertForbidden()->assertJsonPath('error', 'strategy_is_off');

        // Nobody asks for any of it again.
        $this->turnFor($this->ours, true);
        $this->travel(1)->days();
        $this->unattended($this->ours, fn () => Artisan::call('premier:strategy-turns'));
        $this->works();

        $this->assertSame('heard', $this->stands($this->ours, $asked)[0]);
        $this->assertNotSame([], $this->searched->getArrayCopy());
        $this->assertSame(StrategyResearchRun::FINISHED, $this->unattended($this->ours, fn (): string => StrategyResearchRun::query()->whateverItNeeds()->findOrFail($asked['run'])->state));
        $this->assertSame([$stayed], $this->unattended($this->ours, fn (): array => StrategyWatchItem::query()->whateverItNeeds()->whereKey($page)->pluck('strategy_party_id')->map(intval(...))->all()), "The page of {$went} belongs to the one that stayed.");

        // A brief is for whoever waits for it. It is asked for again, and written.
        $this->say('POST', 'office/briefs', ['kind' => 'daily'])->assertAccepted();
        $this->works();
        $this->assertGreaterThan(0, $this->stands($this->ours, $asked)[1]);
    }

    #[Test]
    public function what_was_answered_before_reads_word_for_word_the_same_afterwards(): void
    {
        $asked = $this->asksFor($this->ours);
        $this->works();
        $addresses = ['board-sessions/'.$asked['session'], 'decisions/'.$asked['decision'], 'research/runs/'.$asked['run'], 'profile', 'office/briefs', 'rivals', 'research/searches'];
        $read = fn (): array => array_map(fn (string $one): string => (string) $this->say('GET', $one)->getContent(), $addresses);
        $before = $read();
        $kept = $this->unattended($this->ours, fn (): int => StrategyBrief::query()->whateverItNeeds()->count());

        $this->turnFor($this->ours, false);
        array_map(fn (string $one) => $this->say('GET', $one)->assertForbidden()->assertJsonPath('error', 'strategy_is_off'), $addresses);
        Artisan::call('premier:strategy-turns');
        $this->works();
        $this->turnFor($this->ours, true);

        $this->assertSame($before, $read());
        $this->assertSame([1, 1], [$kept, $this->unattended($this->ours, fn (): int => StrategyBrief::query()->whateverItNeeds()->count())]);
    }

    /** A run of research, a meeting of the board and a brief. @return array{run: int, session: int, decision: int} */
    private function asksFor(LegalEntity $company): array
    {
        $decision = $this->say('POST', 'decisions', ['kind' => 'investment', 'language' => 'en', 'question' => 'Do we open a shop in the north?', 'options' => [self::north()]], $company)->assertCreated()->json('data.id');
        $session = $this->say('POST', "decisions/{$decision}/sessions", company: $company)->assertCreated()->json('data.id');
        $this->say('POST', 'office/briefs', ['kind' => 'daily'], $company)->assertAccepted();
        $run = $company->is($this->ours) ? $this->say('POST', 'research/runs', ['kind' => 'competitor', 'words' => ['Bloom'], 'languages' => ['en']])->assertSuccessful()->json('data.id') : 0;

        return ['run' => (int) $run, 'session' => (int) $session, 'decision' => (int) $decision];
    }

    /** @return array{0: string, 1: int, 2: int} the meeting, the briefs and the pages that were asked for */
    private function stands(LegalEntity $company, array $asked): array
    {
        return $this->unattended($company, fn (): array => [
            StrategyBoardSession::query()->whateverItNeeds()->findOrFail($asked['session'])->state, StrategyBrief::query()->whateverItNeeds()->count(), count($this->searched ?? []),
        ]);
    }

    /** Somebody joins two rows of one party just before. @return array{0: int, 1: int, 2: int} the one that went, the one that stayed and a page that is watched */
    private function joinsTwo(): array
    {
        return $this->unattended($this->ours, function (): array {
            $book = app(PartyBook::class);
            $who = $this->known($this->ours);
            $sure = Said::of('strategy_core.because.one_source');
            [$one, $other] = array_map(static fn (string $name): StrategyParty => $book->suggest($who, new PartyDraft($name, 'look', [PartyRole::COMPETITOR => [$sure]], Confidence::of('low', $sure))), ['Quay Goods', 'Quay Goods Trading']);
            $list = StrategyWatchlist::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Rivals']);
            $page = StrategyWatchItem::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_watchlist_id' => $list->id, 'strategy_party_id' => $other->id, 'kind' => 'site', 'way' => 'page', 'digest' => str_repeat('0', 64), 'origin' => 'seed', 'every_hours' => 24, 'name' => 'Quay', 'address' => 'https://quay.example.test/', 'state' => 'watched', 'next_at' => now()->addYear()]);
            $book->merge($one, $other, $this->insider, 'The same shop');

            return [(int) $other->id, (int) $one->id, (int) $page->id];
        });
    }

    private function works(): void
    {
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => implode(',', DB::table('jobs')->distinct()->pluck('queue')->all() ?: ['default']), '--sleep' => 0, '--tries' => 1]);

        // What a worker did may have left more behind.
        if (DB::table('jobs')->where('available_at', '<=', now()->getTimestamp())->exists()) {
            $this->works();
        }
    }

    private function say(string $how, string $where, array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->callAs($this->insider, $how, $this->at($where, $company ?? $this->ours), $with);
    }
}
