<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\Definitions\StrategyWaitingTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Strategy\Board\Calibrations;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Api\V1\Strategy\Board\RequestsController;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyCalibration;
use App\Models\StrategyDecision;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use RuntimeException;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** The decision center: what waits, for whom, each thing once, and the answers it passes on. */
final class WhatWaitsForSomebodyTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    #[Test]
    public function a_request_is_one_entry_for_whoever_decides_it_and_leads_to_its_answer(): void
    {
        $this->theBoardIsReady();
        $asked = $this->asked($this->opened());
        $mine = $this->callAs($this->approver, 'GET', $this->at('inbox'))->assertOk()->assertJsonPath('meta.is_whole', true)->json();
        $its = collect($mine['data'])->where('kind', 'board.approval')->firstWhere('record_id', $asked);

        $this->assertSame(['board.approval', true], [$its['kind'], $its['is_yours']]);
        $this->assertEqualsCanonicalizing(['approve', 'refuse'], array_column($its['answers'], 'act'));
        $this->assertCount(1, array_filter($mine['data'], static fn (array $one): bool => str_contains((string) json_encode($one), 'shop in the north')), 'Each thing once.');

        // Whoever asked sees that it waits, and is offered no answer to it.
        $theirs = collect($this->callAs($this->insider, 'GET', $this->at('inbox?whose=others'))->assertOk()->json('data'))->where('kind', 'board.approval')->firstWhere('record_id', $asked);
        $this->assertSame([], array_values(array_filter($theirs['answers'], static fn (array $one): bool => $one['act'] === 'approve')));

        $approve = array_column($its['answers'], 'address', 'act')['approve'];
        $digest = $this->callAs($this->approver, 'GET', $this->at('requests/'.$asked))->assertOk()->json('data.digest');
        $this->callAs($this->approver, 'POST', $approve, ['seen_digest' => $digest])->assertOk();
        $this->assertNull(collect($this->callAs($this->approver, 'GET', $this->at('inbox?whose=all'))->json('data'))->where('kind', 'board.approval')->firstWhere('record_id', $asked));
    }

    /** Without the legal center: what a decision does not rest on is no reason to be refused, and what it rests on is one. */
    #[Test]
    public function somebody_without_the_legal_center_approves_here_what_does_not_rest_on_the_law(): void
    {
        $this->theBoardIsReady(approver: [P::STRATEGY_APPROVE], writer: array_values(array_diff(self::WRITES, [P::LEGAL_VIEW])));
        $asked = $this->asked($this->opened(['options' => [self::north(['countries' => []])]]));
        $this->callAs($this->approver, 'GET', '/api/v1/legal/approvals')->assertForbidden();
        $this->callAs($this->approver, 'GET', $this->at('requests/'.$asked))->assertOk()->assertJsonPath('data.may_answer', true);
        $this->answers($asked)->assertOk();
    }

    #[Test]
    public function an_approver_who_may_not_see_what_it_rests_on_is_told_that_it_is_there_and_cannot_say_yes(): void
    {
        $this->theBoardIsReady();
        $asked = $this->asked($this->opened());
        $blind = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_APPROVE], [$this->books['ours']->id]);
        $this->callAs($blind, 'GET', $this->at('requests/'.$asked))->assertDontSee('shop in the north');
        $digest = (string) Approval::query()->findOrFail($asked)->payload_digest;
        $this->callAs($blind, 'POST', $this->at("requests/{$asked}/approve"), ['seen_digest' => $digest])->assertForbidden();
        $this->assertSame('pending', Approval::query()->findOrFail($asked)->status);

        // Nor is a request of another company there.
        $this->callAs($this->insider, 'GET', $this->at('requests/'.$asked, $this->ownBooks))->assertNotFound();
    }

    #[Test]
    public function a_part_that_fails_is_said_and_the_others_still_tell(): void
    {
        $this->theBoardIsReady();
        $this->opened();
        $this->app->bind('breaks', static fn (): SaysWhatWaits => new class implements SaysWhatWaits
        {
            public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
            {
                throw new RuntimeException('It is broken.');
            }
        });
        $this->app->tag(['breaks'], SaysWhatWaits::class);
        $this->callAs($this->insider, 'GET', $this->at('inbox?whose=all'))->assertOk()->assertJsonPath('meta.is_whole', false)->assertJsonPath('data.0.kind', 'board.decision');
    }

    #[Test]
    public function a_part_that_tells_only_of_the_first_says_so_wherever_it_is_read(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, P::AI_USE, P::STRATEGY_USE_AI]);
        $told = static fn (int $many, PutOff $putOff = new PutOff): array => Waiting::atMost(2, array_map(static fn (int $nth): Waiting => new Waiting('rivals.suggested', 900 + $nth, Said::of('strategy_rivals.waits.suggested', ['who' => 'Invented '.$nth]), Severity::LOW, '2027-02-01', '/strategy/competitors/'.(900 + $nth), isTheirs: false), range(1, $many)), $putOff);
        $this->assertSame([false, false], array_column($told(2), 'hasMoreBehind'));
        // Put off, a thing is told besides so many, until it has become graver.
        $putOff = static fn (string $severity): PutOff => new PutOff(['rivals.suggested:901' => ['until' => '2027-03-01', 'severity' => $severity]]);
        $this->assertSame([[false, false, false], [false, true]], [array_column($told(3, $putOff(Severity::LOW)), 'hasMoreBehind'), array_column($told(3, new PutOff(['look.candidate:901' => ['until' => '2027-03-01', 'severity' => Severity::LOW]])), 'hasMoreBehind')]);
        $this->assertSame(['2027-03-01', null], [$putOff(Severity::LOW)->until('rivals.suggested', 901, Severity::LOW), $putOff(Severity::LOW)->until('rivals.suggested', 901, Severity::HIGH)]);
        $this->app->bind('goes.on', static fn (): SaysWhatWaits => new class($told) implements SaysWhatWaits
        {
            /** @param  Closure(int, PutOff): list<Waiting>  $told */
            public function __construct(private readonly Closure $told) {}

            public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
            {
                return ($this->told)(3, $putOff);
            }
        });
        $this->app->tag(['goes.on'], SaysWhatWaits::class);

        $meta = $this->callAs($this->insider, 'GET', $this->at('inbox?whose=all'))->assertOk()->json('meta');
        $this->assertSame([false, null, 'strategy_board.inbox.more'], [$meta['is_whole'], $meta['could_not_say'], $meta['more']['key']]);
        $this->assertStringContainsString('Suggested competitors', $meta['more']['text']);
        $this->assertStringContainsString('منافسون مقترحون', $meta['more']['text_ar']);
        $kinds = array_column($meta['counts']['by_kind'], null, 'kind');
        $this->assertSame([2, true, false], [$kinds['rivals.suggested']['count'], $kinds['rivals.suggested']['has_more'], $kinds['know.version']['has_more']]);

        // It is said of the list somebody asked for: none of these is theirs, and the other kinds are all there.
        $isWhole = fn (string $asked): bool => $this->callAs($this->insider, 'GET', $this->at('inbox?'.$asked))->assertOk()->json('meta.is_whole');
        $this->assertSame([true, true, true, false, false, false], array_map($isWhole, ['whose=mine', 'whose=all&kind=know.version', 'whose=all&shown=put_off', 'whose=others', 'whose=all&shown=all', 'whose=all&severity=critical']));

        $this->callAs($this->insider, 'GET', $this->at('office/today'))->assertOk()->assertJsonPath('data.waiting.count', $meta['total'])->assertJsonPath('data.waiting.has_more', true)->assertJsonPath('data.waiting.parts_that_could_not_say', 0);
        $this->assertTrue($this->asTheAssistantReads($this->insider)['there_is_more']);
    }

    /** The tower, the assistant and the inbox tell of one thing once, and of the same number of things. */
    #[Test]
    public function the_office_and_the_assistant_count_what_the_inbox_counts(): void
    {
        $this->theBoardIsReady(writer: [...self::WRITES, P::AI_USE, P::STRATEGY_USE_AI]);
        $asked = $this->asked($this->opened());
        $this->opened(['title' => 'Close the depot']);
        // A second part tells of the same request in its own way.
        $version = Approval::query()->findOrFail($asked)->subject_id;
        $this->app->bind('tells.again', static fn (): SaysWhatWaits => new class((int) $version) implements SaysWhatWaits
        {
            public function __construct(private readonly int $version) {}

            public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
            {
                return [new Waiting('board.version', $this->version, Said::of('strategy_board.asked.something', ['kind' => 'Invented']), Severity::LOW, '2027-02-01', '/strategy/decisions', isTheirs: false)];
            }
        });
        $this->app->tag(['tells.again'], SaysWhatWaits::class);

        $inbox = fn (): array => $this->callAs($this->insider, 'GET', $this->at('inbox?whose=all'))->assertOk()->json('data');
        $office = fn (): int => $this->callAs($this->insider, 'GET', $this->at('office/today'))->assertOk()->json('data.waiting.count');
        $assistant = fn (): array => $this->asTheAssistantReads($this->insider);
        $all = $inbox();
        $its = array_values(array_filter($all, static fn (array $one): bool => $one['kind'] === 'board.approval'));
        $this->assertSame([1, ['board.version']], [count($its), array_column($its[0]['also'], 'kind')], 'One entry for the request, whoever tells of it.');
        $mine = count(array_filter($all, static fn (array $one): bool => $one['is_yours']));
        $this->assertSame([count($all), [(string) count($all), (string) $mine, '0']], [$office(), $assistant()['counts']]);

        // What the reader put off is not pressed on them there either, and it is said that it is there.
        $put = collect($all)->firstWhere('kind', 'board.decision');
        $this->callAs($this->insider, 'PUT', $this->at('inbox/marks'), ['kind' => $put['kind'], 'record_id' => $put['record_id'], 'put_off_until' => '2027-03-01'])->assertOk();
        $this->assertSame([count($all) - 1, count($all) - 1, [(string) (count($all) - 1), (string) ($mine - 1), '1']], [count($inbox()), $office(), $assistant()['counts']]);
    }

    /** @return array{counts: list<string>, there_is_more: bool} */
    private function asTheAssistantReads(User $reader): array
    {
        $told = $this->unattended($this->ours, static fn (): array => app(StrategyWaitingTool::class)->run([], new ToolContext($reader, app(CompanyContext::class), 'en'))->payload());

        return ['counts' => array_column($told['findings'], 'count'), 'there_is_more' => $told['there_is_more']];
    }

    #[Test]
    public function what_was_put_off_comes_back_on_its_day_or_once_it_is_graver_and_only_for_whoever_put_it_off(): void
    {
        $this->theBoardIsReady();
        $decision = $this->opened(['severity' => 'medium']);
        $mark = ['kind' => 'board.decision', 'record_id' => $decision->id, 'put_off_until' => '2027-02-12', 'note' => 'After the fair'];
        $shown = fn (): int => count($this->callAs($this->insider, 'GET', $this->at('inbox?whose=all&kind=board.decision'))->assertOk()->json('data'));
        $this->assertSame(1, $shown());
        $this->callAs($this->insider, 'PUT', $this->at('inbox/marks'), [...$mark, 'put_off_until' => '2027-02-10'])->assertUnprocessable()->assertJsonPath('problems', ['the_day_has_gone']);
        $this->callAs($this->insider, 'PUT', $this->at('inbox/marks'), $mark)->assertOk();
        $this->assertSame(0, $shown());

        $this->callAs($this->insider, 'PATCH', $this->at('decisions/'.$decision->id), ['severity' => 'critical'])->assertOk();
        $this->assertSame(1, $shown());
        $this->callAs($this->insider, 'PATCH', $this->at('decisions/'.$decision->id), ['severity' => 'medium'])->assertOk();
        $this->assertSame(0, $shown());
        $this->travelTo('2027-02-12 09:00:00');
        $this->assertSame(1, $shown());
        $this->callAs($this->insider, 'PUT', $this->at('inbox/marks'), [...$mark, 'record_id' => 999999, 'put_off_until' => '2027-03-01'])->assertUnprocessable()->assertJsonPath('problems', ['it_does_not_wait']);

        // With its holder gone it waits for whoever prepares decisions, and what one person put off is not put off for them.
        $this->callAs($this->insider, 'PUT', $this->at('inbox/marks'), [...$mark, 'put_off_until' => '2027-03-01'])->assertOk();
        $this->callAs($this->approver, 'GET', $this->at('inbox?whose=others&kind=board.decision'))->assertJsonCount(0, 'data');
        $this->insider->update(['is_active' => false]);
        $this->callAs($this->approver, 'GET', $this->at('inbox?whose=others&kind=board.decision'))->assertJsonCount(1, 'data');
    }

    /** The same thing brought twice is one question, and so is one somebody makes of what waits. */
    #[Test]
    public function what_another_part_brings_is_one_question_and_is_heard_before_anybody_wrote_a_word(): void
    {
        $this->theBoardIsReady();
        $brings = fn (): int => $this->unattended($this->ours, fn (): int => app(TheBoard::class)->propose($this->known(), new Proposal('market_shift', Said::of('strategy_board.asked.something', ['kind' => 'Invented']), Severity::HIGH, 'invented:7', '/strategy', options: [self::north()])));
        $id = $brings();
        $this->assertSame($id, $brings());
        $this->follow();
        $decision = $this->decision($id);
        $this->assertSame('under_review', $decision->state);
        $this->assertSame('opportunity', $decision->sessions()->withoutGlobalScopes()->sole()->because);
        $this->callAs($this->insider, 'GET', $this->at('decisions/'.$id))->assertOk()->assertJsonPath('data.version.version', 1);
        $this->assertSame(1, StrategyDecision::query()->withoutGlobalScopes()->count());
    }

    /** Five marks and half of them "wrong" suggest it, somebody decides it, and a mark that is taken back counts no more. */
    #[Test]
    public function marks_make_recommendations_less_sure_only_after_a_yes_and_only_while_they_stand(): void
    {
        $this->theBoardIsReady(approver: [P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER]);
        $session = $this->heard($this->opened());
        $people = array_map(fn (): User => $this->userWith([P::STRATEGY_VIEW, ...self::WRITES], [$this->books['ours']->id]), range(1, 5));

        foreach ($people as $at => $one) {
            $this->callAs($one, 'PUT', $this->at("board-sessions/{$session->id}/mark"), ['mark' => $at < 3 ? 'wrong' : 'useful', 'because' => 'Seen before'])->assertOk();
        }

        $sure = fn (): bool => $this->unattended($this->ours, fn (): bool => app(Calibrations::class)->isLessSure((int) $this->ours->id, 'investment'));
        $its = StrategyCalibration::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['suggested', false], [$its->state, $sure()]);
        $this->callAs($this->approver, 'PUT', $this->at('calibrations/'.$its->id), ['is_taken' => true, 'note' => 'They are right'])->assertOk();
        $this->assertTrue($sure());

        // Four marks are too few, whichever way they point, and those of somebody who is gone do not count.
        $people[1]->update(['is_active' => false]);
        $this->assertFalse($sure());
        $people[1]->update(['is_active' => true]);
        $this->assertTrue($sure());
        $this->callAs($people[0], 'DELETE', $this->at("board-sessions/{$session->id}/mark"))->assertSuccessful();
        $this->assertSame(['ended', false], [$its->refresh()->state, $sure()]);

        // Said again, it is suggested again, and somebody has to say yes again.
        $this->callAs($people[0], 'PUT', $this->at("board-sessions/{$session->id}/mark"), ['mark' => 'wrong', 'because' => 'After all'])->assertOk();
        $this->assertFalse($sure());
    }

    #[Test]
    public function the_center_tells_of_decisions_on_its_other_surfaces_and_in_what_it_answers_for(): void
    {
        $this->theBoardIsReady();
        $this->opened();
        $told = $this->callAs($this->insider, 'GET', $this->at('accountability'))->assertOk()->json('data');
        $this->assertNull($told['could_not_say']);
        $this->assertSame([0, 0, 0], array_column($told['decisions']['counts'], 'count'));
        $this->assertSame([0, 0, 0, 0], array_column($told['decisions']['carried_out'], 'count'));
        $this->callAs($this->insider, 'GET', $this->at('board-material'))->assertOk()->assertJsonPath('data.goals.0.key', 'goal:1');
        $this->callAs($this->insider, 'GET', $this->at('decisions?state=live'))->assertOk()->assertJsonCount(1, 'data');
        $this->callAs($this->insider, 'GET', $this->at('decisions/people'))->assertOk();
    }

    /** One of each is not many: what stands beside a row is read for all of them at once, or not at all. */
    #[Test]
    public function many_meetings_and_many_decisions_that_are_done_are_told_with_whose_they_are(): void
    {
        $this->theBoardIsReady();
        foreach ([1, 2] as $_) {
            $this->act($this->heard($this->opened())->decision, 'defer', ['until' => now()->addWeek()->toDateString(), 'note' => 'After the summer'])->assertOk();
            $this->act($closed = $this->opened(), 'close', ['note' => 'It is not needed any more'])->assertOk();
            StrategyDecision::query()->withoutGlobalScopes()->whereKey($closed->id)->update(['began_on' => now()->subWeek()]);
        }

        $this->assertCount(2, $met = $this->callAs($this->insider, 'GET', $this->at('board-sessions'))->assertOk()->json('data'));
        $this->assertSame([$this->insider->name], array_values(array_unique(array_column(array_column($met, 'called_by'), 'name'))));
        $this->callAs($this->insider, 'GET', $this->at('accountability'))->assertOk()->assertJsonCount(2, 'data.decisions.not_measured_yet');
    }

    /** Every kind that has an answer here has the address of it, with the parameter it takes. */
    #[Test]
    public function every_answer_the_list_offers_is_an_address_that_is_there(): void
    {
        foreach ((new ReflectionClass(BoardAnswer::class))->getConstant('ANSWERS') as $kind => $answers) {
            foreach ($answers as $act => [$name, $parameter, $method]) {
                $route = Route::getRoutes()->getByName('api.v1.strategy.companies.'.$name);
                $this->assertNotNull($route, "{$kind} {$act}");
                $this->assertContains($method, $route->methods(), $name);
                $this->assertContains($parameter, $route->parameterNames(), $name);
            }
        }
    }

    /** A kind nobody named here would be counted as something else, and could not be told apart. */
    #[Test]
    public function every_kind_that_waits_has_its_name_in_both_languages(): void
    {
        $kinds = array_keys((new ReflectionClass(BoardAnswer::class))->getConstant('ANSWERS') + (new ReflectionClass(Inbox::class))->getConstant('TAKES'));

        foreach (File::allFiles(app_path('Domain/Strategy')) as $file) {
            preg_match_all("/new Waiting\\(\\s*'([a-z]+\\.[a-z_]+)'/", $file->getContents(), $found);
            array_push($kinds, ...$found[1]);
        }

        $this->assertContains('group.capital_option', $kinds);

        // A refusal is told in the words of the piece the request belongs to.
        foreach ((new ReflectionClass(RequestsController::class))->getConstant('WORDS') as $operation => $words) {
            $this->assertTrue(Lang::has($words.'.not_saved', 'en', false), $operation);
        }

        foreach (['en', 'ar'] as $language) {
            $this->assertSame([], array_values(array_filter(array_unique($kinds), static fn (string $kind): bool => ! Lang::has('strategy_board.inbox.kinds.'.str_replace('.', '_', $kind), $language, false))), $language);
        }
    }

    #[Test]
    public function a_question_whose_holder_may_not_open_it_any_more_waits_for_whoever_prepares(): void
    {
        $this->theBoardIsReady();
        $holder = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::WRITES], [$this->books['ours']->id]), $this->ownBooks);
        $decision = $this->opened(['holder_id' => $holder->id, 'severity' => 'critical']);
        $waits = fn (): bool => collect($this->callAs($this->approver, 'GET', $this->at('inbox?whose=all'))->assertOk()->json('data'))->contains(static fn (array $one): bool => $one['kind'] === 'board.decision' && $one['record_id'] === (int) $decision->id);
        $listed = fn (): array => array_column($this->callAs($this->approver, 'GET', $this->at('decisions?whose=nobody'))->assertOk()->json('data'), 'id');

        $this->assertSame([false, []], [$waits(), $listed()]);
        $holder->companies()->detach($this->books['ours']->id);
        $this->assertSame([true, [(int) $decision->id]], [$waits(), $listed()]);
    }
}
