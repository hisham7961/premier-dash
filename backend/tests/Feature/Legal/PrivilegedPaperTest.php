<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\ObligationJudge;
use App\Jobs\ReadLegalDocument;
use App\Models\AuditLog;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/**
 * What the marker that hides a paper does to everything that rests on the paper.
 *
 * It hides it from readers without the key and from nothing else: its file is kept, read and removed
 * like any other, a status rests on it as before, and it does not leave in an envelope.
 */
final class PrivilegedPaperTest extends TestCase
{
    use HandlesLetters, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handleLetters();
    }

    /* ── Keeping the file ──────────────────────────────────────────────────────────────────── */

    #[Test]
    public function its_file_goes_at_the_end_of_its_retention_and_a_hold_stops_that(): void
    {
        $papers = array_map(fn (string $ends): int => $this->file($this->licencePaper($ends), 'licence.pdf')['id'], ['31/01/2027', '28/02/2027']);
        $this->hides($papers);
        LegalDocument::query()->withoutGlobalScopes()->whereKey($papers)->update(['retain_until' => '2027-01-19']);
        $this->actingAs($this->counsel())->postJson($this->documentsUrl().'/'.$papers[1].'/hold', ['legal_hold' => true, 'reason' => 'The dispute is open'])->assertOk();

        $this->artisan('premier:prune-legal-documents')
            ->expectsOutputToContain('1 file(s) past their retention removed; 1 kept by a legal hold')
            ->assertSuccessful();

        $kept = LegalDocument::query()->withoutGlobalScopes()->whereKey($papers)->orderBy('id')->pluck('bytes_discarded_at', 'id')->all();
        self::assertNotNull($kept[$papers[0]]);
        self::assertNull($kept[$papers[1]]);
    }

    #[Test]
    public function its_file_is_read_again_when_somebody_asks_and_nobody_is_said_to_have_opened_it(): void
    {
        $id = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $this->hides([$id]);
        $counsel = $this->counsel();
        $opened = static fn (): int => AuditLog::query()->where('action', 'legal.document.privileged_read')->count();
        $before = $opened();

        app()->call([new ReadLegalDocument((int) $this->cedar->id, $id, (int) $counsel->id), 'handle']);

        self::assertSame(2, LegalDocumentExtraction::query()->withoutGlobalScopes()->where('legal_document_id', $id)->count());
        self::assertSame($before, $opened());

        // One held to another legal person still finds nothing.
        app()->call([new ReadLegalDocument((int) $this->harbour->id, $id, (int) $counsel->id), 'handle']);
        self::assertSame(2, LegalDocumentExtraction::query()->withoutGlobalScopes()->where('legal_document_id', $id)->count());
    }

    /** It is the keeping of papers that sees them, and never somebody who comes in while it runs. */
    #[Test]
    public function a_reader_resolved_while_papers_are_kept_sees_what_that_reader_may_see(): void
    {
        $id = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $this->hides([$id]);
        $clerk = $this->clerk()->fresh();
        $context = app(LegalEntityContext::class);
        $there = static fn (): bool => LegalDocument::query()->whereKey($id)->exists();

        $context->runUpkeepOf((int) $this->cedar->id, static function () use ($context, $clerk, $there): void {
            self::assertTrue($there());
            $context->runOnly((int) $context->first(), static fn () => self::assertFalse($there(), 'an ordinary pass inside it'));
            self::assertTrue($there());
            $context->resolve($clerk);
            self::assertFalse($there());
        });
        self::assertFalse($there());
        $context->runOnly((int) $this->cedar->id, static fn () => self::assertFalse($there()));
    }

    /* ── What rests on it ──────────────────────────────────────────────────────────────────── */

    #[Test]
    public function a_status_rests_on_it_as_before_whoever_looks(): void
    {
        $paper = $this->file($this->licencePaper(), 'receipt.pdf')['id'];
        $duty = $this->dutyFrom($this->file($this->licencePaper('31/01/2028'), 'licence.pdf')['id']);
        [$evidence, $problems] = app(ObligationRegistry::class)->recordEvidence($duty, [
            'kind' => LegalObligationEvidence::DOCUMENT, 'legal_document_id' => $paper, 'reference' => 'Receipt 7', 'occurred_on' => '2027-01-18',
        ], $this->clerk());
        self::assertSame([], $problems);
        [, $problems] = app(EvidenceRegister::class)->accept($evidence, $this->counsel());
        self::assertSame([], $problems);
        self::assertSame(LegalObligation::COMPLIANT, $duty->fresh()->compliance_status);

        $this->hides([$paper]);
        app(LegalEntityContext::class)->runOnly((int) $this->cedar->id, static fn () => app(ObligationJudge::class)->judge($duty->fresh(), 'schedule'));

        self::assertSame(LegalObligation::COMPLIANT, LegalObligation::query()->withoutGlobalScopes()->find($duty->id)->compliance_status);
        // The clerk is told that it stands, and not which paper it is.
        foreach ([[$this->clerk(), null], [$this->counsel(), $paper]] as [$reader, $number]) {
            $shown = $this->actingAs($reader)->getJson('/api/v1/legal/obligations/'.$duty->id)->assertOk()->json('data.evidence.0');
            self::assertSame(['stands', $number], [$shown['standing']['code'], $shown['legal_document_id']]);
        }
        self::assertSame(0, AuditLog::query()->where('action', 'legal.document.privileged_read')->where('user_id', $this->clerk()->id)->count());
    }

    #[Test]
    public function a_duty_says_in_both_languages_which_paper_it_came_from_and_only_to_who_may_know(): void
    {
        $paper = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $duty = $this->dutyFrom($paper);
        $shown = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/legal/obligations/'.$duty->id)->assertOk()->json('data');

        self::assertSame([
            'en' => "It rests on document {$paper}, which ends on 31 January 2027.",
            'ar' => "يستند إلى المستند رقم {$paper}، وآخر يوم فيه 31 يناير 2027.",
            'link' => "/legal/documents/{$paper}?entity=".$this->cedar->id,
        ], $shown($this->clerk())['came_from']);

        $this->hides([$paper]);
        $clerk = $shown($this->clerk());
        self::assertSame([null, null, null], [$clerk['came_from'], $clerk['due_document_id'], $clerk['manual_provenance']]);
        self::assertSame('Renew a document before it ends', $clerk['manual_title']);
        self::assertSame($paper, $shown($this->counsel())['due_document_id']);
        $listed = $this->actingAs($this->clerk())->getJson('/api/v1/legal/obligations?legal_entity_id='.$this->cedar->id)->assertOk();
        self::assertNull($listed->json('data.0.came_from'));
    }

    /* ── Letters ───────────────────────────────────────────────────────────────────────────── */

    #[Test]
    public function it_does_not_go_out_with_a_letter(): void
    {
        $paper = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $other = $this->file($this->pdf(['Advice of counsel']), 'advice.pdf')['id'];
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data.id');
        $this->writes($reply)->assertCreated();
        $item = $this->onLetter($notice['id'], 'requirements', ['title' => 'Trade licence', 'title_ar' => 'الرخصة التجارية'])->assertCreated()->json('data.requirements.0.id');

        $this->hides([$other]);
        $choose = fn (int $document, User $by): TestResponse => $this->onLetter($notice['id'], 'requirements/'.$item, ['state' => 'satisfied', 'legal_document_id' => $document], $by, 'PATCH');
        $choose($other, $this->counsel())->assertStatus(422)->assertJsonPath('problems', ['privileged:document']);
        $choose($other, $this->clerk())->assertStatus(422)->assertJsonPath('problems', ['unknown:document']);
        $choose($paper, $this->clerk())->assertOk();

        // Marked after it was chosen and the letter was put up.
        $asked = $this->putUp($reply);
        self::assertSame([$paper], array_column($this->letter($reply)['enclosures'], 'id'));
        $this->hides([$paper]);

        foreach ([$this->clerk(), $this->counsel()] as $reader) {
            $letter = $this->letter($reply, $reader);
            self::assertSame([], $letter['enclosures']);
            self::assertFalse($letter['approval']['covers_this_letter']);
            self::assertFalse($this->letter($notice['id'], $reader)['requirements'][0]['is_answered']);
        }
        $this->decide($asked)->assertStatus(422);

        // Lifting the marker, with a reason, is what lets it go.
        $this->actingAs($this->counsel())->postJson($this->documentsUrl().'/'.$paper.'/privilege-lift', ['reason' => 'It is a public licence'])->assertOk();
        self::assertTrue($this->letter($reply)['approval']['covers_this_letter']);
    }

    #[Test]
    public function a_letter_that_is_itself_a_privileged_file_is_not_put_up(): void
    {
        $file = $this->file($this->pdf(['To the Synthetic Tax Office']), 'our-letter.pdf')['id'];
        $letter = $this->letterRecorded(['direction' => 'outgoing', 'received_on' => null, 'legal_document_id' => $file])['id'];
        $this->hides([$file]);

        $this->onLetter($letter, 'approval-request', [], $this->counsel())->assertStatus(422)->assertJsonPath('problems', ['privileged:document']);
        $this->onLetter($letter, 'approval-request')->assertStatus(422)->assertJsonPath('problems', ['unknown:document']);

        // Marked while somebody was being asked: it goes with the letter for nobody, whoever looks.
        $second = $this->file($this->pdf(['To the Synthetic Tax Office, again']), 'our-letter.pdf')['id'];
        $waiting = $this->letterRecorded(['direction' => 'outgoing', 'received_on' => null, 'legal_document_id' => $second])['id'];
        $asked = $this->putUp($waiting);
        $this->hides([$second]);

        foreach ([$this->clerk(), $this->counsel()] as $reader) {
            $seen = $this->letter($waiting, $reader);
            self::assertSame([[], false], [$seen['enclosures'], $seen['approval']['covers_this_letter']]);
        }
        $this->decide($asked)->assertStatus(422);
    }

    /** What went is a matter of record, and marking a paper afterwards does not take it back. */
    #[Test]
    public function a_letter_that_left_before_is_told_as_it_left(): void
    {
        $lease = $this->file($this->pdf(['Lease of the shop, 400 a month']), 'lease.pdf')['id'];
        $notice = $this->letterArrives()['id'];
        $item = $this->onLetter($notice, 'requirements', ['title' => 'Lease', 'title_ar' => 'عقد الإيجار'])->assertCreated()->json('data.requirements.0.id');
        $this->onLetter($notice, 'requirements/'.$item, ['state' => 'satisfied', 'legal_document_id' => $lease], method: 'PATCH')->assertOk();
        $reply = $this->onLetter($notice, 'reply')->assertCreated()->json('data.id');
        $this->writes($reply, [[
            'kind' => 'statement', 'text' => 'The shop is leased for 400 a month.', 'text_ar' => null,
            'rests_on' => [['kind' => 'document', 'document_id' => $lease]],
        ]])->assertCreated();
        $asked = $this->putUp($reply);
        $this->decide($asked)->assertOk();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $asked['id']] + self::RECEIPT)->assertOk();
        $this->hides([$lease]);

        $counsel = $this->letter($reply, $this->counsel());
        self::assertSame([[$lease], true, 0], [
            array_column($counsel['enclosures'], 'id'), $counsel['draft']['paragraphs'][0]['supported'], $counsel['draft']['unsupported'],
        ]);
        $clerk = $this->letter($reply);
        self::assertSame([[], true, [['kind' => 'document', 'withheld' => true]]], [
            $clerk['enclosures'], $clerk['draft']['paragraphs'][0]['supported'], $clerk['draft']['paragraphs'][0]['rests_on'],
        ]);
    }

    #[Test]
    public function what_it_says_is_neither_offered_to_a_reply_nor_accepted_in_one(): void
    {
        $paper = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data.id');
        $offered = fn (): array => array_column($this->onLetter($reply, 'sources', [], $this->counsel(), 'GET')->assertOk()->json('data.documents'), 'id');
        self::assertContains($paper, $offered());

        $this->hides([$paper]);
        self::assertNotContains($paper, $offered());
        $cites = [[
            'kind' => 'statement', 'text' => 'Our licence number is CN-1234567.', 'text_ar' => null,
            'rests_on' => [['kind' => 'document', 'document_id' => $paper]],
        ]];
        self::assertContains('privileged:document', $this->writes($reply, $cites, $this->counsel())->assertStatus(422)->json('problems'));
        self::assertContains('unknown:document', $this->writes($reply, $cites)->assertStatus(422)->json('problems'));
    }

    /** The marker is often put on a paper after somebody has quoted it. */
    #[Test]
    public function a_statement_that_rests_on_one_marked_since_does_not_go_out_until_somebody_writes_it_again(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('legal_documents', 'id'), 90417)");
        $advice = $this->file($this->pdf(['The licence fee was paid on 3 March 2026.']), 'advice.pdf')['id'];
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data.id');
        $this->writes($reply, [[
            'kind' => 'statement', 'text' => 'The licence fee was paid.', 'text_ar' => null,
            'rests_on' => [['kind' => 'document', 'document_id' => $advice]],
        ]])->assertCreated();
        self::assertSame([0, true], [$this->letter($reply)['draft']['unsupported'], $this->letter($reply)['draft']['paragraphs'][0]['supported']]);
        $asked = $this->putUp($reply);
        $this->decide($asked)->assertOk();

        $this->hides([$advice]);

        // The same for whoever looks, and only somebody with the key is told which paper it is.
        foreach ([[$this->clerk(), false], [$this->counsel(), true]] as [$reader, $told]) {
            $letter = $this->letter($reply, $reader);
            $said = $letter['draft']['paragraphs'][0];
            self::assertSame([1, false, ['document_not_for_sending'], false], [
                $letter['draft']['unsupported'], $said['supported'], array_column($said['unsupported_because'], 'why'), $letter['approval']['covers_this_letter'],
            ]);
            self::assertSame($told, str_contains((string) json_encode($letter), (string) $advice));
        }

        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $asked['id']] + self::RECEIPT)
            ->assertStatus(422)->assertJsonPath('problems', ['approval:digest_mismatch']);
        $this->onLetter($reply, 'approval-request')->assertStatus(422)->assertJsonPath('problems', ['not_for_sending:source']);

        // Taken back to be changed, it opens with the same words, and they rest on nothing.
        $again = $this->onLetter($reply, 'revision')->assertSuccessful()->json('data');
        self::assertSame(['The licence fee was paid.', [], ['no_source']], [
            $again['draft']['paragraphs'][0]['text'], $again['draft']['paragraphs'][0]['rests_on'], array_column($again['draft']['paragraphs'][0]['unsupported_because'], 'why'),
        ]);
        $this->putUp($again['id']);
    }

    #[Test]
    public function a_letter_filed_on_one_keeps_its_day_and_gives_its_words_to_nobody_without_the_key(): void
    {
        $letter = $this->letterArrives();
        self::assertStringContainsString('audited financial statements', (string) $letter['requested_action']);
        $this->hides([$letter['legal_document_id']]);

        $seen = $this->letter($letter['id']);
        self::assertNull($seen['requested_action']);
        self::assertStringStartsWith('2027-02-2', (string) $seen['response_due_at']);
        self::assertStringNotContainsString('financial statements for the year', (string) json_encode($seen));

        // Nor does reading the file again put them back, and the paper still says them to whoever may read it.
        app()->call([new ReadLegalDocument((int) $this->cedar->id, (int) $letter['legal_document_id'], null), 'handle']);
        self::assertNull(LegalCorrespondence::query()->withoutGlobalScopes()->find($letter['id'])->requested_action);
        $counsel = $this->letter($letter['id'], $this->counsel());
        self::assertStringContainsString('audited financial statements', (string) json_encode($counsel['paper']['demands']));
    }

    /** Its number is looked for in the whole answer, so a place added later is held to the same. */
    #[Test]
    public function no_answer_about_a_letter_names_the_paper_to_a_reader_without_the_key(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('legal_documents', 'id'), 90417)");
        $proof = $this->file($this->pdf(['Stamped by the front desk']), 'stamp.pdf')['id'];
        $notice = $this->letterArrives(null, ['proof_document_id' => $proof]);
        $item = $this->onLetter($notice['id'], 'requirements', ['title' => 'Trade licence', 'title_ar' => 'الرخصة التجارية'])->json('data.requirements.0.id');
        $licence = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $this->onLetter($notice['id'], 'requirements/'.$item, ['state' => 'satisfied', 'legal_document_id' => $licence], method: 'PATCH')->assertOk();
        $signed = $this->file($this->contractPaper(), 'signed.pdf')['id'];
        $task = $this->onLetter($notice['id'], 'tasks', ['title' => 'Get it signed'])->assertCreated()->json('data.tasks.0.id');
        $this->actingAs($this->clerk())->patchJson('/api/v1/legal/tasks/'.$task, ['state' => 'done', 'completion_document_id' => $signed])->assertOk();
        $papers = [$notice['legal_document_id'], $proof, $licence, $signed];
        $answers = fn (User $reader): string => $this->onLetter($notice['id'], '', [], $reader, 'GET')->assertOk()->getContent()
            .$this->actingAs($reader)->getJson($this->lettersUrl())->assertOk()->getContent()
            .$this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk()->getContent();

        $before = $answers($this->clerk());
        foreach ($papers as $paper) {
            self::assertStringContainsString((string) $paper, $before);
        }

        $this->hides($papers);
        $after = $answers($this->clerk());
        foreach ($papers as $paper) {
            self::assertStringNotContainsString((string) $paper, $after);
        }
        self::assertStringContainsString((string) $licence, $answers($this->counsel()));
        $onTheBoard = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->json('data.*.completion_document_id');
        self::assertSame([[null], [$signed]], [$onTheBoard($this->clerk()), $onTheBoard($this->counsel())]);
    }

    #[Test]
    public function whoever_may_read_it_is_told_that_it_is_privileged_and_why(): void
    {
        $id = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $url = $this->documentsUrl().'/'.$id;
        $this->actingAs($this->counsel())->getJson($url)->assertOk()->assertJsonPath('data.is_privileged', false)->assertJsonPath('data.privilege', null);
        $this->hides([$id]);

        $this->actingAs($this->counsel())->getJson($url)->assertOk()
            ->assertJsonPath('data.is_privileged', true)
            ->assertJsonPath('data.privilege.reason', 'Written by counsel')
            ->assertJsonPath('data.privilege.by', $this->counsel()->name);
        $this->actingAs($this->clerk())->getJson($url)->assertNotFound();
    }

    /** Somebody who holds everything the clerk does, and the key to privileged papers. */
    private function counsel(): User
    {
        return $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_PRIVILEGED,
            Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_MANAGE_SETTINGS,
        ]);
    }

    /** @param  list<int>  $papers */
    private function hides(array $papers): void
    {
        foreach ($papers as $paper) {
            $this->actingAs($this->counsel())->postJson($this->documentsUrl().'/'.$paper.'/privilege', ['reason' => 'Written by counsel'])->assertOk();
        }
    }

    /** The duty to renew a paper, recorded by somebody who stands behind the day it ends on. */
    private function dutyFrom(int $paper): LegalObligation
    {
        $this->cedarFollowsALaw();
        $url = $this->documentsUrl().'/'.$paper;
        $ends = collect($this->actingAs($this->clerk())->getJson($url)->json('data.values'))->firstWhere('kind', 'expires');
        $this->actingAs($this->clerk())->postJson($url.'/values/'.$ends['id'].'/confirmation', ['value_sha256' => $ends['value_sha256']])->assertOk();
        $duty = $this->actingAs($this->clerk())->postJson($url.'/renewal-obligation', ['due_on' => '2027-01-28'])->assertCreated()->json('data.id');

        return LegalObligation::query()->withoutGlobalScopes()->findOrFail($duty);
    }
}
