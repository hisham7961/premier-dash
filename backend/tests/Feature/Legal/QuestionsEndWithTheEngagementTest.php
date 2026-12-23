<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * A question put to an adviser lasts as long as the engagement it was put under.
 *
 * The next engagement takes it over where it opens the record, and otherwise nobody can answer it any
 * longer and it says why. What the business holds as an adviser's word was given by somebody who could
 * read what it is about.
 */
final class QuestionsEndWithTheEngagementTest extends TestCase
{
    use EngagesAnAdviser;
    use PreparesFilings;
    use RefreshDatabase;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->entity->forceFill(['country_code' => 'ZZ'])->save();
        $this->adviser = $this->adviserFromOutside('external_lawyer', 'Reed Lawyer');
        $this->licensed($this->adviser, 'law');
        $this->vouchedFor($this->adviser);
        $this->engagement = $this->engage($this->adviser, $this->entity, [
            'discipline' => 'law', 'areas' => ['rules', 'obligations'], 'granted_by' => $this->owner->id, 'expires_at' => now()->addDays(3),
        ]);
    }

    #[Test]
    public function what_was_asked_under_an_engagement_that_ran_out_is_answered_under_no_other(): void
    {
        [$rule, $duty] = [$this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id), $this->asksAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id)];

        // Two weeks later the same person is engaged again, in another field and for the papers alone.
        $this->travel(17)->days();
        $this->engage($this->adviser, $this->entity, ['discipline' => 'tax', 'areas' => ['documents'], 'starts_at' => now()->subMinute(), 'granted_by' => $this->owner->id]);

        foreach ([$rule, $duty] as $review) {
            $page = $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$review))->assertOk();
            self::assertSame([false, ['asked_under_an_ended_engagement']], [$page->json('data.may_answer'), $page->json('data.cannot_answer.*.key')]);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $page->json('data.cannot_answer.0.text_ar'));

            foreach (['reviewed', 'queried'] as $verdict) {
                $this->says($review, $verdict)->assertUnprocessable()->assertJsonPath('problems', ['asked_under_an_ended_engagement']);
            }
        }

        $this->signs($rule)->assertUnprocessable()->assertJsonPath('problems', ['asked_under_an_ended_engagement']);
        self::assertSame([LegalAdviceReview::OPEN, Approval::PENDING], [$this->kept($rule)->state, $this->approvalOf($rule)->status]);
    }

    /** An engagement put in the place of another is the same work going on, as far as it reaches. */
    #[Test]
    public function the_next_engagement_takes_over_what_it_opens_and_the_rest_is_taken_back(): void
    {
        [$rule, $duty] = [$this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id), $this->asksAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id)];
        $aboutADuty = $this->requests('The receipt of the first quarter', 'obligation', (int) $this->duty->id);
        $aboutNothing = $this->requests('The name of the auditor');
        $aboutARule = $this->requests('The text it was taken from', 'rule_version', (int) $this->aRule()->id);

        $new = $this->engagedAnew(['areas' => ['obligations']]);

        self::assertSame([LegalAdviceReview::OPEN, $new], [$this->kept($duty)->state, (int) $this->kept($duty)->engagement_id]);
        self::assertSame([[LegalAdviceRequest::OPEN, $new], [LegalAdviceRequest::OPEN, $new]], array_map(
            fn (int $id): array => [$this->request($id)->state, (int) $this->request($id)->engagement_id],
            [$aboutADuty, $aboutNothing],
        ));
        $this->says($duty, 'reviewed')->assertOk();

        // The text of the rule is closed to them now, and so is the question about it.
        $this->callAs($this->adviser, 'GET', '/api/v1/legal/rule-versions/'.$this->kept($rule)->subject_id)->assertForbidden();
        $this->signs($rule)->assertUnprocessable()->assertJsonPath('problems', ['review_is_settled']);
        $kept = $this->kept($rule);
        self::assertSame([LegalAdviceReview::WITHDRAWN, LegalAdviceReview::NOT_OPENED, (int) $this->owner->id], [$kept->state, $kept->withdrawn_because, (int) $kept->withdrawn_by]);
        self::assertSame(Approval::SUPERSEDED, $this->approvalOf($rule)->status);
        self::assertSame([LegalAdviceRequest::WITHDRAWN, LegalAdviceReview::NOT_OPENED], [$this->request($aboutARule)->state, $this->request($aboutARule)->withdrawn_because]);
        self::assertSame([Task::CANCELLED, Task::CANCELLED, Task::OPEN], [$this->taskOf($kept)->state, $this->taskOf($this->request($aboutARule))->state, $this->taskOf($this->request($aboutADuty))->state]);

        // Both sides read why, on their own page.
        $before = collect($this->callAs($this->owner, 'GET', $this->desk((int) $this->engagement->id))->assertOk()->json('data.reviews'))->firstWhere('id', $rule);
        $theirs = $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$rule))->assertOk()->json('data');
        foreach ([$before, $theirs] as $read) {
            self::assertSame(__('legal_advisers.withdrawn_because.not_opened', locale: 'en'), $read['taken_back_because']['text']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $read['taken_back_because']['text_ar']);
        }
    }

    /** Nobody is signed in when a last day passes, so it is a schedule that looks. */
    #[Test]
    public function what_is_left_open_when_the_last_day_passes_is_taken_back_by_itself(): void
    {
        [$rule, $duty] = [$this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id), $this->asksAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id)];
        [$open, $answered] = [$this->requests('A paper still missing'), $this->requests('One that came')];
        $this->callAs($this->owner, 'POST', $this->desk((int) $this->engagement->id, 'requests/'.$answered.'/answer'), ['answer' => 'The bank has it.'])->assertOk();

        $another = $this->adviserFromOutside('external_accountant', 'Birch Adviser');
        $standing = $this->engage($another, $this->entity, ['granted_by' => $this->owner->id]);
        $goesOn = $this->asksAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id, $standing);

        $this->looksForTheEnded();
        self::assertSame(LegalAdviceReview::OPEN, $this->kept($rule)->state);

        $this->travel(4)->days();
        $this->looksForTheEnded();

        foreach ([$rule, $duty] as $review) {
            $kept = $this->kept($review);
            self::assertSame([LegalAdviceReview::WITHDRAWN, LegalAdviceReview::ENGAGEMENT_ENDED, null], [$kept->state, $kept->withdrawn_because, $kept->withdrawn_by]);
            self::assertSame(Task::CANCELLED, $this->taskOf($kept)->state);
        }

        self::assertSame(Approval::SUPERSEDED, $this->approvalOf($rule)->status);
        self::assertSame([LegalAdviceRequest::WITHDRAWN, LegalAdviceReview::ENGAGEMENT_ENDED], [$this->request($open)->state, $this->request($open)->withdrawn_because]);
        self::assertSame([LegalAdviceRequest::CLOSED, null], [$this->request($answered)->state, $this->request($answered)->withdrawn_because]);
        self::assertSame(LegalAdviceReview::OPEN, $this->kept($goesOn)->state);

        $when = $this->kept($rule)->withdrawn_at;
        $this->travel(1)->hours();
        $this->looksForTheEnded();
        self::assertTrue($when->equalTo($this->kept($rule)->withdrawn_at));
    }

    #[Test]
    public function the_next_one_that_begins_as_the_last_one_ends_goes_on_with_the_questions(): void
    {
        $rule = $this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id);
        $next = $this->engage($this->adviser, $this->entity, [
            'discipline' => 'law', 'areas' => ['rules'], 'granted_by' => $this->owner->id,
            'starts_at' => $this->engagement->expires_at->addSecond(), 'expires_at' => now()->addMonth(),
        ]);

        $this->travel(4)->days();
        $this->looksForTheEnded();

        self::assertSame([LegalAdviceReview::OPEN, (int) $next->id], [$this->kept($rule)->state, (int) $this->kept($rule)->engagement_id]);
        $this->signs($rule)->assertOk();
        self::assertSame(Approval::APPROVED, $this->approvalOf($rule)->status);
    }

    #[Test]
    public function one_that_is_over_already_is_not_ended_again_and_nothing_stays_open_under_it(): void
    {
        $rule = $this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id);
        $this->travel(4)->days();

        $this->callAs($this->owner, 'POST', $this->desk((int) $this->engagement->id, 'end'), ['reason' => 'It is over.'])
            ->assertUnprocessable()
            ->assertJsonPath('problems', ['already_ended']);
        self::assertSame([LegalAdviceReview::WITHDRAWN, (int) $this->owner->id], [$this->kept($rule)->state, (int) $this->kept($rule)->withdrawn_by]);
        self::assertNull($this->engagement->fresh()->revoked_at);
    }

    /** An answer taken down before this was asked says that it was given while the record was closed to them. */
    #[Test]
    public function an_answer_given_while_nothing_opened_the_record_says_so(): void
    {
        [$late, $covered] = [$this->asksAbout(AdviceSubject::RULE_VERSION, (int) $this->aRule()->id), $this->asksAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id)];
        $this->travel(17)->days();
        $this->engage($this->adviser, $this->entity, ['areas' => ['obligations'], 'starts_at' => now()->subDay(), 'granted_by' => $this->owner->id]);

        foreach ([$late, $covered] as $review) {
            $kept = $this->kept($review);
            $kept->update(['state' => LegalAdviceReview::ANSWERED, 'verdict' => 'reviewed', 'answered_at' => now(), 'answered_facts' => $kept->subject_facts, 'answered_digest' => $kept->asked_digest]);
        }

        $read = collect($this->callAs($this->owner, 'GET', $this->desk((int) $this->engagement->id))->assertOk()->json('data.reviews'))->keyBy('id');
        self::assertSame(__('legal_advisers.note.given_outside', locale: 'ar'), $read[$late]['given_outside']['text_ar']);
        self::assertNull($read[$covered]['given_outside']);
    }

    // ── What they are asked, and what they ask ────────────────────────────────────────

    private function aRule(): LegalRuleVersion
    {
        static $made = 0;

        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '6', 'unit' => 'percent', 'tax' => TaxType::SALES],
            key: 'sales.ended_'.++$made,
            packCode: 'FIX.sales',
            topic: 'sales_tax',
            activate: false,
            publish: false,
        );
    }

    private function asksAbout(string $kind, int $id, ?UserLegalEntityAccess $under = null): int
    {
        return (int) $this->callAs($this->owner, 'POST', $this->desk((int) ($under ?? $this->engagement)->id, 'reviews'), ['kind' => $kind, 'subject_id' => $id])
            ->assertCreated()
            ->json('data.id');
    }

    private function requests(string $title, ?string $kind = null, ?int $id = null): int
    {
        return (int) $this->callAs($this->adviser, 'POST', $this->portal('requests'), ['kind' => 'missing_data', 'title' => $title, 'subject_kind' => $kind, 'subject_id' => $id])
            ->assertCreated()
            ->json('data.id');
    }

    /** @param  array<string, mixed>  $terms */
    private function engagedAnew(array $terms): int
    {
        $today = now()->setTimezone('Asia/Kuwait');

        return (int) $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/engagements', $terms + [
            'signs_in_as' => $this->adviser->signInIdentifier(), 'discipline' => 'law', 'purpose' => 'To go on with the same work',
            'from' => $today->toDateString(), 'until' => $today->addMonth()->toDateString(), 'areas' => Engagement::AREAS,
        ])->assertCreated()->json('data.id');
    }

    private function looksForTheEnded(): void
    {
        $this->artisan('premier:settle-adviser-questions')->assertSuccessful();
    }

    // ── The two sides of the table ────────────────────────────────────────────────────

    private function desk(int $engagement, string $rest = ''): string
    {
        return rtrim('/api/v1/legal/entities/'.$this->entity->id.'/engagements/'.$engagement.'/'.$rest, '/');
    }

    private function portal(string $rest): string
    {
        return '/api/v1/legal/portal/entities/'.$this->entity->id.'/'.$rest;
    }

    private function says(int $review, string $verdict): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', $this->portal('reviews/'.$review.'/verdict'), ['verdict' => $verdict, 'remarks' => 'Read.', 'seen' => $this->kept($review)->asked_digest]);
    }

    private function signs(int $review): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', $this->portal('reviews/'.$review.'/rule-signature'), ['seen' => $this->kept($review)->asked_digest]);
    }

    private function kept(int $review): LegalAdviceReview
    {
        return LegalAdviceReview::query()->withoutLegalEntityScope()->findOrFail($review);
    }

    private function request(int $id): LegalAdviceRequest
    {
        return LegalAdviceRequest::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    private function approvalOf(int $review): Approval
    {
        return Approval::query()->withoutGlobalScopes()->findOrFail($this->kept($review)->approval_id);
    }

    private function taskOf(LegalAdviceReview|LegalAdviceRequest $about): Task
    {
        return Task::query()->withoutGlobalScopes()->forSubject($about)->sole();
    }
}
