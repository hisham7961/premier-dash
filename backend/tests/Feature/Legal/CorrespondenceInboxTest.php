<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Correspondence\ResponseDeadline;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/** The inbox: what it lists, in which order, and what it will not say to somebody who may not know. */
final class CorrespondenceInboxTest extends TestCase
{
    use HandlesLetters, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handleLetters();
    }

    #[Test]
    public function every_position_the_filter_offers_is_the_one_the_row_shows(): void
    {
        $made = $this->oneInEachPosition();

        self::assertEqualsCanonicalizing(ResponseDeadline::POSITIONS, array_keys($made));

        foreach ($made as $position => $ids) {
            $rows = $this->inbox(['deadline' => $position])->json('data');

            self::assertEqualsCanonicalizing($ids, array_column($rows, 'id'), $position);
            self::assertSame([$position], array_values(array_unique(array_column(array_column($rows, 'deadline'), 'position'))), $position);
        }

        // Nothing is in two places, and nothing is in none.
        self::assertSame(count(array_merge(...array_values($made))), $this->inbox()->json('meta.total'));
    }

    #[Test]
    public function what_has_to_be_answered_next_comes_first(): void
    {
        $unread = $this->letterRecorded()['id'];
        $february = $this->letterRecorded()['id'];
        $january = $this->letterRecorded()['id'];
        $late = $this->letterRecorded()['id'];
        $read = $this->letterArrives()['id'];
        $this->deadlineConfirmed($february, '2027-02-10');
        $this->deadlineConfirmed($january, '2027-01-25');
        $this->deadlineConfirmed($late, '2027-01-11');

        // The one whose date was only read off the paper is not ordered by it.
        self::assertSame([$late, $january, $february, $read, $unread], array_column($this->inbox()->json('data'), 'id'));
    }

    #[Test]
    public function the_letter_to_answer_next_is_named_whatever_the_list_is_narrowed_to(): void
    {
        self::assertNull($this->inbox()->json('meta.next_to_answer'));

        $this->letterArrives();
        self::assertNull($this->inbox()->json('meta.next_to_answer'), 'a day nobody confirmed is not a day to answer by');

        $later = $this->letterRecorded()['id'];
        $next = $this->letterRecorded(['subject' => 'The nearest one'])['id'];
        $this->deadlineConfirmed($later, '2027-02-10');
        $this->deadlineConfirmed($next, '2027-01-25');

        $named = $this->inbox(['classification' => 'summons'])->assertJsonPath('data', [])->json('meta.next_to_answer');
        self::assertSame([$next, 'The nearest one', '2027-01-25', 5], [
            $named['id'], $named['subject'], $named['deadline']['on'], $named['deadline']['days_remaining']['value'],
        ]);

        // One whose company the reader has lost is not named, and neither is one that is settled.
        DB::table('legal_correspondence')->where('id', $next)->update(['company_id' => $this->harbourBooks->id]);
        self::assertSame($later, $this->inbox()->json('meta.next_to_answer.id'));
        $this->onLetter($later, 'state', ['to' => 'closed'])->assertOk();
        self::assertNull($this->inbox()->json('meta.next_to_answer'));
    }

    #[Test]
    public function each_filter_keeps_what_it_names_and_the_count_is_of_what_it_kept(): void
    {
        $office = $this->taxOffice();
        $summons = $this->letterRecorded(['classification' => 'summons', 'authority_id' => $office->id])['id'];
        $request = $this->letterRecorded(['classification' => 'information_request'])['id'];
        $this->deadlineConfirmed($summons, '2027-01-21');
        $this->deadlineConfirmed($request, '2027-02-25');
        $closed = $this->letterRecorded(['classification' => 'approval_notice'])['id'];
        $this->onLetter($closed, 'state', ['to' => 'closed'])->assertOk();
        $reply = $this->onLetter($request, 'reply')->assertCreated()->json('data.id');

        $kept = [
            'classification=summons' => [$summons],
            'severity=critical' => [$summons],
            'authority_id='.$office->id => [$summons],
            'jurisdiction_id='.$office->jurisdiction_id => [$summons],
            'state=closed' => [$closed],
            'direction=outgoing' => [$reply],
            'live=1' => [$summons, $request, $reply],
            'unanswered=1' => [$summons, $request],
            'due_within_days=7' => [$summons],
            'due_within_days=60' => [$summons, $request],
            'due_from=2027-02-01&due_to=2027-02-28' => [$request],
            'due_from=2027-02-25&due_to=2027-02-25' => [$request],
            'due_from=2027-02-26' => [],
            'classification=summons&state=closed' => [],
        ];

        foreach ($kept as $asked => $expected) {
            parse_str($asked, $filters);
            $answer = $this->inbox($filters);

            self::assertEqualsCanonicalizing($expected, array_column($answer->json('data'), 'id'), $asked);
            self::assertSame(count($expected), $answer->json('meta.total'), $asked);
        }

        foreach (['classification=letter', 'severity=grave', 'state=lost', 'deadline=soon', 'due_from=25-02-2027', 'q=a'] as $unknown) {
            parse_str($unknown, $filters);
            $this->actingAs($this->clerk())->getJson($this->lettersUrl().'?'.http_build_query($filters))->assertStatus(422);
        }
    }

    #[Test]
    public function a_grade_follows_the_calendar_with_nobody_touching_the_letter(): void
    {
        $letter = $this->letterRecorded(['classification' => 'tax_assessment'])['id'];
        $this->deadlineConfirmed($letter, '2027-02-20');
        $unsettled = $this->letterRecorded(['classification' => 'tax_assessment'])['id'];
        self::assertSame('medium', $this->letter($letter)['severity']);

        $this->travelTo(CarbonImmutable::parse('2027-02-19 00:10', 'Asia/Kuwait'));
        self::assertSame([], $this->inbox(['severity' => 'high'])->json('data'));

        // As the schedule runs it: nobody is signed in, and nobody has been granted anything.
        $this->app->forgetInstance(LegalEntityContext::class);
        $this->app['auth']->forgetGuards();
        $this->artisan('premier:grade-correspondence')->expectsOutput('1 letter(s) changed grade across 1 legal entities.')->assertSuccessful();
        $this->artisan('premier:grade-correspondence')->expectsOutput('0 letter(s) changed grade across 1 legal entities.')->assertSuccessful();

        $row = $this->inbox(['severity' => 'high'])->json('data.0');
        self::assertSame($letter, $row['id']);
        self::assertStringContainsString('1 day left', $row['severity_reason']);
        self::assertStringContainsString('بقاء يوم واحد', $row['severity_reason_ar']);
        self::assertSame('medium', $this->letter($unsettled)['severity'], 'nobody has confirmed a day, so none has come nearer');

        $trail = AuditLog::query()->where('action', 'legal.correspondence.severity_changed')->sole();
        self::assertSame([null, (int) $this->cedarBooks->id], [$trail->user_id, (int) $trail->company_id]);
    }

    #[Test]
    public function the_figures_above_the_list_are_about_all_of_it_and_not_about_a_page(): void
    {
        foreach (['2027-01-10', '2027-01-22', '2027-02-03', '2027-02-04'] as $day) {
            $this->deadlineConfirmed($this->letterRecorded()['id'], $day);
        }

        $this->letterRecorded();
        $this->onLetter($this->letterArrives()['id'], 'reply')->assertCreated();

        $first = $this->inbox(['per_page' => 2]);

        self::assertCount(2, $first->json('data'));
        self::assertSame([
            // Fourteen days on from the 20th is the 3rd. The 4th is not soon.
            'total' => 7, 'unanswered' => 6, 'overdue' => 1, 'due_soon' => 2, 'deadline_not_settled' => 2, 'replies_in_preparation' => 1,
        ], $first->json('meta.summary'));

        $all = [];

        foreach ([1, 2, 3, 4] as $page) {
            $all = [...$all, ...array_column($this->inbox(['per_page' => 2, 'page' => $page])->json('data'), 'id')];
        }

        self::assertCount(7, array_unique($all));
        self::assertSame(4, $first->json('meta.last_page'));
    }

    #[Test]
    public function each_figure_above_the_list_opens_exactly_the_letters_it_counted(): void
    {
        foreach (['2027-01-10', '2027-01-22', '2027-02-04'] as $day) {
            $this->deadlineConfirmed($this->letterRecorded()['id'], $day);
        }

        $this->letterRecorded();
        // Its day is settled and what it asks for is not, so it waits for a person and is not
        // among the letters whose day is open.
        $arrived = $this->letterArrives()['id'];
        $this->deadlineConfirmed($arrived, '2027-03-01');
        $this->onLetter($arrived, 'reply')->assertCreated();

        $summary = $this->inbox([])->json('meta.summary');
        $opens = [
            'total' => [],
            'unanswered' => ['unanswered' => 1],
            'overdue' => ['deadline' => 'overdue'],
            'due_soon' => ['deadline' => 'due', 'due_within_days' => 14],
            'deadline_not_settled' => ['deadline_open' => 1],
            'replies_in_preparation' => ['in_preparation' => 1],
        ];

        self::assertSame(array_keys($opens), array_keys($summary), 'a new figure needs the rows it opens');

        foreach ($opens as $figure => $filter) {
            self::assertSame($summary[$figure], $this->inbox($filter)->json('meta.total'), $figure);
            self::assertGreaterThan(0, $summary[$figure], $figure.' has to count something here');
        }

        self::assertNotSame($summary['deadline_not_settled'], $this->inbox(['awaiting_review' => 1])->json('meta.total'));
    }

    #[Test]
    public function a_word_in_the_paper_finds_the_letter_and_the_answer_does_not_repeat_the_paper(): void
    {
        $letter = $this->letterArrives()['id'];
        $this->letterRecorded(['subject' => 'Something else', 'subject_ar' => 'موضوع آخر']);

        $answer = $this->inbox(['q' => 'trade licence']);
        self::assertSame([$letter], array_column($answer->json('data'), 'id'));
        self::assertContains('text', $answer->json('data.0.matched_in'));
        // What the letter asks for is a column of the row. The rest of the paper is not.
        self::assertStringNotContainsString('SYNTHETIC TAX OFFICE', (string) $answer->getContent());

        // The reference, in the digits an Arabic keyboard writes.
        self::assertSame([$letter], array_column($this->inbox(['q' => '٠٤١٢'])->json('data'), 'id'));
        self::assertSame(['subject'], $this->inbox(['q' => 'موضوع'])->json('data.0.matched_in'));

        // The second letter was written down without its paper, so nobody can say what its paper says.
        $nothing = $this->inbox(['q' => 'nowhere to be found']);
        self::assertSame([[], 1, 0], [$nothing->json('data'), $nothing->json('meta.without_words_count'), $this->inbox([])->json('meta.without_words_count')]);
    }

    #[Test]
    public function a_reader_who_may_not_see_who_is_named_is_told_the_search_looked_at_nothing(): void
    {
        $this->letterArrives();

        $answer = $this->inbox(['q' => 'trade licence'], $this->onlooker());
        self::assertSame([], $answer->json('data'));
        self::assertSame([1, 0], [$answer->json('meta.not_searched_count'), $answer->json('meta.without_words_count')]);
        self::assertFalse($answer->json('meta.parties_visible'));

        $row = $this->inbox([], $this->onlooker())->json('data.0');
        self::assertTrue($row['masked']);
        self::assertSame([DocumentDisclosure::MASK, DocumentDisclosure::MASK], [$row['authority_reference'], $row['requested_action']]);
        self::assertStringNotContainsString('STO/2027/0412', (string) $this->inbox([], $this->onlooker())->getContent());
        // What is left says enough to run an inbox by.
        self::assertSame('information_request', $row['classification']);
        self::assertSame('2027-02-28', $row['deadline']['on']);
    }

    #[Test]
    public function a_letter_of_a_company_since_lost_is_said_to_be_there_and_nothing_more(): void
    {
        $kept = $this->letterRecorded()['id'];
        $lost = $this->letterArrives()['id'];
        DB::table('legal_correspondence')->where('id', $lost)->update(['company_id' => $this->harbourBooks->id]);

        $list = $this->inbox();
        $row = collect($list->json('data'))->firstWhere('id', $lost);
        self::assertSame(['id', 'legal_entity_id', 'withheld', 'reason', 'reason_ar'], array_keys($row));
        self::assertSame(1, $list->json('meta.withheld_count'));
        self::assertSame(1, $list->json('meta.summary.total'), 'and it is in none of the figures');

        // A filter that brought it back would say what kind of letter it is.
        $filtered = $this->inbox(['classification' => 'information_request']);
        self::assertSame([$kept], array_column($filtered->json('data'), 'id'));
        self::assertSame(1, $filtered->json('meta.withheld_count'));

        foreach ([['GET', '', []], ['PATCH', '', ['subject' => 'x']], ['POST', 'reply', []], ['POST', 'requirements', ['title' => 'x']],
            ['POST', 'state', ['to' => 'closed']], ['POST', 'tasks', ['title' => 'x']], ['GET', 'people', []]] as [$verb, $act, $body]) {
            $answer = $this->onLetter($lost, $act, $body, null, $verb)->assertForbidden();
            self::assertTrue($answer->json('data.withheld'), $verb.' '.$act);
            self::assertStringNotContainsString('Audited', (string) $answer->getContent());
        }

        // Nor can it be reached by saying that a new letter answers it.
        $this->actingAs($this->clerk())->postJson($this->lettersUrl(), [
            'direction' => 'outgoing', 'classification' => 'other', 'subject' => 'x', 'replies_to_id' => $lost,
        ])->assertStatus(422)->assertJsonPath('problems', ['unknown:replies_to']);
    }

    #[Test]
    public function another_legal_persons_letters_are_not_there_at_all(): void
    {
        $theirs = $this->harbourWrites();
        $ours = $this->letterRecorded()['id'];

        self::assertSame([$ours], array_column($this->inbox()->json('data'), 'id'));
        self::assertSame(0, $this->inbox()->json('meta.withheld_count'));
        self::assertSame([$ours], array_column($this->everywhere($this->person([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED]))->json('data'), 'id'));

        // By its own address, and through ours.
        $this->actingAs($this->clerk())->getJson($this->lettersUrl($this->harbour).'/'.$theirs)->assertNotFound();
        $this->onLetter($theirs, '', [], null, 'GET')->assertNotFound();
        $this->onLetter($theirs, 'state', ['to' => 'closed'])->assertNotFound();
        self::assertSame('received', DB::table('legal_correspondence')->where('id', $theirs)->value('state'));
    }

    #[Test]
    public function somebody_with_two_legal_persons_reads_both_and_is_told_which_is_which(): void
    {
        $theirs = $this->harbourWrites();
        $ours = $this->letterRecorded()['id'];

        $both = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::REPORTS_VIEW_COMBINED], [(int) $this->cedarBooks->id, (int) $this->harbourBooks->id]);
        foreach ([$this->cedar, $this->harbour] as $entity) {
            UserLegalEntityAccess::query()->create(['user_id' => $both->id, 'legal_entity_id' => $entity->id]);
        }
        app(LegalEntityContext::class)->resolve($both->fresh());

        $rows = $this->everywhere($both)->json('data');
        self::assertEqualsCanonicalizing([[$ours, $this->cedar->id], [$theirs, $this->harbour->id]], array_map(static fn (array $row): array => [$row['id'], $row['legal_entity_id']], $rows));

        // Asked about one, it answers about one.
        self::assertSame([$ours], array_column($this->inbox([], $both)->json('data'), 'id'));
    }

    #[Test]
    public function a_reader_without_the_legal_centre_is_refused_and_one_who_only_reads_changes_nothing(): void
    {
        $letter = $this->letterRecorded()['id'];
        $this->actingAs($this->person([Permissions::FINANCE_VIEW]))->getJson($this->lettersUrl())->assertForbidden();

        $reader = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);

        foreach (['reply', 'state', 'drafts', 'requirements', 'approval-request', 'extraction-review', 'revision', 'tasks'] as $act) {
            $this->onLetter($letter, $act, ['to' => 'closed'], $reader)->assertForbidden();
        }

        $this->actingAs($reader)->postJson($this->lettersUrl(), [])->assertForbidden();
    }

    /** @return array<string, list<int>> the letters standing in each position, which is all of them */
    private function oneInEachPosition(): array
    {
        $on = function (string $day): int {
            $id = $this->letterRecorded()['id'];
            $this->deadlineConfirmed($id, $day);

            return $id;
        };

        $made = [
            ResponseDeadline::OVERDUE => [$on('2027-01-19')],
            // Due today is not late.
            ResponseDeadline::DUE => [$on('2027-01-20'), $on('2027-03-01')],
            ResponseDeadline::UNCONFIRMED => [$this->letterArrives($this->noticePaper('Please reply no later than 3 March 2027.'))['id']],
            ResponseDeadline::NOT_COUNTED => [$this->letterArrives($this->noticePaper('Please reply within 10 working days of receipt of this letter.'))['id']],
            ResponseDeadline::NOT_READ => [$this->letterRecorded()['id']],
            ResponseDeadline::NONE_FOUND => [$this->letterArrives($this->noticePaper('We look forward to hearing from you.'))['id']],
        ];

        $none = $this->letterRecorded()['id'];
        $this->onLetter($none, 'extraction-review', ['field' => 'response_due_at', 'none' => true])->assertOk();
        $made[ResponseDeadline::NONE_STATED] = [$none];

        $closed = $on('2027-01-02');
        $this->onLetter($closed, 'state', ['to' => 'closed'])->assertOk();
        $made[ResponseDeadline::CLOSED] = [$closed];

        ['notice' => $notice, 'reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertOk();

        return $made + [ResponseDeadline::ANSWERED => [$notice], ResponseDeadline::NOT_OURS => [$reply]];
    }

    private function harbourWrites(): int
    {
        $by = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->harbour, $this->harbourBooks);

        return (int) $this->actingAs($by)->postJson($this->lettersUrl($this->harbour), self::RECEIPT + [
            'direction' => 'incoming', 'classification' => 'summons', 'subject' => 'Their matter', 'received_on' => '2027-01-15',
        ])->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $filters */
    private function inbox(array $filters = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->clerk())->getJson($this->lettersUrl().'?'.http_build_query($filters))->assertOk();
    }

    private function everywhere(User $by): TestResponse
    {
        return $this->actingAs($by)->getJson('/api/v1/legal/correspondence?entities=all')->assertOk();
    }
}
