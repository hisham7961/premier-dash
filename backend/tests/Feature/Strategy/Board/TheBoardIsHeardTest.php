<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Jobs\Strategy\HoldTheBoard;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyDecisionVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** What the board makes of a question, worked out by hand beside it, and what it does where it does not know. */
final class TheBoardIsHeardTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theBoardIsReady();
    }

    /**
     * Money 100 of 25, cash 50 of 15, law 50 of 15, goals 100 of 15, ability 50 of 10, reaction 40 of 10 and risk
     * 45 of 10: 25 + 7.5 + 7.5 + 15 + 5 + 4 + 4.5 = 68.5. To leave it as it is is 50 of everything.
     */
    #[Test]
    public function the_options_are_weighed_by_rules_beside_leaving_it_as_it_is(): void
    {
        $session = $this->heard($this->opened());
        $told = $this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$session->id))->assertOk()->assertJsonPath('data.state', 'heard')->json('data');
        $rows = collect($told['result']['options'])->keyBy('key');
        $money = collect($rows['north']['marks'])->firstWhere('criterion', 'money');

        $this->assertSame(0, bccomp('100', $money['value'], 4));
        $this->assertSame(0, bccomp('68.5', $rows['north']['score'], 4), $rows['north']['score']);
        $this->assertSame(0, bccomp('50', $rows['nothing']['score'], 4));
        $this->assertSame('north', $told['result']['recommended']);
        $this->assertStringContainsString('68.5', $told['result']['why'][0]['text']);
        $this->assertStringContainsString('18.5', $told['result']['why'][0]['text']);
        $this->assertCount(8, $told['voices']);
        $this->assertNull(collect($told['voices'])->firstWhere('voice', 'audit')['option'] ?? null, 'The audit chooses nothing.');

        // Its Arabic is Arabic, and no sentence is a key.
        array_walk_recursive($told, function (mixed $value, int|string $key): void {
            if (in_array($key, ['text', 'text_ar'], true)) {
                $this->assertStringNotContainsString('strategy_', (string) $value);
            }
        });
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $told['result']['why'][0]['text_ar']);
    }

    #[Test]
    public function nothing_is_recommended_while_the_law_of_the_first_is_open_and_nothing_that_is_forbidden(): void
    {
        $this->law->state = LegalStanding::NOT_RESEARCHED;
        $result = $this->resultOf($this->heard($this->opened()));
        $this->assertNull($result->recommended);
        $this->assertStringContainsString('law', $result->why[0]['key']);

        $this->law->state = LegalStanding::BLOCKED;
        $result = $this->resultOf($this->heard($this->opened()));
        $this->assertSame('nothing', $result->recommended, 'What the law stands in the way of is not in the running.');
        $this->assertNotSame([], $result->matrix[array_search('north', array_column($result->matrix, 'key'), true)]['blockers']);
    }

    #[Test]
    public function what_nobody_worked_out_counts_as_unknown_and_not_as_nought(): void
    {
        $bare = ['key' => 'bare', 'name' => 'Something else'];
        $result = $this->resultOf($this->heard($this->opened(['options' => [$bare]])));
        $row = collect($result->matrix)->firstWhere('key', 'bare');

        $this->assertNull($row['score']);
        $this->assertNull($result->recommended);
        $this->assertNotSame([], $result->gaps);
        $this->assertSame('unknown', $result->confidence['level']);
    }

    #[Test]
    public function a_part_that_cannot_answer_is_named_and_the_others_are_heard(): void
    {
        $this->law->fails = true;
        $session = $this->heard($this->opened());
        $told = $this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$session->id))->assertOk()->json('data');

        $this->assertSame('heard', $told['state']);
        $this->assertNull($told['result']['recommended']);
        $this->assertContains('law', array_column($told['missing'], 'part'));
    }

    #[Test]
    public function called_twice_it_is_one_meeting_and_a_worker_that_comes_twice_holds_it_once(): void
    {
        Queue::fake();
        $decision = $this->opened();
        $first = $this->act($decision, 'sessions')->assertCreated()->json('data.id');
        $this->assertSame($first, $this->act($decision, 'sessions')->json('data.id'));
        $this->writes($decision, ['scope' => 'Only the north'])->assertUnprocessable()->assertJsonPath('problems', ['the_board_is_sitting']);

        foreach ([1, 2] as $time) {
            app()->call([new HoldTheBoard((int) $this->ours->id, (int) $first), 'handle']);
        }

        $this->assertSame(1, StrategyBoardResult::query()->withoutGlobalScopes()->count());
        $this->assertSame(8, StrategyBoardVoice::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_worker_that_died_leaves_a_meeting_that_is_held_later_and_after_three_times_is_said_to_have_failed(): void
    {
        Queue::fake();
        $decision = $this->opened();
        $id = (int) $this->act($decision, 'sessions')->json('data.id');
        $dies = static fn (int $times): int => StrategyBoardSession::query()->withoutGlobalScopes()->whereKey($id)->update(['state' => 'sitting', 'attempts' => $times, 'started_at' => now()->subHour()]);

        // Nobody was told, because whoever held it was gone. The turn of the board finds it and gives it out again.
        $dies(1);
        $this->follow();
        Queue::assertPushed(HoldTheBoard::class, 2);
        $dies(3);
        $this->travel(1)->hours();
        $this->follow();
        $this->assertSame('failed', StrategyBoardSession::query()->withoutGlobalScopes()->findOrFail($id)->state);

        $this->assertSame('under_review', $this->decision((int) $decision->id)->state);
        $this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$id))->assertOk()->assertJsonPath('data.result', null);
        $this->assertNotSame($id, $this->act($decision, 'sessions')->assertCreated()->json('data.id'));
    }

    #[Test]
    public function whoever_may_not_see_the_money_is_told_of_the_meeting_and_not_of_what_rests_on_it(): void
    {
        $session = $this->heard($this->opened());
        $blind = $this->userWith([P::STRATEGY_VIEW, P::LEGAL_VIEW], [$this->books['ours']->id]);
        $told = $this->callAs($blind, 'GET', $this->at('board-sessions/'.$session->id));

        $told->assertOk()->assertJsonPath('data.result', null)->assertJsonPath('data.result_withheld', true)->assertJsonPath('data.voices_withheld', true)->assertJsonPath('data.facts_withheld', true);
        $this->assertArrayNotHasKey('project', collect($told->json('data.version.options'))->firstWhere('key', 'north'));
        $this->assertStringNotContainsString('68.5', (string) $told->getContent());
    }

    private function resultOf(StrategyBoardSession $session): StrategyBoardResult
    {
        $this->assertSame('heard', $session->state);
        $this->assertInstanceOf(StrategyDecisionVersion::class, StrategyDecisionVersion::query()->withoutGlobalScopes()->find($session->decision_version_id));

        return StrategyBoardResult::query()->withoutGlobalScopes()->where('session_id', $session->id)->sole();
    }
}
