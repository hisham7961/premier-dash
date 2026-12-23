<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Reporting\RequiresPdfToolchain;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * The files that leave a room, read back as whoever is sent one could read them: what is written on
 * them, how one is known again, and what a copy with passages taken out no longer holds.
 */
final class DataRoomCopiesTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use RequiresPdfToolchain;
    use SignsInAfresh;

    private const RUNS_THE_ROOMS = [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
    ];

    private User $manager;

    private LegalDocument $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->manager = $this->person(self::RUNS_THE_ROOMS);
        $this->agreement = $this->filed($this->contractPaper(), 'agreement.pdf', ['title' => 'Agreement', 'title_ar' => 'اتفاقية']);
    }

    // ── The stamp ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_page_says_who_the_copy_was_given_to_what_for_and_when(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $this->travelTo(CarbonImmutable::parse('2026-11-05 09:30', 'Asia/Kuwait'));
        [, $kept, , $secret] = $this->roomBehindALink($this->agreement);

        $copy = $this->served($this->guest($secret, 'GET', '/documents/'.$kept->id)->assertHeader('Content-Type', 'application/pdf'));
        $pages = $this->pagesOf($copy);

        self::assertCount(2, $pages);
        self::assertStringContainsString('DISTRIBUTION AGREEMENT', $pages[0]);
        self::assertStringContainsString('Duties of the Distributor', $pages[1]);

        foreach ($pages as $page) {
            self::assertStringContainsString('Copy given to R. Cobble, Cobble Bank. For: To consider a loan. 2026-11-05 09:30 (Asia/Kuwait)', $page);
            self::assertStringContainsString(self::letters('نسخة'), self::letters($page));
        }

        // The file as it was filed is nowhere inside this one, for somebody to cut the stamp off.
        self::assertStringNotContainsString($this->contractPaper(), $copy);
    }

    #[Test]
    public function a_name_stands_as_it_was_typed_whatever_is_in_it(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $recipient = 'O\'Neill & "Sons" \\ </bdi><b>Ltd';
        [, $kept, , $secret] = $this->roomBehindALink($this->agreement, ['recipient' => $recipient], link: ['holder' => 'Rana "the reader" \\ Cobble']);

        foreach ($this->pagesOf($this->served($this->guest($secret, 'GET', '/documents/'.$kept->id))) as $page) {
            self::assertStringContainsString('Copy given to Rana "the reader" \\ Cobble, '.$recipient.'. For: To consider a loan.', $page);
        }
    }

    /** What is no PDF is made into one, because a stamp needs a page to stand on. */
    #[Test]
    public function a_picture_and_a_plain_text_carry_it_as_well(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $papers = [
            $this->filed($this->png(), 'stamp.png', ['title' => 'A picture']),
            $this->filed("A letter\nto somebody", 'letter.txt', ['title' => 'A letter']),
        ];

        foreach ($papers as $paper) {
            [, $kept, , $secret] = $this->roomBehindALink($paper);
            $pages = $this->pagesOf($this->served($this->guest($secret, 'GET', '/documents/'.$kept->id)));
            self::assertCount(1, $pages);
            self::assertStringContainsString('Copy given to R. Cobble, Cobble Bank.', $pages[0]);
        }

        self::assertStringContainsString('to somebody', $pages[0]);
    }

    // ── A copy that is met again ──────────────────────────────────────────────────────

    #[Test]
    public function a_copy_is_counted_written_down_and_known_again(): void
    {
        $this->requireHeadlessBrowser();
        [$room, $kept, , $secret] = $this->roomBehindALink($this->agreement, paper: ['download_limit' => 1]);
        $where = '/documents/'.$kept->id;

        $opened = $this->guest($secret, 'GET', $where);
        $read = $this->served($opened);
        self::assertStringStartsWith('inline;', (string) $opened->headers->get('Content-Disposition'));
        self::assertSame(0, $this->copiesTaken($kept));

        $given = $this->guest($secret, 'POST', $where.'/copy');
        $taken = $this->served($given);
        self::assertStringStartsWith('attachment;', (string) $given->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $given->headers->get('Cache-Control'));
        self::assertSame(['nosniff', 'nosniff'], [$opened->headers->get('X-Content-Type-Options'), $given->headers->get('X-Content-Type-Options')]);
        self::assertSame(1, $this->copiesTaken($kept));
        $this->guest($secret, 'POST', $where.'/copy')->assertForbidden()->assertJsonPath('error', 'allowance_used');
        self::assertSame(1, $this->copiesTaken($kept));

        // Each carries its own stamp, so the digest of one says which it is.
        self::assertNotSame(hash('sha256', $read), hash('sha256', $taken));
        self::assertSame(
            [RoomGuests::VIEWED => hash('sha256', $read), RoomGuests::DOWNLOADED => hash('sha256', $taken)],
            AuditLog::query()->whereIn('action', [RoomGuests::VIEWED, RoomGuests::DOWNLOADED])->orderBy('id')->get()->mapWithKeys(static fn (AuditLog $line): array => [$line->action => $line->context['copy_sha256']])->all(),
        );

        $says = fn (string $bytes): array => $this->callAs($this->manager, 'GET', $this->entity('/data-rooms/'.$room->id.'/proof?sha256='.strtoupper(hash('sha256', $bytes))))->assertOk()->json('data.asked_about');
        self::assertSame(['left_by', 'R. Cobble', true], [$says($taken)['says']['key'], $says($taken)['through'], $says($taken)['taken_away']]);
        self::assertFalse($says($read)['taken_away']);
        self::assertSame('is_the_original', $says($this->contractPaper())['says']['key']);
        // One letter more, and it is no copy of this room.
        self::assertSame('unknown', $says($taken.' ')['says']['key']);
    }

    #[Test]
    public function a_room_goes_on_giving_the_version_that_was_put_in_it(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        [$room, $kept, , $secret] = $this->roomBehindALink($this->agreement);
        $second = $this->filed($this->pdf(["DISTRIBUTION AGREEMENT\nThe second version"]), 'second.pdf', ['title' => 'Agreement', 'supersedes_id' => $this->agreement->id]);
        self::assertSame([2, LegalDocument::SUPERSEDED], [(int) $second->version, $this->agreement->refresh()->state]);

        $this->guest($secret)->assertOk()->assertJsonPath('data.documents.0.version', 1)->assertJsonPath('data.documents.0.opens', true);
        $words = implode("\n", $this->pagesOf($this->served($this->guest($secret, 'GET', '/documents/'.$kept->id))));
        self::assertStringContainsString('automatically renew', $words);
        self::assertStringNotContainsString('The second version', $words);

        // Whoever runs the room is told that there is a newer one, and decides.
        $this->callAs($this->manager, 'GET', $this->entity('/data-rooms/'.$room->id))->assertOk()
            ->assertJsonPath('data.documents.0.document_id', (int) $this->agreement->id)
            ->assertJsonPath('data.documents.0.newer', ['document_id' => (int) $second->id, 'version' => 2]);
        $this->proofOf($room->id)->assertJsonPath('data.documents.0.sha256', $this->agreement->attachment->sha256)->assertJsonPath('data.documents.0.says.key', 'kept');
    }

    #[Test]
    public function a_file_that_is_no_longer_the_one_put_in_is_not_given(): void
    {
        [$room, $kept, , $secret] = $this->roomBehindALink($this->agreement);
        $path = (string) $this->agreement->attachment->path;
        Storage::disk('local')->put($path, substr_replace((string) Storage::disk('local')->get($path), 'AAAA', 40, 4));

        $this->guest($secret, 'GET', '/documents/'.$kept->id)->assertForbidden()->assertJsonPath('error', 'not_available');
        $this->guest($secret, 'POST', '/documents/'.$kept->id.'/copy')->assertForbidden()->assertJsonPath('error', 'not_available');
        self::assertSame(['paper_is_not_the_one_kept', 'paper_is_not_the_one_kept'], AuditLog::query()->where('action', RoomGuests::REFUSED)->get()->map(static fn (AuditLog $line): string => $line->context['why'])->all());
        self::assertGreaterThan(0, AuditLog::query()->where('action', 'legal.document.integrity_failed')->count());
        self::assertSame(0, $this->copiesTaken($kept));
        $this->proofOf($room->id)->assertJsonPath('data.documents.0.says.key', 'not_kept');

        // Removed because its time was up is another thing than altered.
        AiAttachment::query()->whereKey($this->agreement->attachment->id)->update(['path' => null]);
        $this->agreement->refresh()->update(['bytes_discarded_at' => now()]);
        $this->proofOf($room->id)->assertJsonPath('data.documents.0.says.key', 'gone')->assertJsonPath('data.documents.0.sha256', $kept->sha256);
        $this->guest($secret)->assertOk()->assertJsonPath('data.documents.0.opens', false);
    }

    // ── Passages taken out ────────────────────────────────────────────────────────────

    /** Not covered over: somebody who opens the file with anything finds nothing there. */
    #[Test]
    public function what_was_taken_out_is_not_in_the_file(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        // Typed in other letters and with another space between the words than the paper has.
        $id = (int) $this->takenOut([['text' => 'sample  DISTRIBUTION', 'kind' => 'commercial'], ['text' => '2% per week', 'kind' => 'amount']])
            ->assertCreated()->assertDontSee('2% per week')->json('data.id');
        $copy = LegalDocument::query()->withoutLegalEntityScope()->findOrFail($id);
        [$bytes] = $copy->attachment->toHandOver();
        $words = implode("\n", $this->pagesOf((string) $bytes));

        self::assertStringContainsString('Second party: █████ FZE', $words);
        self::assertStringContainsString('automatically renew', $words);

        foreach (['Sample Distribution', '2% per week'] as $gone) {
            self::assertStringNotContainsStringIgnoringCase($gone, $words);
            self::assertStringNotContainsStringIgnoringCase($gone, self::unpacked((string) $bytes));
            self::assertStringNotContainsStringIgnoringCase($gone, (string) $copy->latestExtraction->text);
        }

        // It says which paper it was made from, and that what is read is not all there was.
        self::assertStringContainsString('Made from version 1 of a document on record. Words were removed in 2 places', $words);
        self::assertSame([(int) $this->agreement->id, $this->agreement->attachment->sha256], [(int) $copy->redacted_from_id, $copy->redacted_from_sha256]);

        // Sent out in place of the paper, it carries the stamp like any other.
        [, $kept, , $secret] = $this->roomBehindALink($copy);
        $sent = implode("\n", $this->pagesOf($this->served($this->guest($secret, 'GET', '/documents/'.$kept->id))));
        self::assertStringContainsString('Copy given to R. Cobble, Cobble Bank.', $sent);
        self::assertStringNotContainsStringIgnoringCase('Sample Distribution', $sent);
    }

    #[Test]
    public function who_took_something_out_and_why_is_on_record_and_never_what(): void
    {
        $this->requireHeadlessBrowser();
        $reason = 'The bank does not need to know the other party.';
        $id = (int) $this->takenOut([['text' => 'Sample Distribution FZE', 'kind' => 'commercial']], ['reason' => $reason])->assertCreated()
            ->assertJsonPath('data.redacted_from.document.id', (int) $this->agreement->id)
            ->assertJsonPath('data.redacted_from.document.version', 1)
            ->assertJsonPath('data.redacted_from.reason', $reason)
            ->json('data.id');

        $line = AuditLog::query()->where('action', 'dataroom.redacted_copy_made')->sole();
        self::assertSame([(int) $this->manager->id, (string) $id], [(int) $line->user_id, (string) $line->subject_id]);
        self::assertSame(
            [(int) $this->agreement->id, 1, $this->agreement->attachment->sha256, 1, 1, ['commercial' => 1]],
            [$line->context['made_from'], $line->context['version'], $line->context['sha256'], $line->context['passages'], $line->context['places'], $line->context['kinds']],
        );
        self::assertStringNotContainsString('Sample Distribution', json_encode([
            AuditLog::query()->get()->toArray(), LegalDocument::query()->withoutLegalEntityScope()->findOrFail($id)->getAttributes(),
        ], JSON_THROW_ON_ERROR));

        // The paper itself is as it was.
        self::assertSame(LegalDocument::ACTIVE, $this->agreement->refresh()->state);
        self::assertSame($this->contractPaper(), $this->agreement->attachment->toHandOver()[0]);
    }

    /**
     * @param  list<array{text: string, kind: string}>  $passages
     * @param  array<string, string>  $with
     */
    #[Test]
    #[DataProvider('whatWouldGiveItAway')]
    public function no_copy_is_made_that_would_say_what_it_leaves_out(array $passages, array $with, string $why): void
    {
        $this->takenOut($passages, $with)->assertUnprocessable()->assertJsonPath('problems', [$why]);
        self::assertSame(1, LegalDocument::query()->withoutLegalEntityScope()->count());
        self::assertSame(0, AuditLog::query()->where('action', 'dataroom.redacted_copy_made')->count());
    }

    /** @return array<string, array{0: list<array{text: string, kind: string}>, 1: array<string, string>, 2: string}> */
    public static function whatWouldGiveItAway(): array
    {
        $party = [['text' => 'Sample Distribution', 'kind' => 'commercial']];

        return [
            'its title says it' => [$party, ['title' => 'Agreement with SAMPLE Distribution'], 'passage_in_the_title'],
            'the reason says it' => [$party, ['reason' => 'Sample Distribution asked for it.'], 'passage_in_the_title'],
            // Misspelt, it would still be standing in the copy.
            'it is not in the paper' => [[['text' => 'Sampel Distribution', 'kind' => 'commercial']], [], 'passage_not_found'],
            'one letter' => [[['text' => 'a', 'kind' => 'other']], [], 'passage_too_short'],
            'nothing was named' => [[], [], 'nothing_named'],
            'nobody said why' => [$party, ['reason' => ' '], 'why_missing'],
        ];
    }

    #[Test]
    public function a_paper_that_cannot_be_read_whole_is_not_redacted(): void
    {
        $scan = $this->filed($this->scannedPdf(), 'scan.pdf', ['title' => 'A scan']);
        $this->callAs($this->manager, 'GET', $this->entity('/documents/'.$scan->id.'/words'))->assertOk()
            ->assertJsonPath('data.words', null)->assertJsonPath('meta.in_the_way.0.key', 'no_words');
        $this->takenOut([['text' => 'Sample', 'kind' => 'other']], of: $scan)->assertUnprocessable()->assertJsonPath('problems', ['no_words']);

        $line = $this->filed($this->pdf(['Sample Distribution']), 'line.pdf', ['title' => 'One line']);
        $this->takenOut([['text' => 'Sample Distribution', 'kind' => 'commercial']], of: $line)->assertUnprocessable()->assertJsonPath('problems', ['nothing_left']);
    }

    /** The words of a paper are the paper: who reads them here could have taken the file away. */
    #[Test]
    public function the_words_are_shown_to_whoever_may_have_the_file_and_that_is_written_down(): void
    {
        $words = $this->entity('/documents/'.$this->agreement->id.'/words');
        self::assertStringContainsString('Sample Distribution FZE', $this->callAs($this->manager, 'GET', $words)->assertOk()->json('data.words'));
        $read = AuditLog::query()->where('action', 'legal.document.words_read')->sole();
        self::assertSame([(int) $this->manager->id, (string) $this->agreement->id], [(int) $read->user_id, (string) $read->subject_id]);

        $files = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $this->callAs($files, 'GET', $words)->assertForbidden()->assertJsonPath('problems', ['words_withheld'])->assertDontSee('Sample Distribution');
        $this->callAs($files, 'POST', $this->entity('/documents/'.$this->agreement->id.'/redacted-copies'), ['passages' => [], 'reason' => ''])->assertForbidden();
        $this->callAs($this->onlooker(), 'GET', $words)->assertForbidden();
        $this->callAs($this->person(self::RUNS_THE_ROOMS, $this->harbour, $this->harbourBooks), 'GET', $words)->assertNotFound();
        self::assertSame(1, AuditLog::query()->where('action', 'legal.document.words_read')->count());
    }

    /** A paper never goes out without its stamp because there was nothing to draw one with. */
    #[Test]
    public function without_a_printer_nothing_is_given_and_nothing_is_made(): void
    {
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        [, $kept, , $secret] = $this->roomBehindALink($this->agreement);

        $this->guest($secret, 'POST', '/documents/'.$kept->id.'/copy')->assertStatus(503)->assertJsonPath('error', 'not_available');
        self::assertSame(0, $this->copiesTaken($kept));

        $this->takenOut([['text' => 'Sample Distribution', 'kind' => 'commercial']])->assertStatus(503)->assertJsonPath('error', 'pdf_unavailable');
        self::assertSame([1, 1], [LegalDocument::query()->withoutLegalEntityScope()->count(), AiAttachment::query()->count()]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function entity(string $rest): string
    {
        return '/api/v1/legal/entities/'.$this->cedar->id.$rest;
    }

    /** @param  array<string, mixed>  $with */
    private function filed(string $bytes, string $name, array $with): LegalDocument
    {
        $id = $this->callAs($this->manager, 'POST', $this->documentsUrl(), ['file' => $this->paper($bytes, $name), 'classification' => DocumentCategory::CONTRACT, ...$with])->assertCreated()->json('data.id');

        return LegalDocument::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    /**
     * @param  list<array{text: string, kind: string}>  $passages
     * @param  array<string, string>  $with
     */
    private function takenOut(array $passages, array $with = [], ?LegalDocument $of = null): TestResponse
    {
        return $this->callAs($this->manager, 'POST', $this->entity('/documents/'.($of ?? $this->agreement)->id.'/redacted-copies'), $with + ['passages' => $passages, 'reason' => 'The bank does not need it.']);
    }

    /** Somebody with a link and no account. */
    private function guest(string $secret, string $method = 'GET', string $what = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeader('X-Room-Key', $secret)->json($method, '/api/v1/outside/room'.$what);
    }

    private function served(TestResponse $answer): string
    {
        return $answer->assertOk()->streamedContent();
    }

    private function proofOf(int $room): TestResponse
    {
        return $this->callAs($this->manager, 'GET', $this->entity('/data-rooms/'.$room.'/proof'))->assertOk();
    }

    private function copiesTaken(LegalDataRoomDocument $kept): int
    {
        return (int) LegalDataRoomDocument::query()->withoutLegalEntityScope()->findOrFail($kept->id)->downloads;
    }

    /** @return list<string> the text of each page, with nothing said of where its lines end */
    private function pagesOf(string $pdf): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'room');
        file_put_contents($path, $pdf);
        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($path).' - 2>/dev/null');
        unlink($path);

        return array_values(array_filter(array_map(static fn (string $page): string => trim((string) preg_replace('/\s+/u', ' ', $page)), explode("\f", $text))));
    }

    /** The bytes of a file with whatever is packed in it opened as well. */
    private static function unpacked(string $pdf): string
    {
        preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $pdf, $found);

        return $pdf.implode("\n", array_map(static fn (string $packed): string => (string) @gzuncompress($packed), $found[1]));
    }

    /** Letters alone. The extractor puts spaces of its own into Arabic, and moves the marks above it. */
    private static function letters(string $text): string
    {
        return (string) preg_replace('/[^\p{L}]/u', '', $text);
    }
}
