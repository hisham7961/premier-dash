<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/**
 * Answering an authority: what a reply rests on, who agreed to it, and that nothing here sends it.
 */
final class CorrespondenceReplyTest extends TestCase
{
    use BuildsAnApprovedRule, HandlesLetters, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handleLetters();
    }

    /* ── What a first version says ─────────────────────────────────────────────────────────── */

    #[Test]
    public function a_first_version_repeats_what_was_asked_and_answers_none_of_it(): void
    {
        $notice = $this->letterArrives(null, ['authority_id' => $this->taxOffice()->id]);
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data');
        $draft = $reply['draft'];

        self::assertSame('internal_draft', $reply['state']);
        self::assertSame('outgoing', $reply['direction']);
        self::assertSame($notice['id'], $reply['replies_to_id']);
        self::assertSame('composed', $draft['versions'][0]['method']);
        self::assertSame($this->clerk()->name, $draft['author']);

        // One quotation and one gap for each thing asked, and nothing said in answer.
        self::assertSame(
            ['wording', 'statement', 'statement', 'gap', 'statement', 'gap', 'wording'],
            array_column($draft['paragraphs'], 'kind'),
        );
        self::assertSame(2, $draft['gaps']);
        self::assertSame(0, $draft['unsupported']);

        $asked = $draft['paragraphs'][2];
        self::assertStringContainsString('Please provide the audited financial statements for the year 2026.', $asked['text']);
        self::assertStringContainsString('Please provide the audited financial statements for the year 2026.', $asked['text_ar']);
        self::assertSame($notice['legal_document_id'], $asked['rests_on'][0]['document_id']);
        self::assertSame([2, 1], [$asked['rests_on'][0]['page'], $asked['rests_on'][0]['line']]);

        // The reference line in both languages, from the letter's own record.
        self::assertSame(
            'We refer to your letter number STO/2027/0412 dated 14 January 2027, which we received on 15 January 2027.',
            $draft['paragraphs'][1]['text'],
        );
        self::assertSame(
            'بالإشارة إلى كتابكم رقم STO/2027/0412 المؤرخ 14 يناير 2027، والذي استلمناه بتاريخ 15 يناير 2027.',
            $draft['paragraphs'][1]['text_ar'],
        );
        self::assertSame('To: Synthetic Tax Office', $draft['paragraphs'][0]['text']);
    }

    #[Test]
    public function a_letter_with_a_gap_in_it_cannot_be_put_up(): void
    {
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->json('data');

        $this->onLetter($reply['id'], 'approval-request')->assertStatus(422)->assertJsonPath('problems', ['unfinished:text']);
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function asking_for_a_reply_twice_gives_the_one_already_open(): void
    {
        $notice = $this->letterArrives();
        $first = $this->onLetter($notice['id'], 'reply')->json('data.id');

        self::assertSame($first, $this->onLetter($notice['id'], 'reply')->json('data.id'));
        self::assertSame(1, LegalCorrespondence::query()->withoutLegalEntityScope()->where('direction', 'outgoing')->count());
        $this->onLetter($first, 'reply')->assertStatus(422)->assertJsonPath('problems', ['not_answerable:our_letter']);
    }

    /* ── What each sentence rests on ───────────────────────────────────────────────────────── */

    #[Test]
    public function a_sentence_that_rests_on_nothing_is_kept_and_marked(): void
    {
        $reply = $this->openReply();

        $draft = $this->writes($reply, [
            ['kind' => 'statement', 'text' => 'We have no other branches.', 'text_ar' => 'ليس لدينا فروع أخرى.'],
            ['kind' => 'statement', 'text' => 'We have read your letter.', 'text_ar' => 'اطلعنا على كتابكم.', 'rests_on' => [['kind' => 'letter']]],
        ])->assertCreated()->json('data.draft');

        self::assertSame(1, $draft['unsupported']);
        self::assertFalse($draft['paragraphs'][0]['supported']);
        self::assertSame([['why' => 'no_source']], $draft['paragraphs'][0]['unsupported_because']);
        self::assertTrue($draft['paragraphs'][1]['supported']);
        self::assertSame('We have no other branches.', $draft['paragraphs'][0]['text'], 'marked, and not rewritten');
    }

    #[Test]
    public function a_figure_the_source_does_not_give_is_named(): void
    {
        $statements = $this->file($this->pdf(["AUDITED STATEMENTS 2026\nRevenue for the year: 1,250,000.000\nSigned on 10 January 2027"]), 'statements.pdf', [
            'classification' => 'financial_statement', 'title' => 'Audited statements 2026',
        ]);
        $reply = $this->openReply();
        $on = static fn (string $text, ?string $quote = null): array => [
            'kind' => 'statement', 'text' => $text, 'text_ar' => null,
            'rests_on' => [['kind' => 'document', 'document_id' => $statements['id']] + ($quote === null ? [] : ['quote' => $quote])],
        ];

        $paragraphs = $this->writes($reply, [
            $on('Revenue for 2026 was 1250000, as signed on 10/01/2027.'),
            $on('Revenue for 2026 was 1,520,000.'),
            $on('Revenue was 1,250,000.', 'Revenue for the year: 1,250,000.000'),
            $on('Revenue was 1,250,000.', 'Revenue for the year was modest'),
        ])->assertCreated()->json('data.draft.paragraphs');

        self::assertTrue($paragraphs[0]['supported'], 'the same figure and the same day, written another way');
        self::assertSame([['why' => 'figure_not_in_source', 'figures' => ['1,520,000']]], $paragraphs[1]['unsupported_because']);
        self::assertTrue($paragraphs[2]['supported']);
        self::assertSame([1, 2], [$paragraphs[2]['rests_on'][0]['page'], $paragraphs[2]['rests_on'][0]['line']]);
        self::assertSame('passage_not_found', $paragraphs[3]['unsupported_because'][0]['why']);
        self::assertNull($paragraphs[3]['rests_on'][0]['page'], 'a quotation that is not there has no place');
    }

    #[Test]
    public function an_arabic_sentence_is_held_to_its_source_as_well(): void
    {
        $reply = $this->openReply();

        $paragraphs = $this->writes($reply, [
            ['kind' => 'statement', 'text' => 'We received your letter on 15 January 2027.', 'text_ar' => 'استلمنا كتابكم في ١٥ يناير ٢٠٢٧.', 'rests_on' => [['kind' => 'letter']]],
            ['kind' => 'statement', 'text' => 'We received your letter on 15 January 2027.', 'text_ar' => 'استلمنا كتابكم في 25 يناير 2027.', 'rests_on' => [['kind' => 'letter']]],
        ])->json('data.draft.paragraphs');

        self::assertTrue($paragraphs[0]['supported'], 'the same day in the other digits');
        self::assertFalse($paragraphs[1]['supported'], 'the two languages say different days');
    }

    #[Test]
    public function a_rule_is_cited_by_its_version_and_only_while_it_is_in_force(): void
    {
        $this->cedarFollowsALaw();
        $place = Jurisdiction::query()->where('code', 'ZZ')->firstOrFail();
        $rule = $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'zz.rate', packCode: 'ZZ.pack', publish: false);
        $later = $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent'], key: 'zz.later', packCode: 'ZZ.pack', effectiveFrom: '2027-06-01');
        $reply = $this->openReply();

        $write = function (string $text) use ($reply, &$rule): array {
            return $this->writes($reply, [[
                'kind' => 'statement', 'text' => $text, 'text_ar' => null,
                'rests_on' => [['kind' => 'rule', 'rule_version_id' => $rule->id]],
            ]])->assertCreated()->json('data.draft.paragraphs.0');
        };

        $good = $write('The rate is 5 percent.');
        self::assertTrue($good['supported']);
        self::assertSame((int) $rule->id, $good['rests_on'][0]['rule_version_id']);
        self::assertSame((string) $rule->version_label, $good['rests_on'][0]['version']);

        self::assertSame([['why' => 'figure_not_in_source', 'figures' => ['15']]], $write('The rate is 15 percent.')['unsupported_because']);

        // Approved, and it starts in June. A letter written in January cannot rest on it.
        $rule = $later;
        self::assertSame([['why' => 'rule_not_in_force']], $write('The rate is 9 percent.')['unsupported_because']);

        $this->writes($reply, [['kind' => 'statement', 'text' => 'x', 'rests_on' => [['kind' => 'rule', 'rule_version_id' => 999999]]]])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:rule_version']);
    }

    #[Test]
    public function what_a_statement_may_rest_on_is_offered_and_nothing_else_is(): void
    {
        $this->cedarFollowsALaw();
        $place = Jurisdiction::query()->where('code', 'ZZ')->firstOrFail();
        $rule = $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'zz.rate', packCode: 'ZZ.pack', publish: false);
        $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent'], key: 'zz.later', packCode: 'ZZ.pack', effectiveFrom: '2027-06-01');

        $notice = $this->letterArrives(null, ['jurisdiction_id' => $place->id]);
        $reply = (int) $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data.id');
        $old = $this->file($this->licencePaper('2027-01-31'), 'old.pdf', ['title' => 'Old licence'])['id'];
        $new = $this->file($this->licencePaper('2028-01-31'), 'new.pdf', ['title' => 'New licence', 'supersedes_id' => $old])['id'];
        $lost = $this->file($this->pdf(['Something else']), 'lost.pdf')['id'];
        // It arrived under a second company as well, and the reader does not reach that one.
        DB::table('ai_attachments')
            ->where('id', DB::table('legal_documents')->where('id', $lost)->value('ai_attachment_id'))
            ->update(['company_ids' => json_encode([(int) $this->cedarBooks->id, (int) $this->harbourBooks->id])]);

        $offered = $this->onLetter($reply, 'sources', [], null, 'GET')->assertOk();
        self::assertTrue($offered->json('data.letter'));
        self::assertSame([$new, $notice['legal_document_id']], array_column($offered->json('data.documents'), 'id'));
        self::assertSame([(int) $rule->id], array_column($offered->json('data.rules'), 'rule_version_id'));
        self::assertFalse($offered->json('meta.more_documents'));

        // A letter that answers nothing has no letter to rest on, and one that names no place has no law.
        $ours = $this->onLetter($this->letterRecorded()['id'], 'sources', [], null, 'GET')->assertOk();
        self::assertFalse($ours->json('data.letter'));
        self::assertSame([], $ours->json('data.rules'));
        $this->onLetter($reply, 'sources', [], $this->onlooker(), 'GET')->assertForbidden();
    }

    #[Test]
    public function another_legal_persons_paper_cannot_be_cited_and_is_not_said_to_exist(): void
    {
        $reply = $this->openReply();
        $harbour = $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS,
        ], $this->harbour, $this->harbourBooks);
        $theirs = $this->actingAs($harbour)
            ->postJson($this->documentsUrl($this->harbour), ['file' => $this->paper($this->licencePaper(), 'theirs.pdf')])
            ->assertCreated()->json('data.id');

        $this->writes($reply, [['kind' => 'statement', 'text' => 'See enclosed.', 'rests_on' => [['kind' => 'document', 'document_id' => $theirs]]]])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:document']);
    }

    /* ── Versions ──────────────────────────────────────────────────────────────────────────── */

    #[Test]
    public function saving_over_somebody_elses_words_is_refused_and_every_version_is_kept(): void
    {
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->json('data.id');
        $words = [['kind' => 'wording', 'text' => 'One.', 'text_ar' => 'واحد.']];

        $this->onLetter($reply, 'drafts', ['based_on_version' => 1, 'paragraphs' => $words])->assertCreated();
        $this->onLetter($reply, 'drafts', ['based_on_version' => 1, 'paragraphs' => $words])
            ->assertStatus(422)->assertJsonPath('problems', ['stale:draft']);

        self::assertSame([2, 1], array_column($this->letter($reply)['draft']['versions'], 'version'));
        self::assertCount(7, $this->onLetter($reply, 'drafts/1', [], null, 'GET')->assertOk()->json('data.paragraphs'));
        self::assertSame([], $this->onLetter($reply, 'drafts/1', [], $this->onlooker(), 'GET')->assertOk()->json('data.paragraphs'));
        $this->onLetter($reply, 'drafts/9', [], null, 'GET')->assertNotFound();
    }

    #[Test]
    public function the_table_keeps_a_saved_version_as_it_was_written(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();
        $draft = LegalCorrespondenceDraft::query()->withoutLegalEntityScope()->where('legal_correspondence_id', $reply)->orderByDesc('version')->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('legal_correspondence_drafts')->where('id', $draft->id)->update(['paragraphs' => '[]']);
    }

    /* ── The approval, bound to the exact text ─────────────────────────────────────────────── */

    #[Test]
    public function an_approver_is_shown_the_words_and_which_of_them_rest_on_nothing(): void
    {
        $reply = $this->openReply();
        $this->writes($reply, [
            ['kind' => 'statement', 'text' => 'We have no other branches.', 'text_ar' => 'ليس لدينا فروع أخرى.'],
        ])->assertCreated();
        $asked = $this->putUp($reply);

        $shown = $this->actingAs($this->approver())->getJson('/api/v1/legal/approvals/'.$asked['id'])->assertOk()->json('data');

        self::assertSame($asked['digest'], $shown['payload_digest']);
        self::assertSame('We have no other branches.', $shown['payload']['text']['paragraphs'][0]['en']);
        self::assertFalse($shown['payload']['text']['paragraphs'][0]['supported']);
        self::assertSame(1, $shown['payload']['text']['unsupported']);
        self::assertTrue($shown['may_decide']);
        self::assertTrue($shown['needs_a_recent_password']);

        // Somebody who may open the centre and decide nothing sees that something waits, and not what.
        $other = $this->actingAs($this->onlooker())->getJson('/api/v1/legal/approvals/'.$asked['id'])->assertOk();
        self::assertNull($other->json('data.payload'));
        self::assertStringNotContainsString('other branches', (string) $other->getContent());
    }

    #[Test]
    public function approving_the_text_is_what_makes_it_an_approved_letter(): void
    {
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $seen = $this->letter($reply);

        self::assertSame('approved', $seen['state']);
        self::assertSame('approved', $seen['approval']['status']);
        self::assertTrue($seen['approval']['covers_this_letter']);
        self::assertSame($this->approver()->name, $seen['approval']['decided_by']);
        self::assertSame($approval, $seen['history'][1]['approval_id']);
        self::assertSame($this->approver()->name, $seen['history'][1]['by']);
        self::assertSame('blocked', $seen['transmission']);

        // Exactly one row for each act, under the company the legal person's books are.
        foreach (['approval_requested' => 1, 'state_changed' => 1] as $act => $times) {
            $rows = AuditLog::query()->where('action', 'legal.correspondence.'.$act)->get();
            self::assertCount($times, $rows, $act);
            self::assertSame((int) $this->cedarBooks->id, (int) $rows[0]->company_id, $act);
        }
    }

    #[Test]
    public function an_approval_wants_the_password_again_and_a_refusal_does_not(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();
        $asked = $this->putUp($reply);
        $stale = $this->deviceOf($this->approver(), false);

        $this->fromDevice($stale, '/api/v1/legal/approvals/'.$asked['id'].'/approval', ['seen_digest' => $asked['digest']])
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($asked['id'])->status);

        $this->fromDevice($this->deviceOf($this->approver(), true), '/api/v1/legal/approvals/'.$asked['id'].'/approval', ['seen_digest' => $asked['digest']])
            ->assertOk()->assertJsonPath('data.status', 'approved');
    }

    #[Test]
    public function a_change_while_somebody_is_deciding_closes_the_request(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();
        $asked = $this->putUp($reply);

        $this->writes($reply, [['kind' => 'wording', 'text' => 'Something else.', 'text_ar' => 'شيء آخر.']])->assertCreated();

        self::assertSame(Approval::SUPERSEDED, Approval::query()->withoutGlobalScopes()->findOrFail($asked['id'])->status);
        $this->decide($asked)->assertStatus(422);
        self::assertSame('internal_draft', $this->letter($reply)['state']);

        $entry = collect($this->letter($reply)['timeline'])->firstWhere('kind', 'approval_superseded');
        self::assertSame('the_letter_changed', $entry['because']);
    }

    #[Test]
    public function a_change_nobody_noticed_is_caught_when_somebody_approves(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();
        $asked = $this->putUp($reply);

        // Not through the module that would have closed the request.
        DB::table('legal_correspondence')->where('id', $reply)->update(['subject' => 'Another subject altogether']);

        $this->decide($asked)->assertStatus(422)->assertJsonPath('problems', ['state_moved']);
        self::assertSame('internal_draft', $this->letter($reply)['state']);
        // Turning it down needs no comparison.
        $this->decide($asked, 'refusal')->assertOk();
    }

    #[Test]
    public function what_happened_is_told_in_the_order_it_can_happen_in_even_within_one_second(): void
    {
        $this->freezeSecond();
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertOk();

        $told = [];
        foreach ($this->letter($reply)['timeline'] as $entry) {
            if ($entry['correspondence_id'] === $reply) {
                $told[] = $entry['kind'].' '.($entry['to'] ?? $entry['version'] ?? '');
            }
        }

        self::assertSame(['moved internal_draft', 'draft_saved 1', 'draft_saved 2', 'approval_requested ', 'approval_approved ', 'moved sent'], $told);
    }

    #[Test]
    public function a_paper_added_after_the_approval_is_a_paper_nobody_approved(): void
    {
        ['notice' => $notice, 'reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $licence = $this->file($this->licencePaper(), 'licence.pdf');
        $item = $this->onLetter($notice, 'requirements', ['title' => 'Trade licence', 'title_ar' => 'الرخصة التجارية'])
            ->assertCreated()->json('data.requirements.0.id');
        $this->onLetter($notice, 'requirements/'.$item, ['state' => 'satisfied', 'legal_document_id' => $licence['id']], null, 'PATCH')->assertOk();

        self::assertFalse($this->letter($reply)['approval']['covers_this_letter']);
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)
            ->assertStatus(422)->assertJsonPath('problems', ['approval:digest_mismatch']);
        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);
    }

    #[Test]
    public function approved_words_are_changed_as_a_new_letter_that_needs_its_own_approval(): void
    {
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();

        $this->writes($reply)->assertStatus(422)->assertJsonPath('problems', ['not_editable:approved']);
        $this->onLetter($reply, '', ['subject' => 'Another'], null, 'PATCH')->assertStatus(422)->assertJsonPath('problems', ['not_editable:approved']);

        $next = $this->onLetter($reply, 'revision')->assertCreated()->json('data');

        self::assertNotSame($reply, $next['id']);
        self::assertSame('internal_draft', $next['state']);
        self::assertNull($next['approval']);
        self::assertSame('We refer to your letter and will answer it in full.', $next['draft']['paragraphs'][0]['text']);
        self::assertSame('withdrawn', $this->letter($reply)['state']);

        // The old approval cannot let either of them go.
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertStatus(422);
        $this->onLetter($next['id'], 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertStatus(422);
        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);
    }

    #[Test]
    public function a_refusal_leaves_the_draft_a_draft_and_is_on_record(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();

        $this->decide($this->putUp($reply), 'refusal')->assertOk();

        $seen = $this->letter($reply);
        self::assertSame('internal_draft', $seen['state']);
        self::assertSame('rejected', $seen['approval']['status']);
        self::assertSame(1, AuditLog::query()->where('action', 'legal.correspondence.approval_refused')->where('company_id', $this->cedarBooks->id)->count());

        // The same words can be put up again: somebody changed their mind, and not the letter.
        self::assertNotSame($seen['approval']['id'], $this->putUp($reply)['id']);
    }

    #[Test]
    public function an_approval_that_ran_out_is_asked_for_again_without_touching_the_words(): void
    {
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->travel(25)->hours();

        self::assertTrue($this->letter($reply)['approval']['has_lapsed']);
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)
            ->assertStatus(422)->assertJsonPath('problems', ['approval:expired']);

        $again = $this->putUp($reply);
        $this->decide($again)->assertOk();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $again['id']] + self::RECEIPT)
            ->assertOk()->assertJsonPath('data.state', 'sent');
    }

    /* ── Recording that a person sent it ───────────────────────────────────────────────────── */

    #[Test]
    public function a_receipt_that_is_not_there_leaves_the_approval_unspent(): void
    {
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();

        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval])
            ->assertStatus(422)->assertJsonPath('problems', ['required:proof']);
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval, 'proof_document_id' => 999999])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:proof_document']);

        self::assertNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);
        self::assertSame('approved', $this->letter($reply)['state']);
    }

    #[Test]
    public function recording_that_it_was_sent_spends_the_approval_once_and_stops_the_clock(): void
    {
        ['notice' => $notice, 'reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->deadlineConfirmed($notice, '2027-01-21');
        self::assertSame('high', $this->letter($notice)['severity']);

        $receipt = $this->file($this->png(), 'stamped.png', ['classification' => 'government_correspondence', 'title' => 'Stamped copy']);
        $sent = $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval, 'proof_document_id' => $receipt['id'], 'note' => 'Handed in at the counter.'])
            ->assertOk()->json('data');

        self::assertSame('sent', $sent['state']);
        self::assertContains('proof', collect($sent['evidence'])->firstWhere('id', $receipt['id'])['held_as']);
        self::assertSame('document', last($sent['history'])['proof_kind']);
        self::assertNotNull(Approval::query()->withoutGlobalScopes()->findOrFail($approval)->consumed_at);

        $answered = $this->letter($notice);
        self::assertTrue($answered['answered']);
        self::assertSame('answered', $answered['deadline']['position']);
        self::assertNull($answered['severity_inputs']['days_to_deadline']);
        self::assertNotSame('high', $answered['severity']);

        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)
            ->assertStatus(422)->assertJsonPath('problems', ['illegal_transition:sent->sent']);
    }

    /** A list goes on changing after the letter it was for has left, and what left does not. */
    #[Test]
    public function a_letter_that_was_sent_lists_what_was_approved_with_it_and_nothing_found_or_retired_since(): void
    {
        $notice = $this->letterArrives()['id'];
        $finds = function (string $title, int $document) use ($notice): void {
            $list = $this->onLetter($notice, 'requirements', ['title' => $title, 'title_ar' => $title])->assertCreated()->json('data.requirements');
            $item = collect($list)->firstWhere('title', $title)['id'];
            $this->onLetter($notice, 'requirements/'.$item, ['state' => 'satisfied', 'legal_document_id' => $document], method: 'PATCH')->assertOk();
        };
        $licence = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $lease = $this->file($this->pdf(['Lease of the shop']), 'lease.pdf')['id'];
        $finds('Trade licence', $licence);
        $finds('Lease', $lease);

        $reply = $this->onLetter($notice, 'reply')->assertCreated()->json('data.id');
        $this->writes($reply)->assertCreated();
        $asked = $this->putUp($reply);
        $this->decide($asked)->assertOk();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $asked['id']] + self::RECEIPT)->assertOk();

        $accounts = $this->file($this->pdf(['Audited accounts']), 'accounts.pdf')['id'];
        $finds('Accounts', $accounts);
        $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$licence.'/retirement', ['reason' => 'A new one came'])->assertOk();

        $sent = $this->letter($reply);
        self::assertSame([$licence, $lease], array_column($sent['enclosures'], 'id'));
        self::assertSame([[$licence, ['enclosure']], [$lease, ['enclosure']]], array_map(static fn (array $paper): array => [$paper['id'], $paper['held_as']], $sent['evidence']));
        // The letter it answers has all three on its own list.
        self::assertEqualsCanonicalizing([$licence, $lease, $accounts], array_column(
            array_filter($this->letter($notice)['evidence'], static fn (array $paper): bool => in_array('enclosure', $paper['held_as'], true)), 'id',
        ));
    }

    /** The notices read the calendar, so a letter still on it after its answer went out is told of as missed. */
    #[Test]
    public function a_letter_is_on_the_calendar_until_its_answer_was_sent_and_a_reply_never_is(): void
    {
        ['notice' => $notice, 'reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->deadlineConfirmed($notice, '2027-01-21');
        $days = function (string $asked = ''): array {
            $seen = $this->actingAs($this->clerk())
                ->getJson("/api/v1/legal/calendar?entities={$this->cedar->id}&from=2027-01-01&to=2027-03-31&kinds[]=letter{$asked}")
                ->assertOk()->json('data');

            return array_column([...$seen['entries'], ...$seen['undated']], 'is_settled', 'id');
        };

        self::assertSame([$notice => false], $days(), 'an approved reply has answered nobody, and has no day of its own');

        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertOk();

        self::assertSame([], $days());
        self::assertSame([$notice => true], $days('&with_settled=1'));

        // A day on a letter of ours is one the authority has, and not one for us to answer by.
        DB::table('legal_correspondence')->where('id', $reply)
            ->update(['response_due_state' => 'stated', 'response_due_at' => '2027-02-10 00:00:00+00', 'response_due_zone' => 'Asia/Kuwait']);
        self::assertSame([$notice => true], $days('&with_settled=1'));
    }

    #[Test]
    public function the_proof_that_something_was_sent_cannot_be_exchanged_later(): void
    {
        ['reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertOk();

        $this->expectException(QueryException::class);
        DB::table('legal_correspondence_events')->where('legal_correspondence_id', $reply)->where('to_state', 'sent')
            ->update(['proof_reference' => 'Something else']);
    }

    #[Test]
    public function the_payload_moves_with_every_word_and_every_paper(): void
    {
        $reply = $this->openReply();
        $this->writes($reply)->assertCreated();
        $row = fn (): LegalCorrespondence => LegalCorrespondence::query()->withoutLegalEntityScope()->findOrFail($reply);
        $payload = fn (): array => app(CorrespondenceThread::class)->payloadFor($row());
        $this->clerk();

        $before = $payload();
        self::assertSame([], $before['attachments']);

        // One Arabic letter changed, in words the English reader never sees.
        $this->writes($reply, [[
            'kind' => 'statement', 'text' => 'We refer to your letter and will answer it in full.',
            'text_ar' => 'نشير إلى كتابكم وسنجيب عليه كاملا.', 'rests_on' => [['kind' => 'letter']],
        ]])->assertCreated();
        self::assertNotSame($before['text']['sha256'], $payload()['text']['sha256']);

        $licence = $this->file($this->licencePaper(), 'licence.pdf');
        $this->onLetter($reply, '', ['legal_document_id' => $licence['id']], null, 'PATCH')->assertOk();
        self::assertSame([['document_id' => $licence['id'], 'version' => 1, 'sha256' => $licence['sha256']]], $payload()['attachments']);
        self::assertArrayNotHasKey('severity', $payload());
    }

    private function openReply(): int
    {
        return (int) $this->onLetter($this->letterArrives()['id'], 'reply')->assertCreated()->json('data.id');
    }

    /** A bearer token on some device, whose holder has or has not confirmed their password lately. */
    private function deviceOf(User $user, bool $confirmed): string
    {
        $plain = $user->createToken('Test device', ['*'])->plainTextToken;
        PersonalAccessToken::findToken($plain)?->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    /** @param  array<string, mixed>  $body */
    private function fromDevice(string $token, string $uri, array $body): TestResponse
    {
        // The guard remembers the first person it resolved, and one application serves this test.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->postJson($uri, $body);
    }
}
