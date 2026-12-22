<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalDocumentDecision;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntityFact;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * What happens to the file itself: how it is kept, who may have it, and when it goes.
 */
final class DocumentCustodyTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    /** The harmless string every malware scanner agrees to report, split so no scanner reports this file. */
    private const EICAR = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function the_disk_holds_none_of_the_words_and_the_download_returns_the_file_as_it_arrived(): void
    {
        $arrived = $this->licencePaper();
        $filed = $this->file($arrived, 'licence.pdf');
        $stored = AiAttachment::query()->sole();
        $onDisk = (string) Storage::disk('local')->get((string) $stored->path);

        self::assertStringContainsString('CN-1234567', $arrived);
        self::assertStringNotContainsString('CN-1234567', $onDisk);
        self::assertStringNotContainsString('%PDF', $onDisk);
        self::assertTrue($filed['encrypted_at_rest']);

        $response = $this->actingAs($this->clerk())->get($this->documentsUrl().'/'.$filed['id'].'/download')->assertOk();

        self::assertSame($arrived, $response->streamedContent());
        self::assertSame(hash('sha256', $arrived), $filed['sha256']);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function a_sealed_file_that_was_tampered_with_is_refused_by_name_and_reported_once(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $path = (string) AiAttachment::query()->sole()->path;

        Storage::disk('local')->put($path, substr_replace((string) Storage::disk('local')->get($path), 'AAAA', 40, 4));

        $this->actingAs($this->clerk())
            ->getJson($this->documentsUrl().'/'.$filed['id'].'/download')
            ->assertStatus(409)
            ->assertJsonPath('problems', ['integrity:seal_broken']);

        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.integrity_failed')->count());
        self::assertSame(0, AuditLog::query()->where('action', 'legal.document.downloaded')->count());
    }

    #[Test]
    public function a_file_nobody_scanned_is_never_called_safe(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');

        self::assertSame('not_scanned', $filed['scan_state']);
        self::assertSame('not_scanned', $filed['file']['scan']['state']);
        self::assertStringContainsString('was not scanned', $filed['file']['scan']['sentence']);
        self::assertNull($filed['file']['scan']['engine']);
    }

    #[Test]
    public function a_file_a_scanner_objects_to_is_kept_aside_unread_and_undeliverable(): void
    {
        $this->connectAScanner();

        $filed = $this->file(self::EICAR, 'invoice.txt', ['classification' => 'contract', 'title' => 'Supply terms']);
        $stored = AiAttachment::query()->sole();

        self::assertSame('quarantined', $filed['scan_state']);
        self::assertSame('test-scanner', $filed['file']['scan']['engine']);
        self::assertStringContainsString('cannot be opened or downloaded', $filed['file']['sentence']);
        self::assertNull($stored->text);
        self::assertSame(0, LegalDocumentExtraction::query()->count(), 'nothing was read out of it');
        self::assertSame(0, LegalEntityFact::query()->whereNotNull('legal_document_id')->count());

        $this->actingAs($this->clerk())
            ->getJson($this->documentsUrl().'/'.$filed['id'].'/download')
            ->assertStatus(409)
            ->assertJsonPath('problems', ['quarantined:file']);

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$filed['id'].'/readings')
            ->assertStatus(422)
            ->assertJsonPath('problems', ['quarantined:file']);

        // Said in Arabic as well, by the same class.
        $arabic = $this->actingAs($this->clerk())
            ->withHeader('X-Locale', 'ar')
            ->getJson($this->documentsUrl().'/'.$filed['id'])
            ->json('data.file.sentence');
        self::assertStringContainsString('البرمجيات الخبيثة', (string) $arabic);
    }

    #[Test]
    public function a_file_a_scanner_passed_says_which_scanner_and_when(): void
    {
        $this->connectAScanner();
        $filed = $this->file($this->licencePaper(), 'licence.pdf');

        self::assertSame('clean', $filed['scan_state']);
        self::assertStringContainsString('test-scanner found nothing', $filed['file']['scan']['sentence']);
        self::assertNotNull($filed['file']['scan']['at']);
    }

    #[Test]
    public function the_same_file_sent_twice_is_pointed_out_before_it_is_filed_again(): void
    {
        $first = $this->file($this->licencePaper(), 'licence.pdf', ['title' => 'Trade licence']);

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl(), ['file' => $this->paper($this->licencePaper(), 'copy of licence.pdf')])
            ->assertStatus(409)
            ->assertJsonPath('problems', ['duplicate:file'])
            ->assertJsonPath('same_file_as.0.id', $first['id']);

        self::assertSame(1, AiAttachment::query()->count(), 'and nothing was stored');

        $second = $this->file($this->licencePaper(), 'copy.pdf', ['allow_duplicate' => true]);

        self::assertSame([$first['id']], array_column($second['same_file_as'], 'id'));
    }

    #[Test]
    public function a_duplicate_the_reader_cannot_reach_is_not_mentioned(): void
    {
        $first = $this->file($this->licencePaper(), 'licence.pdf');

        // The file came in under a company this reader does not hold, on an entity they do.
        DB::table('ai_attachments')->update(['company_ids' => json_encode([(int) $this->harbourBooks->id])]);

        $second = $this->file($this->licencePaper(), 'licence.pdf');

        self::assertNotSame($first['id'], $second['id']);
        self::assertSame([], $second['same_file_as']);
    }

    #[Test]
    public function a_new_version_that_is_the_same_file_is_refused(): void
    {
        $first = $this->file($this->licencePaper(), 'licence.pdf');

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl(), ['file' => $this->paper($this->licencePaper(), 'licence.pdf'), 'supersedes_id' => $first['id']])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['duplicate:same_file_as_current']);

        self::assertSame(1, AiAttachment::query()->count());
        self::assertSame(1, count(Storage::disk('local')->allFiles()), 'the refused copy left no file behind');
    }

    #[Test]
    public function every_version_is_listed_from_whichever_one_was_opened_and_each_still_downloads(): void
    {
        $one = $this->file($this->licencePaper('31/01/2027'), 'a.pdf');
        $two = $this->file($this->licencePaper('31/01/2028'), 'b.pdf', ['supersedes_id' => $one['id']]);
        $three = $this->file($this->licencePaper('31/01/2029'), 'c.pdf', ['supersedes_id' => $two['id']]);

        foreach ([$one, $two, $three] as $opened) {
            $chain = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$opened['id'])->json('data.version_chain');
            self::assertSame([$one['id'], $two['id'], $three['id']], array_column($chain, 'id'));
            self::assertSame([1, 2, 3], array_column($chain, 'version'));
        }

        $old = $this->actingAs($this->clerk())->get($this->documentsUrl().'/'.$one['id'].'/download')->assertOk();
        self::assertSame($this->licencePaper('31/01/2027'), $old->streamedContent());
    }

    #[Test]
    public function an_original_cannot_be_repointed_even_by_a_bare_update(): void
    {
        $this->file($this->licencePaper(), 'licence.pdf');

        foreach (['sha256' => str_repeat('0', 64), 'path' => 'legal-documents/elsewhere.pdf'] as $column => $value) {
            try {
                DB::transaction(static fn () => DB::table('ai_attachments')->update([$column => $value]));
                self::fail($column.' was rewritten');
            } catch (QueryException $e) {
                self::assertStringContainsString('immutable', $e->getMessage());
            }
        }
    }

    #[Test]
    public function the_nightly_purge_removes_the_file_and_the_words_and_keeps_the_record(): void
    {
        [$expired, $held, $kept] = $this->threeWithRetention();

        $this->artisan('premier:prune-legal-documents')
            ->expectsOutputToContain('1 file(s) past their retention removed; 1 kept by a legal hold, 0 for a letter still open.')
            ->assertSuccessful();

        $gone = $this->reload($expired);
        self::assertNotNull($gone->bytes_discarded_at);
        self::assertNull($gone->attachment->path);
        self::assertSame(64, strlen((string) $gone->attachment->sha256), 'what the file hashed to is still on record');
        self::assertNull($gone->latestExtraction->text);
        self::assertNotNull($gone->latestExtraction->text_discarded_at);
        self::assertSame(0, $gone->values->where('provenance', 'ai_proposed')->count(), 'copies of its lines went with it');
        self::assertSame(1, $gone->values->where('provenance', 'verified')->count(), 'what a person confirmed stays');
        self::assertNull($gone->values->first()->quote);

        foreach ([$held, $kept] as $survivor) {
            self::assertTrue(Storage::disk('local')->exists((string) $this->reload($survivor)->attachment->path));
            self::assertNotNull($this->reload($survivor)->latestExtraction->text);
        }

        $this->actingAs($this->clerk())
            ->getJson($this->documentsUrl().'/'.$expired.'/download')
            ->assertStatus(409)
            ->assertJsonPath('problems', ['integrity:bytes_discarded']);

        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.bytes_discarded')->count());
        self::assertSame(0, AuditLog::query()->where('action', 'legal.document.integrity_failed')->count(), 'retention is not a finding');
    }

    /**
     * Once the words are gone there is nothing to check a finding against. One left behind would be
     * counted as waiting for a person for ever, with buttons that every press refuses.
     */
    #[Test]
    public function what_nobody_settled_goes_with_the_file_and_asks_nothing_of_anybody(): void
    {
        $filed = $this->file($this->contractPaper(), 'contract.pdf', ['classification' => DocumentCategory::CONTRACT]);
        $url = $this->documentsUrl().'/'.$filed['id'];
        $found = collect($filed['clauses'])->where('found', true);
        $settled = $found->first();
        self::assertGreaterThan(1, $found->count());

        $this->actingAs($this->clerk())->postJson($url.'/clauses/'.$settled['id'].'/review', ['confirmed' => true, 'note' => 'Read with counsel'])->assertOk();
        DB::table('legal_documents')->update(['retain_until' => now()->subDays(3)->toDateString()]);
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();

        $gone = $this->actingAs($this->clerk())->getJson($url)->assertOk()->json('data');
        self::assertSame([[$settled['id'], null, 'Read with counsel']], collect($gone['clauses'])->where('found', true)
            ->map(static fn (array $clause): array => [$clause['id'], $clause['quote'], $clause['review_note']])->values()->all());
        self::assertSame(
            collect($filed['clauses'])->where('found', false)->pluck('clause')->all(),
            collect($gone['clauses'])->where('found', false)->pluck('clause')->all(),
            'that a clause was looked for and not found is no copy of the file',
        );
        self::assertSame([], $gone['values']);

        $list = $this->actingAs($this->clerk())->getJson($this->documentsUrl())->assertOk();
        self::assertSame([0, 0], [$list->json('data.0.to_check'), $list->json('meta.summary.awaiting_review')]);
    }

    #[Test]
    public function a_kind_that_was_only_suggested_is_not_asked_about_once_the_file_is_gone(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $waiting = fn (): array => array_map(
            fn (string $path): mixed => $this->actingAs($this->clerk())->getJson($this->documentsUrl().'?awaiting_review=1')->assertOk()->json($path),
            ['meta.total', 'meta.summary.awaiting_review'],
        );
        self::assertTrue($filed['classification_is_suggested']);
        self::assertSame([1, 1], $waiting());

        DB::table('legal_documents')->update(['retain_until' => now()->subDays(3)->toDateString()]);
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();

        self::assertSame([0, 0], $waiting(), 'there is nothing left to check it against');

        // What it was taken for stays on the record, still as a suggestion.
        $gone = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$filed['id'])->assertOk()->json('data');
        self::assertSame([DocumentCategory::COMMERCIAL_LICENCE, true], [$gone['classification'], $gone['classification_is_suggested']]);
        self::assertSame(0, $this->actingAs($this->clerk())->getJson($this->documentsUrl())->json('data.0.to_check'));
    }

    #[Test]
    public function a_file_that_was_removed_is_said_to_be_gone_and_is_not_described_as_if_it_were_here(): void
    {
        [$expired, $held] = $this->threeWithRetention();
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();

        $gone = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$expired)->assertOk()->json('data');
        self::assertSame(['removed', false, null, []], [$gone['file']['state'], $gone['file']['readable'], $gone['file']['scan'], $gone['file']['warnings']]);
        self::assertStringContainsString('went with it', $gone['file']['sentence']);
        self::assertNull($gone['encrypted_at_rest'], 'nothing is stored, sealed or otherwise');
        self::assertNull($gone['removal_waits_for']);
        self::assertSame([null, null], [$gone['expires_on'], $gone['expiry_provenance']], 'an end date nobody confirmed went with the page it was on');

        $here = $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$held)->assertOk()->json('data');
        self::assertSame(['extracted', true, 'not_scanned'], [$here['file']['state'], $here['file']['readable'], $here['file']['scan']['state']]);
        self::assertTrue($here['encrypted_at_rest']);
        self::assertSame('hold', $here['removal_waits_for'], 'its day has passed, and only the hold keeps it');
        self::assertSame(['2028-01-31', 'ai_proposed'], [$here['expires_on'], $here['expiry_provenance']]);
    }

    /** "Nothing removes the file while the hold is in place", beside a file removed last night. */
    #[Test]
    public function a_hold_is_not_placed_on_a_file_that_is_already_gone(): void
    {
        [$expired] = $this->threeWithRetention();
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$expired.'/hold', ['legal_hold' => true, 'reason' => 'A dispute is open'])
            ->assertStatus(422)
            ->assertJsonPath('problems', ['hold:file_gone']);

        self::assertFalse($this->reload($expired)->legal_hold);
        self::assertSame(0, LegalDocumentDecision::query()->withoutLegalEntityScope()->where('legal_document_id', $expired)->count());
        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.hold_placed')->count(), 'only the one that was placed in time');
    }

    #[Test]
    public function a_dry_run_says_what_would_go_and_removes_nothing(): void
    {
        [$expired] = $this->threeWithRetention();

        $this->artisan('premier:prune-legal-documents', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] 1 file(s) past their retention would be removed; 1 kept by a legal hold, 0 for a letter still open.')
            ->assertSuccessful();

        self::assertNotNull($this->reload($expired)->attachment->path);
    }

    #[Test]
    public function a_file_is_kept_through_the_whole_of_its_last_day_where_the_business_is(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        DB::table('legal_documents')->update(['retain_until' => '2026-12-31']);

        // Midnight has passed in London. In Kuwait it is three in the morning of the next day.
        $this->travelTo('2026-12-31T20:59:00Z');
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();
        self::assertNull($this->reload($filed['id'])->bytes_discarded_at);

        $this->travelTo('2026-12-31T21:00:00Z');
        $this->artisan('premier:prune-legal-documents')->assertSuccessful();
        self::assertNotNull($this->reload($filed['id'])->bytes_discarded_at);
    }

    #[Test]
    public function a_hold_is_kept_by_the_database_and_by_the_file_itself(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $this->hold($filed['id'], true);

        $document = $this->reload($filed['id']);
        $path = (string) $document->attachment->path;

        $refusals = [
            'delete the document' => static fn () => DB::table('legal_documents')->where('id', $document->id)->delete(),
            'delete the file row' => static fn () => DB::table('ai_attachments')->where('id', $document->ai_attachment_id)->delete(),
            'forget the path' => static fn () => DB::table('ai_attachments')->where('id', $document->ai_attachment_id)->update(['path' => null]),
            'take the words' => static fn () => DB::table('legal_document_extractions')->update(['text' => null, 'text_discarded_at' => now()]),
        ];

        foreach ($refusals as $what => $act) {
            try {
                DB::transaction($act);
                self::fail('a held document let somebody '.$what);
            } catch (QueryException $e) {
                self::assertStringContainsString('hold', $e->getMessage(), $what);
            }
        }

        try {
            $document->attachment->discard();
            self::fail('the model removed a held file');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('legal hold', $e->getMessage());
        }

        self::assertTrue(Storage::disk('local')->exists($path));
    }

    /**
     * Each reason was asked for in a dialog. One was then written on the trail alone, one was dropped,
     * and one was erased by the decision after it.
     */
    #[Test]
    public function why_a_document_was_held_let_go_of_or_retired_stays_with_it_and_off_the_trail(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $url = $this->documentsUrl().'/'.$filed['id'];
        $clerk = $this->clerk();
        $decide = function (string $act, array $body) use ($clerk, $url): TestResponse {
            $this->travel(1)->days();

            return $this->actingAs($clerk)->postJson($url.'/'.$act, $body);
        };

        $decide('hold', ['legal_hold' => true, 'reason' => 'An objection to an assessment'])->assertOk()
            ->assertJsonPath('data.past_holds', [])->assertJsonPath('data.retirement', null);

        // Another matter takes the place of the first. Nobody lifted that one.
        $decide('hold', ['legal_hold' => true, 'reason' => 'A claim by a former supplier'])->assertOk()
            ->assertJsonPath('data.legal_hold_reason', 'A claim by a former supplier')
            ->assertJsonPath('data.past_holds.0.placed.reason', 'An objection to an assessment')
            ->assertJsonPath('data.past_holds.0.lifted', null);

        $decide('hold', ['legal_hold' => false])->assertStatus(422)->assertJsonPath('problems', ['required:reason']);
        self::assertTrue((bool) $this->reload($filed['id'])->legal_hold);

        $decide('hold', ['legal_hold' => false, 'reason' => 'Both matters were settled'])->assertOk();
        // Asked again of a document that is not held: nothing happened, so nothing says it did.
        $decide('hold', ['legal_hold' => false, 'reason' => 'Lifted a second time'])->assertOk();
        // The one that stands is on the document, and is not among those that ended.
        $decide('hold', ['legal_hold' => true, 'reason' => 'An inspection was announced'])->assertOk()->assertJsonCount(2, 'data.past_holds');
        $decide('retirement', ['reason' => 'The branch was closed'])->assertOk();

        $shown = $this->actingAs($clerk)->getJson($url)->assertOk()->json('data');
        self::assertSame(
            [['A claim by a former supplier', 'Both matters were settled'], ['An objection to an assessment', null]],
            array_map(static fn (array $hold): array => [$hold['placed']['reason'], $hold['lifted']['reason'] ?? null], $shown['past_holds']),
        );
        // The first ended the moment the second was placed.
        self::assertSame(
            [$shown['past_holds'][0]['lifted']['at'], $shown['past_holds'][0]['placed']['at']],
            array_column($shown['past_holds'], 'ended_at'),
        );
        self::assertSame(
            ['by' => $clerk->name, 'reason' => 'The branch was closed', 'reason_withheld' => false],
            array_diff_key($shown['retirement'], ['at' => true]),
        );

        // A reason usually names a dispute, so it goes to whoever may see who a paper names.
        $seen = $this->actingAs($this->onlooker())->getJson($url)->assertOk()->json('data');
        foreach ([$seen['retirement'], $seen['past_holds'][0]['placed'], $seen['past_holds'][0]['lifted']] as $decision) {
            self::assertSame([$clerk->name, null, true], [$decision['by'], $decision['reason'], $decision['reason_withheld']]);
        }

        $trail = AuditLog::query()->where('subject_type', LegalDocument::class)->get(['action', 'changes', 'context']);
        self::assertSame(1, $trail->where('action', 'legal.document.hold_lifted')->count());
        foreach (LegalDocumentDecision::query()->withoutLegalEntityScope()->pluck('reason') as $reason) {
            self::assertStringNotContainsString((string) $reason, $trail->toJson(JSON_UNESCAPED_UNICODE));
        }
    }

    #[Test]
    public function whoever_decided_something_about_a_document_is_named_after_their_account_is_closed(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $url = $this->documentsUrl().'/'.$filed['id'];
        $number = collect($filed['values'])->firstWhere('kind', 'licence');
        $clerk = $this->clerk();

        $this->actingAs($clerk)->postJson($url.'/values/'.$number['id'].'/confirmation', ['value_sha256' => $number['value_sha256']])->assertOk();
        $this->hold($filed['id'], true);
        $this->hold($filed['id'], false);
        $this->hold($filed['id'], true);
        $clerk->delete();

        $seen = $this->actingAs($this->onlooker())->getJson($url)->assertOk()->json('data');
        self::assertSame(
            array_fill(0, 4, $clerk->name),
            [$seen['legal_hold_by'], $seen['past_holds'][0]['placed']['by'], $seen['past_holds'][0]['lifted']['by'], collect($seen['values'])->firstWhere('state', 'confirmed')['decided_by']],
        );
    }

    #[Test]
    public function why_a_document_was_held_cannot_be_written_over_afterwards(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $this->hold($filed['id'], true);

        foreach ([['reason' => 'Something else'], ['decision' => 'retired'], ['decided_at' => now()->subYear()], ['decided_by' => $this->onlooker()->id]] as $change) {
            try {
                DB::transaction(static fn () => DB::table('legal_document_decisions')->update($change));
                self::fail('a recorded decision let somebody change its '.array_key_first($change));
            } catch (QueryException $e) {
                self::assertStringContainsString('stays as it was recorded', $e->getMessage());
            }
        }

        // The account may be closed. What it decided stays, without a name.
        DB::table('legal_document_decisions')->update(['decided_by' => null]);
        self::assertSame(['A dispute is open', null], array_values((array) DB::table('legal_document_decisions')->first(['reason', 'decided_by'])));
    }

    /** A document retired before there was anywhere to keep the reason has it on the trail. */
    #[Test]
    public function what_the_trail_said_before_is_brought_to_the_document(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $held = $this->file($this->licencePaper('31/01/2029'), 'other.pdf');
        $this->hold($held['id'], true);
        $clerk = $this->clerk();

        $table = require database_path('migrations/2027_02_06_095000_why_a_document_was_held_or_retired_stays_with_it.php');
        $table->down();

        foreach (['hold_placed' => 'An old dispute', 'hold_lifted' => null, 'retired' => 'Closed last year'] as $act => $reason) {
            app(AuditLogger::class)->log('legal.document.'.$act, $this->reload($filed['id']), [], ['reason' => $reason], $clerk);
        }
        DB::table('legal_documents')->where('id', $filed['id'])->update(['state' => LegalDocument::RETIRED]);
        $table->up();

        $shown = $this->actingAs($clerk)->getJson($this->documentsUrl().'/'.$filed['id'])->assertOk()->json('data');
        self::assertSame([$clerk->name, 'Closed last year'], [$shown['retirement']['by'], $shown['retirement']['reason']]);
        self::assertSame(['An old dispute', null, false], [
            $shown['past_holds'][0]['placed']['reason'], $shown['past_holds'][0]['lifted']['reason'], $shown['past_holds'][0]['lifted']['reason_withheld'],
        ]);

        // The trail did not repeat this one. The document still says it, while the hold stands.
        $this->actingAs($clerk)->postJson($this->documentsUrl().'/'.$held['id'].'/hold', ['legal_hold' => false, 'reason' => 'Settled'])->assertOk()
            ->assertJsonPath('data.past_holds.0.placed.reason', 'A dispute is open')
            ->assertJsonPath('data.past_holds.0.lifted.reason', 'Settled');
    }

    #[Test]
    public function a_hold_costs_the_authority_the_grants_screen_says_it_does(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $uploader = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);

        foreach (['hold' => ['legal_hold' => true, 'reason' => 'x'], 'retention' => ['retain_until' => '2030-01-01']] as $act => $body) {
            $this->actingAs($uploader)->postJson($this->documentsUrl().'/'.$filed['id'].'/'.$act, $body)->assertForbidden();
        }
    }

    #[Test]
    public function somebody_refused_the_words_of_a_paper_is_refused_the_file_they_are_in(): void
    {
        $filed = $this->file($this->contractPaper(), 'agreement.pdf', ['classification' => DocumentCategory::CONTRACT]);
        $url = $this->documentsUrl().'/'.$filed['id'];
        self::assertTrue($filed['may_download']);

        // They may file papers, and may not see who a paper names.
        $files = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $shown = $this->actingAs($files)->getJson($url)->assertOk()->json('data');
        self::assertSame([true, false], [$shown['masked'], $shown['may_download']]);

        $answer = $this->actingAs($files)->getJson($url.'/download')->assertForbidden()->assertJsonPath('problems', ['withheld:file']);
        self::assertStringNotContainsString('agreement', (string) $answer->getContent());
        self::assertSame(0, AuditLog::query()->where('action', 'legal.document.downloaded')->count());

        // Seeing the names without the authority to take papers out is not enough either.
        $sees = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        self::assertFalse($this->actingAs($sees)->getJson($url)->assertOk()->json('data.may_download'));
        $this->actingAs($sees)->getJson($url.'/download')->assertForbidden();
    }

    #[Test]
    public function a_reader_who_may_not_see_parties_is_told_a_paper_is_held_and_not_why(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $this->hold($filed['id'], true);
        $url = $this->documentsUrl().'/'.$filed['id'];

        $shown = $this->actingAs($this->onlooker())->getJson($url)->assertOk()->json('data');
        self::assertSame([true, true], [$shown['legal_hold'], $shown['legal_hold_reason_withheld']]);
        self::assertStringNotContainsString('dispute', (string) json_encode($shown));

        $clerk = $this->actingAs($this->clerk())->getJson($url)->assertOk()->json('data');
        self::assertSame(['A dispute is open', false], [$clerk['legal_hold_reason'], $clerk['legal_hold_reason_withheld']]);
    }

    #[Test]
    public function a_retention_date_has_to_be_ahead_and_a_retired_document_keeps_its_file(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $url = $this->documentsUrl().'/'.$filed['id'];

        $this->actingAs($this->clerk())->postJson($url.'/retention', ['retain_until' => '1927-01-01'])
            ->assertStatus(422)->assertJsonPath('problems', ['not_ahead:retain_until']);

        $this->actingAs($this->clerk())->postJson($url.'/retention', ['retain_until' => now()->addYears(5)->toDateString()])
            ->assertOk()->assertJsonPath('data.retain_until', now()->addYears(5)->toDateString());

        $this->actingAs($this->clerk())->postJson($url.'/retirement', ['reason' => 'Replaced by the new branch licence'])
            ->assertOk()->assertJsonPath('data.state', LegalDocument::RETIRED);

        $this->actingAs($this->clerk())->get($url.'/download')->assertOk();
    }

    #[Test]
    public function a_file_from_a_company_since_lost_is_withheld_on_every_route_and_says_so(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['title' => 'Named after somebody']);
        DB::table('ai_attachments')->update(['company_ids' => json_encode([(int) $this->cedarBooks->id, (int) $this->harbourBooks->id])]);
        $url = $this->documentsUrl().'/'.$filed['id'];

        foreach ([['get', $url, []], ['get', $url.'/download', []], ['patch', $url, ['title' => 'x']],
            ['post', $url.'/readings', []], ['post', $url.'/hold', ['legal_hold' => true, 'reason' => 'x']]] as [$verb, $to, $body]) {
            $answer = $this->actingAs($this->clerk())->json(strtoupper($verb), $to, $body)->assertForbidden();
            $answer->assertJsonPath('data.withheld', true)->assertJsonPath('data.reason', 'This document belongs to a company you no longer reach.');
            self::assertStringNotContainsString('Named after somebody', (string) $answer->getContent());
        }
    }

    #[Test]
    public function opening_a_document_twice_in_a_row_is_one_viewing_and_everything_done_to_it_is_listed(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $url = $this->documentsUrl().'/'.$filed['id'];

        $this->actingAs($this->clerk())->getJson($url)->assertOk();
        $this->actingAs($this->clerk())->getJson($url)->assertOk();
        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.viewed')->count());

        $this->travel(11)->minutes();
        $this->actingAs($this->clerk())->patchJson($url, ['classification' => 'contract'])->assertOk();
        $this->hold($filed['id'], true);
        $this->hold($filed['id'], false);
        $this->actingAs($this->clerk())->postJson($url.'/retirement', ['reason' => 'x'])->assertOk();

        $acts = array_column($this->actingAs($this->clerk())->getJson($url)->json('data.access_history'), 'action');

        self::assertEqualsCanonicalizing([
            'legal.document.recorded', 'legal.document.read', 'legal.document.viewed', 'legal.document.viewed',
            'legal.document.classified', 'legal.document.hold_placed', 'legal.document.hold_lifted', 'legal.document.retired',
        ], $acts);

        // Every one of them names the company the entity's books are in.
        self::assertSame(
            [(int) $this->cedarBooks->id],
            AuditLog::query()->where('subject_type', LegalDocument::class)->distinct()->pluck('company_id')->map(intval(...))->all(),
        );
    }

    /** @return array{0: int, 1: int, 2: int} an expired one, an expired one on hold, and one still to be kept */
    private function threeWithRetention(): array
    {
        $expired = $this->file($this->licencePaper('31/01/2027'), 'a.pdf');
        $held = $this->file($this->licencePaper('31/01/2028'), 'b.pdf');
        $kept = $this->file($this->licencePaper('31/01/2029'), 'c.pdf');

        $number = collect($expired['values'])->firstWhere('kind', 'licence');
        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$expired['id'].'/values/'.$number['id'].'/confirmation', ['value_sha256' => $number['value_sha256']])
            ->assertOk();

        $this->hold($held['id'], true);
        DB::table('legal_documents')->whereIn('id', [$expired['id'], $held['id']])->update(['retain_until' => now()->subDays(3)->toDateString()]);
        DB::table('legal_documents')->where('id', $kept['id'])->update(['retain_until' => now()->addDays(3)->toDateString()]);

        return [$expired['id'], $held['id'], $kept['id']];
    }

    private function hold(int $id, bool $on): void
    {
        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$id.'/hold', ['legal_hold' => $on, 'reason' => 'A dispute is open'])
            ->assertOk();
    }

    private function reload(int $id): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->with(['attachment', 'latestExtraction', 'values'])->findOrFail($id);
    }

    #[Test]
    public function the_register_asks_about_the_hold_with_the_row_locked(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf');
        $this->clerk();
        $stale = LegalDocument::query()->findOrFail($filed['id']);
        DB::table('legal_documents')->update(['retain_until' => now()->subDay()->toDateString()]);
        $stale->refresh();

        // Placed after this copy of the row was read, as it would be while a purge works its way down.
        $this->hold($filed['id'], true);
        self::assertFalse((bool) $stale->legal_hold, 'the copy in hand does not know');

        [$pruned, $problems] = app(DocumentRegister::class)->discardBytes($stale);

        self::assertNull($pruned);
        self::assertSame(['hold:set'], $problems);
    }
}
