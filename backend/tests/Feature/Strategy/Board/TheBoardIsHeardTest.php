<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\Fact;
use App\Domain\Strategy\Board\Mark;
use App\Domain\Strategy\Board\Packet;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Jobs\Strategy\HoldTheBoard;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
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
    public function a_meeting_the_adviser_called_waits_while_following_up_is_off_and_one_a_person_called_is_held(): void
    {
        Queue::fake();
        $id = (int) $this->act($this->opened(), 'sessions')->assertCreated()->json('data.id');
        $its = static fn (): StrategyBoardSession => StrategyBoardSession::query()->withoutGlobalScopes()->findOrFail($id);
        $its()->update(['called_by' => null]);
        $terms = Terms::usual()->toKept();
        $asked = $this->callAs($this->owner, 'POST', $this->at('officer/mandates'), [...$terms, 'duties' => ['follow_up' => 'off'] + $terms['duties'], 'responsible_id' => $this->owner->id, 'because' => 'We agreed.'])->assertCreated()->json('data');
        $this->callAs($this->owner, 'POST', $this->at('officer/mandates/'.$asked['id'].'/approve'), ['digest' => $asked['approval']['digest']])->assertOk();

        app()->call([new HoldTheBoard((int) $this->ours->id, $id), 'handle']);
        $this->assertSame(['asked', 0], [$its()->state, (int) $its()->attempts]);
        $its()->update(['called_by' => $this->insider->id]);
        app()->call([new HoldTheBoard((int) $this->ours->id, $id), 'handle']);
        $this->assertSame('heard', $its()->state);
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

    /** Law 50 of 15, goals 100 of 15, ability 50 of 10, reaction 40 of 10 and risk 45 of 10 are 36 of the 60 that are known, which is 60. */
    #[Test]
    public function nothing_is_recommended_while_what_the_first_earns_or_whether_the_cash_covers_it_is_not_known(): void
    {
        $bare = array_diff_key(self::north(), ['project' => 0]);
        $why = fn (array $with): array => array_column($this->resultOf($this->heard($this->opened($with)))->why, 'key');

        foreach ([['options' => [$bare]], ['options' => [$bare], 'weights' => ['money' => '0', 'cash' => '0'], 'weights_because' => 'Money is no object']] as $with) {
            $this->assertSame(['strategy_board.recommendation.money_is_open', 'strategy_board.recommendation.cash_is_open'], $why($with));
        }

        // What it costs is written, however much it is, and the cash was not read.
        $this->assertContains('strategy_board.recommendation.cash_is_open', $why(['options' => [[...$bare, 'cost' => ['amount' => '900000000', 'currency' => 'KWD', 'basis' => 'quoted']]]]));

        // 68.5 leads, and the other may come to 76 once its money and its cash are known.
        $result = $this->resultOf($this->heard($this->opened(['options' => [self::north(), [...$bare, 'key' => 'south', 'name' => 'A shop in the south']]])));
        $this->assertNull($result->recommended);
        $this->assertSame(['strategy_board.recommendation.another_may_be_better', 'A shop in the south'], [$result->why[0]['key'], $result->why[0]['with']['others']]);
    }

    /** A hundred more in a year against what it costs once: 100 - 100,000, 100 - 60, 100 - 100. */
    #[Test]
    public function what_a_lever_brings_is_set_against_what_the_option_costs(): void
    {
        $version = (new StrategyDecisionVersion)->forceFill(['options' => [['key' => 'ads', 'name' => 'Advertising']]]);
        $money = static fn (string $cost, string $currency, string $measure = 'cost'): Mark => Criteria::weigh(Packet::of([
            new Fact('money.ads', 'money', Said::of('strategy_board.facts.cost_alone'), Standing::OWNER_STATED, [P::STRATEGY_VIEW_FINANCE], 'a', more: ['measure' => $measure, 'currency' => 'KWD', 'base' => null, 'lowest_cash' => '-'.$cost]),
            new Fact('whatif.ads', 'whatif', Said::of('strategy_board.facts.whatif'), Standing::ESTIMATED, [P::FINANCE_VIEW_PROFIT], 'b', more: ['currency' => $currency, 'change' => '100.000000']),
        ]), $version)[0]->marks[Criteria::MONEY];

        $this->assertSame(['25', '75', '50'], [$money('100000', 'KWD')->value, $money('60', 'KWD')->value, $money('100', 'KWD')->value]);
        $this->assertNull($money('60', 'USD')->value, 'Two currencies are not set against each other.');
        $this->assertNull($money('60', 'KWD', 'npv')->value, 'A project that cannot be worked out is not told by a lever.');
        $this->assertSame(['money.ads', 'whatif.ads'], $money('60', 'KWD')->restsOn);
    }

    #[Test]
    public function what_the_writer_calls_verified_is_so_only_with_evidence_that_says_it(): void
    {
        $keeps = fn (string $standing): int => $this->unattended($this->ours, fn (): int => (int) app(EvidenceDesk::class)->keep($this->ours, new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'A census '.$standing, 'by' => $this->owner->id], $standing))->id);
        $told = function (array $assumption): array {
            $told = $this->callAs($this->insider, 'GET', $this->at('board-sessions/'.$this->heard($this->opened(['assumptions' => [['text' => 'A hundred thousand people live there', ...$assumption]]]))->id))->assertOk()->json('data');
            $says = collect($told['result']['checks'])->contains(static fn (array $one): bool => str_contains($one['text'], 'A hundred thousand people'));

            return [collect($told['facts'])->firstWhere('section', 'assumptions')['standing'], $says, $told['result']['confidence']['level']];
        };

        $this->assertSame(['owner_stated', true, 'medium'], $told(['basis' => 'verified', 'source' => 'I think so']));
        $this->assertSame(['owner_stated', true, 'medium'], $told(['basis' => 'verified', 'evidence_ids' => [$keeps(Standing::OWNER_STATED)]]));
        $this->assertSame(['verified_internal', false, 'high'], $told(['basis' => 'verified', 'evidence_ids' => [$keeps(Standing::VERIFIED_INTERNAL)]]));
        $this->assertSame(['observed_public', false, 'high'], $told(['basis' => 'observed', 'evidence_ids' => [$keeps(Standing::OBSERVED_PUBLIC)]]));
    }

    #[Test]
    public function that_nobody_speaks_against_another_is_told_only_to_whoever_hears_every_voice(): void
    {
        $agreed = $this->heard($this->opened());
        $this->law->state = LegalStanding::BLOCKED;
        $divided = $this->heard($this->opened());
        $withoutTheLaw = $this->letInto($this->userWith(array_values(array_diff([P::STRATEGY_VIEW, ...self::WRITES], [P::LEGAL_VIEW])), [$this->books['ours']->id]), $this->ownBooks);
        $sees = fn (StrategyBoardSession $session, User $reader): ?bool => $this->callAs($reader, 'GET', $this->at('board-sessions/'.$session->id))->assertOk()->json('data.do_they_disagree');

        $this->assertSame([false, true], [$sees($agreed, $this->insider), $sees($divided, $this->insider)]);
        $this->assertSame([null, null], [$sees($agreed, $withoutTheLaw), $sees($divided, $withoutTheLaw)]);
    }

    #[Test]
    public function what_the_audit_found_is_told_to_whoever_may_read_what_it_is_about(): void
    {
        $session = $this->heard($this->opened());
        $sees = fn (User $reader): array => $this->callAs($reader, 'GET', $this->at('board-sessions/'.$session->id))->assertOk()->json('data.result');
        $whole = $sees($this->owner);
        $part = $sees($this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::LEGAL_VIEW], [$this->books['ours']->id]), $this->ownBooks));

        $this->assertContains('Not known: Net profit', array_column($whole['checks'], 'text'));
        $this->assertFalse($whole['checks_withheld']);
        $this->assertSame(['Only one way was written beside leaving things as they are.'], array_column($part['checks'], 'text'));
        $this->assertTrue($part['checks_withheld']);
    }

    private function resultOf(StrategyBoardSession $session): StrategyBoardResult
    {
        $this->assertSame('heard', $session->state);
        $this->assertInstanceOf(StrategyDecisionVersion::class, StrategyDecisionVersion::query()->withoutGlobalScopes()->find($session->decision_version_id));

        return StrategyBoardResult::query()->withoutGlobalScopes()->where('session_id', $session->id)->sole();
    }
}
