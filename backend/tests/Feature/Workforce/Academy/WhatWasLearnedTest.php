<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Models\ReportExport;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyOutcome;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RemembersInAnOffice;
use Tests\TestCase;

/**
 * What an office learns, by whom it is written and to whom it is told: a lesson, a correction and a paper are as closed
 * as what they came of, hold as long as somebody agreed, and are agreed to by somebody who did not write them.
 */
final class WhatWasLearnedTest extends TestCase
{
    use RefreshDatabase;
    use RemembersInAnOffice;

    private const LESSON = ['title' => 'Soap before the feast', 'language' => 'en', 'recommended' => 'Order twice the soap'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheMemory([P::WORKFORCE_TRAIN, P::WORKFORCE_STAFF, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]);
    }

    #[Test]
    public function a_lesson_about_a_decision_of_the_board_is_written_by_whom_the_board_is_open_to(): void
    {
        $decision = $this->decided();
        $outside = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_KNOWLEDGE], [$this->books['ours']->id]);

        $this->asks($outside, 'POST', 'academy/lessons', self::LESSON + ['decision_id' => $decision])->assertUnprocessable()->assertJsonPath('problems', ['decision_not_here'])->assertDontSee('Because the rent is low');
        // A number that belongs to nothing is answered in the same words.
        $this->asks($outside, 'POST', 'academy/lessons', self::LESSON + ['decision_id' => $decision + 999])->assertJsonPath('problems', ['decision_not_here']);
        $own = $this->asks($outside, 'POST', 'academy/lessons', self::LESSON)->assertCreated()->json('data');
        $this->asks($outside, 'PUT', 'academy/lessons/'.$own['id'], self::LESSON + ['decision_id' => $decision, 'lock_version' => $own['lock_version']])->assertUnprocessable()->assertJsonPath('problems', ['decision_not_here']);

        // 4,321 came where 5,000 was expected: 679 less.
        $one = $this->asks($this->insider, 'POST', 'academy/lessons', self::LESSON + ['decision_id' => $decision])->assertCreated()->assertJsonPath('data.decided', 'Because the rent is low')->json('data');
        $this->assertSame([-679.0, 'KWD'], [(float) $one['difference']['value'], $one['difference']['unit']]);
        $this->asks($outside, 'GET', 'academy/lessons/'.$one['id'])->assertNotFound();
        $this->asks($outside, 'GET', 'academy')->assertJsonPath('meta.counts.lessons_open', 1);
    }

    #[Test]
    public function whoever_wrote_any_words_of_a_lesson_does_not_adopt_it(): void
    {
        [$first, $second, $third] = [$this->insider, $this->colleague(), $this->colleague()];

        // The second wrote what would be better, which is what is remembered.
        $lesson = $this->proposed($first, $second, $first, 'Order a week earlier');
        $this->answers($second, $lesson, 422);
        $this->answers($first, $lesson, 422);
        $this->assertSame([], $this->told($this->me($first), 'soap feast'));
        $this->answers($third, $lesson, 200);
        $this->assertSame(['Order a week earlier'], $this->told($this->me($first), 'soap feast'));

        // The first wrote it, the second changed a letter afterwards: both have written in it.
        $one = $this->asks($first, 'POST', 'academy/lessons', ['title' => 'Candles in winter'] + self::LESSON)->json('data');
        $one = $this->asks($second, 'PUT', 'academy/lessons/'.$one['id'], ['title' => 'Candles in the winter', 'lock_version' => $one['lock_version']] + self::LESSON)->assertOk()->json('data');
        $lesson = $this->proposed($second, $second, $second, 'Buy them in May', $one);
        $this->answers($first, $lesson, 422);
        $this->answers($third, $lesson, 200);
    }

    #[Test]
    public function what_an_office_taught_goes_into_no_file_and_to_nobody_who_could_train_with_it(): void
    {
        Http::fake();
        Http::preventStrayRequests();
        Mail::fake();
        $layla = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $layla);
        $this->delivered($order);
        $second = $this->colleague();
        $said = $this->asks($this->insider, 'POST', "orders/{$order->id}/feedback", ['verdict' => 'wrong', 'reason' => 'The returns are missing', 'right_answer' => 'Margins are told after returns.'])->assertCreated()->json('data');
        $this->asks($this->insider, 'POST', "academy/feedback/{$said['id']}/review", ['accepts' => true, 'becomes' => 'correction', 'lock_version' => $said['lock_version']])->assertOk();
        $this->answers($second, $this->proposed($this->insider, $this->insider, $this->insider, 'Order a week earlier'), 200);
        $this->paper('Shelves are counted from the left.', ['deployment_id' => $layla->id], '2026-07-06');
        $this->artisan('premier:workforce-knowledge')->assertSuccessful();
        $this->assertGreaterThan(1, $this->pastTheDoors(static fn (): int => WorkforceKnowledge::query()->count()), 'Nothing was learned, so this shows nothing.');
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
        $this->assertSame(0, ReportExport::query()->withoutGlobalScopes()->count());

        // And there is no address that would hand it out as a file.
        $asked = 0;

        foreach (Route::getRoutes() as $route) {
            if (preg_match('~workforce/.*(?:academy|feedback|lessons|knowledge|preferences)~', $route->uri()) === 1) {
                $asked++;
                $this->assertSame([], preg_grep('/guardrail:export|throttle:exports/', $route->gatherMiddleware()), $route->uri());
            }
        }

        $this->assertGreaterThan(30, $asked);
    }

    #[Test]
    public function a_lesson_that_was_ended_is_told_to_nobody(): void
    {
        [$first, $second] = [$this->insider, $this->colleague()];
        $lesson = $this->proposed($first, $first, $first, 'Order a week earlier');
        $this->answers($second, $lesson, 200);
        $at = 'academy/lessons/'.$lesson['id'];
        $now = $this->asks($first, 'GET', $at)->assertJsonPath('data.state.key', 'adopted')->json('data');
        $this->assertSame(['Order a week earlier'], $this->told($this->me($first), 'soap feast'));

        $this->asks($first, 'POST', "{$at}/act", ['act' => 'end', 'note' => 'It was wrong', 'lock_version' => $now['lock_version']])->assertOk()->assertJsonPath('data.state.key', 'ended');
        $this->assertSame([], $this->told($this->me($first), 'soap feast'));
        $this->assertSame(WorkforceKnowledge::EXPIRED, $this->item($now['knowledge_id'])->state);

        // Whatever is still kept of it, what no longer holds is asked of the lesson itself.
        $this->pastTheDoors(static fn (): int => WorkforceKnowledge::query()->whereKey($now['knowledge_id'])->update(['state' => WorkforceKnowledge::APPROVED]));
        $this->assertSame([], $this->told($this->me($first), 'soap feast'));
    }

    #[Test]
    public function a_lesson_is_as_closed_as_the_work_it_came_of(): void
    {
        $layla = $this->employ($this->oursOffice);
        $noLaw = $this->colleague([P::WORKFORCE_TRAIN]);
        $order = $this->order($this->oursOffice, $layla, ['needs' => [P::LEGAL_VIEW]]);
        $one = $this->asks($this->insider, 'POST', 'academy/lessons', ['order_id' => $order->id] + self::LESSON)->assertCreated()->json('data');

        $this->asks($noLaw, 'GET', 'academy/lessons/'.$one['id'])->assertNotFound();
        $this->asks($noLaw, 'GET', 'academy/lessons')->assertJsonPath('meta.total', 0);
        $this->asks($noLaw, 'POST', 'academy/lessons', ['order_id' => $order->id] + self::LESSON)->assertUnprocessable()->assertJsonPath('problems', ['work_not_here']);

        // Said of a result that asks for nothing itself, a remark asks for what the work does.
        $this->delivered($order);
        $this->asks($this->insider, 'POST', "orders/{$order->id}/feedback", ['verdict' => 'wrong', 'reason' => 'R', 'right_answer' => 'The suit ends in May'])->assertCreated();
        $this->asks($noLaw, 'GET', 'academy/feedback')->assertJsonPath('meta.total', 0);

        // Work about a record is closed to whom the record is, though the work names no permission.
        $about = $this->aboutARecordOfTheLaw($layla);
        $one = $this->asks($this->insider, 'POST', 'academy/lessons', ['order_id' => $about->id, 'title' => 'Asking twice'] + self::LESSON)->assertCreated()->json('data');
        $this->asks($noLaw, 'POST', 'academy/lessons', ['order_id' => $about->id] + self::LESSON)->assertUnprocessable()->assertJsonPath('problems', ['work_not_here']);
        $this->asks($noLaw, 'GET', 'academy/lessons/'.$one['id'])->assertNotFound();
        $this->asks($noLaw, 'POST', "academy/lessons/{$one['id']}/act", ['act' => 'end', 'note' => 'x', 'lock_version' => $one['lock_version']])->assertNotFound();
        $this->asks($noLaw, 'GET', 'academy/lessons')->assertJsonPath('meta.total', 0);
        $this->asks($noLaw, 'GET', 'academy')->assertJsonPath('meta.counts.lessons_open', 0);

        $lesson = $this->proposed($this->insider, $this->insider, $this->insider, 'Ask the lawyer first', $one);
        $asked = $this->asks($this->insider, 'GET', 'approvals/'.$lesson['approval_id'])->json('data');
        $this->asks($noLaw, 'GET', 'approvals/'.$lesson['approval_id'])->assertDontSee('Ask the lawyer first')->assertDontSee('Asking twice');
        $this->assertNotSame(200, $this->asks($noLaw, 'POST', "approvals/{$lesson['approval_id']}/approve", ['digest' => $asked['digest']])->status());
        $this->answers($this->colleague([P::LEGAL_VIEW]), $lesson, 200);
        $this->assertSame(['Ask the lawyer first'], $this->told($this->me($this->insider), 'asking twice'));
        $this->assertSame([], $this->told($this->me($noLaw), 'asking twice'));
    }

    #[Test]
    public function a_correction_tells_nobody_of_a_record_that_is_closed_to_them(): void
    {
        $layla = $this->employ($this->oursOffice);
        $noLaw = $this->colleague([P::WORKFORCE_TRAIN]);
        $order = $this->aboutARecordOfTheLaw($layla);
        $this->delivered($order);
        $said = $this->asks($this->insider, 'POST', "orders/{$order->id}/feedback", ['verdict' => 'wrong', 'reason' => 'R', 'right_answer' => 'The price is told before tax'])->assertCreated()->json('data');
        $kept = $this->asks($this->insider, 'POST', "academy/feedback/{$said['id']}/review", ['accepts' => true, 'becomes' => 'correction', 'lock_version' => $said['lock_version']])->assertOk()->json('data.knowledge_id');

        $this->assertSame('A result', $this->item($kept)->about);
        $this->asks($noLaw, 'GET', "knowledge/{$kept}")->assertDontSee('Buy out partner Nasser')->assertDontSee('before tax');
        $this->assertSame([], $this->told($this->through($layla, $noLaw), 'price tax'));
        $this->assertSame(['The price is told before tax'], $this->told($this->through($layla, $this->insider), 'price tax'));
    }

    #[Test]
    public function the_same_remark_is_kept_once_and_counted_for_whom_it_is_told(): void
    {
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice));
        $this->delivered($order);
        $says = fn (User $who, array $what): int => $this->asks($who, 'POST', "orders/{$order->id}/feedback", $what)->assertCreated()->json('data.id');
        $wrong = ['verdict' => 'wrong', 'reason' => 'The returns are missing'];

        $first = $says($this->insider, $wrong);
        $this->assertSame($first, $says($this->insider, $wrong));
        $this->assertNotSame($first, $says($this->insider, ['reason' => 'The rent is missing'] + $wrong));
        $this->assertNotSame($first, $says($this->member, $wrong));
        // Three are open. Whoever does not teach made one of them, and is told of that one.
        $this->asks($this->insider, 'GET', 'academy')->assertOk()->assertJsonPath('meta.counts.feedback_open', 3);
        $this->asks($this->member, 'GET', 'academy')->assertJsonPath('meta.counts.feedback_open', 1);

        $this->asks($this->insider, 'POST', "academy/feedback/{$first}/review", ['accepts' => false, 'lock_version' => 1])->assertOk();
        $this->assertNotSame($first, $says($this->insider, $wrong));
    }

    #[Test]
    public function a_figure_of_a_lesson_names_its_currency_and_was_seen_by_today(): void
    {
        $says = static fn (string $unit, string $day): array => ['measure' => 'Net sales', 'unit' => $unit, 'forecast' => '1200', 'observed' => '900', 'observed_on' => $day] + self::LESSON;

        $this->asks($this->insider, 'POST', 'academy/lessons', $says('money', '2026-07-05'))->assertUnprocessable()->assertJsonPath('problems', ['name_the_currency']);
        $this->asks($this->insider, 'POST', 'academy/lessons', $says('KWD', '2026-07-07'))->assertUnprocessable()->assertJsonPath('problems', ['this_day_is_to_come']);
        $this->asks($this->insider, 'POST', 'academy/lessons', $says('pieces', '2026-07-05'))->assertCreated();
        // At ten in the evening of the sixth in UTC it is the seventh in Kuwait.
        $this->travelTo('2026-07-06 22:00:00');
        $this->asks($this->insider, 'POST', 'academy/lessons', $says('KWD', '2026-07-07'))->assertCreated();
    }

    #[Test]
    public function a_paper_is_taught_until_the_next_one_begins_and_is_replaced_once(): void
    {
        [$left, $right, $top] = ['Shelves are counted from the left.', 'Shelves are counted from the right.', 'Shelves are counted from the top.'];
        $told = fn (): array => $this->told($this->me($this->insider), 'shelves');
        $one = $this->paper($left, [], '2026-07-01', 'Left to right it is.');
        $this->assertCount(2, $told());
        $next = $this->paper($right, ['replaces' => $one['id']]);
        $other = $this->paper($top, ['replaces' => $one['id']]);
        $next = $this->approved($next, '2026-10-01')->assertOk()->assertJsonPath('data.standing.key', 'coming')->json('data');
        $this->approved($other, '2026-07-06')->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_replace']);
        $this->asks($this->insider, 'POST', 'academy/materials', ['kind' => 'procedure', 'title' => 'Counting shelves', 'language' => 'en', 'text' => $top, 'replaces' => $one['id']])->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_replace']);

        // The day before October is the thirtieth of September.
        $this->asks($this->insider, 'GET', 'academy/materials/'.$one['id'])->assertJsonPath('data.standing.key', 'approved')->assertJsonPath('data.until', '2026-09-30');
        $this->assertContains($left, $told());
        $this->travelTo('2026-10-01 08:00:00');
        $this->assertSame([$right], $told());

        // One that is ended before its day leaves the one in use as it was.
        $last = $this->approved($this->paper($top, ['replaces' => $next['id']]), '2026-12-01')->assertOk()->json('data');
        $this->asks($this->insider, 'GET', 'academy/materials/'.$next['id'])->assertJsonPath('data.until', '2026-11-30');
        $this->asks($this->insider, 'POST', "academy/materials/{$last['id']}/act", ['act' => 'end', 'why' => 'Not yet', 'confirm' => true, 'lock_version' => $last['lock_version']])->assertOk();
        $this->asks($this->insider, 'GET', 'academy/materials/'.$next['id'])->assertJsonPath('data.until', null);
        $this->travelTo('2026-12-02 08:00:00');
        $this->assertSame([$right], $told());

        // One that would have begun later gives way to the one that begins before it, and the paper in use ends for that.
        $later = $this->approved($this->paper($top, ['replaces' => $next['id']]), '2027-03-01')->assertOk()->json('data');
        $this->approved($this->paper($left, ['replaces' => $later['id']]), '2027-02-01')->assertOk();
        $this->asks($this->insider, 'GET', 'academy/materials/'.$later['id'])->assertJsonPath('data.state.key', 'ended');
        $this->asks($this->insider, 'GET', 'academy/materials/'.$next['id'])->assertJsonPath('data.until', '2027-01-31');
        $this->travelTo('2027-03-02 08:00:00');
        $this->assertSame([$left], $told());
    }

    #[Test]
    public function an_exercise_and_a_curriculum_are_replaced_once(): void
    {
        $exercise = ['kind' => 'arithmetic', 'skill' => 'commerce', 'title' => 'Net sales', 'input' => ['from' => '@last.from', 'to' => '@last.to'], 'expects' => [['at' => 'figure.revenue', 'is' => '999.000 KWD']], 'reckoning' => 'Invented.'];
        $curriculum = ['title_en' => 'Soap', 'knows' => [['en' => 'What soap is']], 'materials' => [], 'exercises' => [], 'comes_first' => []];

        foreach (['exercises' => $exercise, 'curricula' => $curriculum] as $where => $says) {
            $approve = fn (array $one, ?User $by = null): TestResponse => $this->asks($by ?? $this->owner, 'POST', "academy/{$where}/{$one['id']}/act", ['act' => 'approve', 'confirm' => true, 'lock_version' => $one['lock_version']]);
            $made = fn (array $more = []): array => $this->asks($this->insider, 'POST', "academy/{$where}", $more + $says)->assertCreated()->json('data');
            $approve($one = $made(), $this->insider)->assertUnprocessable()->assertJsonPath('problems', ['somebody_else_approves_it']);
            $approve($one)->assertOk();
            [$next, $other] = [$made(['replaces' => $one['id']]), $made(['replaces' => $one['id']])];
            $approve($next)->assertOk();
            $approve($other)->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_replace']);
        }
    }

    #[Test]
    public function a_paper_closed_to_whoever_writes_a_curriculum_is_counted_and_stays_in_it(): void
    {
        $paper = fn (string $title): int => (int) $this->asks($this->insider, 'POST', 'academy/materials', ['kind' => 'standard', 'title' => $title, 'language' => 'en', 'text' => 'Count twice.'])->assertCreated()->json('data.id');
        [$open, $kept] = [$paper('Counting'), $paper('What is owed')];
        $says = fn (array $papers, array $more = []): array => ['title_en' => 'Season', 'title_ar' => null, 'knows' => [], 'materials' => $papers, 'exercises' => [], 'comes_first' => [], ...$more];
        $one = $this->asks($this->owner, 'POST', 'academy/curricula', $says([$open, $kept]))->assertCreated()->assertJsonPath('data.papers_closed_to_you', 0)->json('data.id');
        $this->pastTheDoors(static fn (): int => WorkforceMaterial::query()->whateverItNeeds()->whereKey($kept)->update(['needs' => json_encode([P::WORKFORCE_ADMINISTER])]));
        $ids = fn (User $who, int $of): array => array_column($this->asks($who, 'GET', "academy/curricula/{$of}")->assertOk()->json('data.materials'), 'id');

        $seen = $this->asks($this->insider, 'GET', "academy/curricula/{$one}")->assertOk()->assertJsonPath('data.papers_closed_to_you', 1)->assertJsonMissing(['title' => 'What is owed'])->json('data');
        $this->assertSame([$open], array_column($seen['materials'], 'id'));

        // Whoever may not open it takes out what they see, and leaves the other where it is.
        $this->asks($this->insider, 'PUT', "academy/curricula/{$one}", $says([], ['title_en' => 'Season 2', 'lock_version' => $seen['lock_version']]))->assertOk();
        $this->assertSame([$kept], $ids($this->owner, $one));

        // So does a newer version of one in use. Whoever may open it takes it out.
        $this->pastTheDoors(static fn (): int => WorkforceCurriculum::query()->whereKey($one)->update(['state' => WorkforceCurriculum::APPROVED]));
        $newer = $this->asks($this->insider, 'POST', 'academy/curricula', $says([$open], ['replaces' => $one]))->assertCreated()->assertJsonPath('data.papers_closed_to_you', 1)->json('data');
        $this->assertSame([$open, $kept], $ids($this->owner, $newer['id']));
        $this->asks($this->owner, 'PUT', "academy/curricula/{$newer['id']}", $says([$open], ['lock_version' => $newer['lock_version']]))->assertOk();
        $this->assertSame([$open], $ids($this->owner, $newer['id']));
    }

    /** @param  list<string>  $more */
    private function colleague(array $more = []): User
    {
        return $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_KNOWLEDGE, P::STRATEGY_VIEW, ...$more], [$this->books['ours']->id]);
    }

    /**
     * @param  array<string, mixed>|null  $one  a lesson that is there already
     * @return array<string, mixed> one that waits for somebody to adopt it
     */
    private function proposed(User $writer, User $reviewer, User $asker, string $better, ?array $one = null): array
    {
        $one ??= $this->asks($writer, 'POST', 'academy/lessons', self::LESSON)->assertCreated()->json('data');
        $at = "academy/lessons/{$one['id']}/act";
        $one = $this->asks($reviewer, 'POST', $at, ['act' => 'review', 'cause' => 'unclear', 'better' => $better, 'lock_version' => $one['lock_version']])->assertOk()->json('data');

        return $this->asks($asker, 'POST', $at, ['act' => 'propose', 'lock_version' => $one['lock_version']])->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $lesson */
    private function answers(User $who, array $lesson, int $status): void
    {
        $digest = $this->asks($who, 'GET', 'approvals/'.$lesson['approval_id'])->json('data.digest');
        $this->asks($who, 'POST', "approvals/{$lesson['approval_id']}/approve", ['digest' => $digest])->assertStatus($status);
    }

    /** @return int a decision with its reason, and an outcome of 4,321 where 5,000 was expected */
    private function decided(): int
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function (): int {
            $its = ['legal_entity_id' => $this->ours->id];
            $of = $its + ['decision_id' => $id = (int) StrategyDecision::query()->create($its + ['kind' => 'other', 'question' => 'A second shop?', 'language' => 'en', 'state' => 'outcome_measured', 'asked_by' => $this->owner->id])->id];
            $version = StrategyDecisionVersion::query()->create($of + ['version' => 1, 'question' => 'A second shop?', 'options' => [], 'writers' => [$this->owner->id], 'decided_at' => now(), 'because' => 'Because the rent is low']);
            $measure = ['metric' => 'own', 'name' => 'Sales of the shop', 'unit' => 'KWD', 'expected' => '5000', 'currency' => 'KWD', 'higher_is_better' => true, 'tolerance' => '0', 'from' => '2026-05-01', 'to' => '2026-05-31', 'before' => null, 'needs' => []];
            StrategyOutcome::query()->create($of + ['decision_version_id' => $version->id, 'measure' => $measure, 'days_from' => '2026-05-01', 'days_to' => '2026-05-31', 'after' => ['value' => '4321', 'metric' => null, 'waits' => null, 'from' => '2026-05-01', 'to' => '2026-05-31'], 'expected' => '5000', 'variance' => '-679', 'outcome' => 'worse']);

            return $id;
        });
    }

    /** Work about a decision that asks its reader for the right to the law, and whose title says what it is about. */
    private function aboutARecordOfTheLaw(WorkforceDeployment $employee): WorkforceOrder
    {
        $order = $this->order($this->oursOffice, $employee);
        $decision = app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn (): int => (int) StrategyDecision::query()->create(['legal_entity_id' => $this->ours->id, 'kind' => 'other', 'question' => 'Q', 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->owner->id, 'needs' => [P::LEGAL_VIEW]])->id);
        $this->pastTheDoors(static fn (): int => Task::query()->withoutGlobalScopes()->whereKey($order->task_id)->update(['kind' => Task::GENERAL, 'title' => 'Buy out partner Nasser', 'subject_type' => (new StrategyDecision)->getMorphClass(), 'subject_id' => $decision]));

        return $order;
    }

    private function delivered(WorkforceOrder $order): WorkforceDeliverable
    {
        return $this->pastTheDoors(static fn (): WorkforceDeliverable => WorkforceDeliverable::query()->create([
            'office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'content' => ['answer' => ['en' => 'x', 'ar' => 'x']], 'digest' => hash('sha256', 'i'), 'plan_version' => 1,
            'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'needs' => [],
        ])->refresh());
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed> a paper that somebody read, and approved where a day is said
     */
    private function paper(string $text, array $with, ?string $from = null, ?string $short = null): array
    {
        $made = $this->asks($this->insider, 'POST', 'academy/materials', $with + ['kind' => 'procedure', 'title' => 'Counting shelves', 'language' => 'en', 'text' => $text])->assertCreated()->json('data');
        $read = $this->asks($this->insider, 'POST', "academy/materials/{$made['id']}/act", ['act' => 'read', 'lock_version' => $made['lock_version']])->assertOk()->json('data');

        return $from === null ? $read : $this->approved($read, $from, $short)->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $read */
    private function approved(array $read, string $from, ?string $short = null): TestResponse
    {
        return $this->asks($this->owner, 'POST', "academy/materials/{$read['id']}/act", ['act' => 'approve', 'from' => $from, 'in_short' => $short, 'confirm' => true, 'lock_version' => $read['lock_version']]);
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
