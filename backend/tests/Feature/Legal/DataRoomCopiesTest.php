<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\HoweverWritten;
use App\Domain\Reporting\ReportWriter;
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

    /** A small photograph, red on the left and blue on the right, with where, when and by whom it was taken written into it. */
    private const PHOTOGRAPH = '/9j/4AAQSkZJRgABAQAAAQABAAD/4QDCRXhpZgAATU0AKgAAAAgAAwESAAMAAAABAAEAAAE7AAIAAAAJAAAAMoglAAQAAAABAAAAPAAAAABULiBTbGF0ZQAAAAUAAQACAAAAAk4AAAAAAgAFAAAAAw'
        .'AAAH4AAwACAAAAAkUAAAAABAAFAAAAAwAAAJYAHQACAAAACwAAAK4AAAAAAAAAAQAAAAEAAAACAAAAAQAAAAMAAAABAAAABAAAAAEAAAAFAAAAAQAAAAYAAAABMjAwMTowMjowMwAA//4AFkEgcmVt'
        .'YXJrIG9mIFQuIFNsYXRl/9sAQwANCQoLCggNCwoLDg4NDxMgFRMSEhMnHB4XIC4pMTAuKS0sMzpKPjM2RjcsLUBXQUZMTlJTUjI+WmFaUGBKUVJP/9sAQwEODg4TERMmFRUmTzUtNU9PT09PT09PT0'
        .'9PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09P/8AAEQgAEAAgAwEiAAIRAQMRAf/EABUAAQEAAAAAAAAAAAAAAAAAAAAF/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/EABYBAQEB'
        .'AAAAAAAAAAAAAAAAAAYFB//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAMAwEAAhEDEQA/AIQCcYpYDQgZ/9k=';

    /** The same as a drawing program keeps it. */
    private const DRAWING = 'iVBORw0KGgoAAAANSUhEUgAAACAAAAAQAQMAAABNzu8aAAAAD3RFWHRBdXRob3IAVC4gU2xhdGWyWbHuAAAABlBMVEXIHh4eHshgjNd+AAAAumVYSWZNTQAqAAAACAADARIAAwAAAAEAAQAAATsAAg'
        .'AAAAkAAAAyiCUABAAAAAEAAAA8AAAAAFQuIFNsYXRlAAAABQABAAIAAAACTgAAAAACAAUAAAADAAAAfgADAAIAAAACRQAAAAAEAAUAAAADAAAAlgAdAAIAAAALAAAArgAAAAAAAAABAAAAAQAAAAIA'
        .'AAABAAAAAwAAAAEAAAAEAAAAAQAAAAUAAAABAAAABgAAAAEyMDAxOjAyOjAzAAATvgn2AAAAE0lEQVR4nGNkYPjPwMTAwEAlAgBSAwEfBzdkBwAAAABJRU5ErkJggg==';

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

    // ── What a file holds beside what is seen ─────────────────────────────────────────

    /** Where a picture was taken, when and by whom is not on the page, so nobody is sent it. */
    #[Test]
    #[DataProvider('pictures')]
    public function a_picture_goes_out_with_what_is_seen_on_it_and_nothing_else(string $bytes, string $name, bool $isTurned): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        self::assertStringContainsString('T. Slate', $bytes);
        [, $kept, , $secret] = $this->roomBehindALink($this->filed($bytes, $name, ['title' => 'A picture']));
        $copy = $this->served($this->guest($secret, 'GET', '/documents/'.$kept->id));

        foreach (['T. Slate', 'Exif', '2001:02:03'] as $beside) {
            self::assertStringNotContainsString($beside, self::unpacked($copy));
        }

        // It is still the picture, and stands the way it was taken.
        [$red, $blue] = $this->halvesIn($copy);
        self::assertSame([$isTurned, ! $isTurned], [$blue[1] > $red[1] + 2, $blue[0] > $red[0] + 2]);
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function pictures(): array
    {
        $photograph = (string) base64_decode(self::PHOTOGRAPH, true);

        return [
            'a photograph' => [$photograph, 'photo.jpg', false],
            // The telephone was held upright: it wrote that down, and left the picture lying.
            'one taken upright' => [substr_replace($photograph, "\6", 49, 1), 'upright.jpg', true],
            'a drawing' => [(string) base64_decode(self::DRAWING, true), 'drawing.png', false],
        ];
    }

    /** Whoever puts a paper in a room is told at once why it cannot go out, and how it could. */
    #[Test]
    #[DataProvider('whatCannotGoOut')]
    public function what_cannot_go_out_as_it_is_seen_is_not_put_in_a_room_and_not_given_from_one(string $bytes, string $name, string $why): void
    {
        $paper = $this->filed($bytes, $name, ['title' => 'A paper']);
        $room = [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan',
            'from' => now('Asia/Kuwait')->toDateString(), 'until' => now('Asia/Kuwait')->addDays(20)->toDateString(),
            'documents' => [['document_id' => (int) $paper->id, 'allows' => LegalDataRoomDocument::VIEW]],
        ];
        $this->callAs($this->manager, 'POST', $this->entity('/data-rooms'), $room)->assertUnprocessable()
            ->assertJsonPath('problems', [$why])
            ->assertJsonPath('details.0.en', __('legal_data_rooms.problems.'.$why, locale: 'en'))
            ->assertJsonPath('details.0.ar', __('legal_data_rooms.problems.'.$why, locale: 'ar'));
        self::assertNotSame('legal_data_rooms.problems.'.$why, __('legal_data_rooms.problems.'.$why, locale: 'ar'));

        [, $kept, , $secret] = $this->roomBehindALink($paper);
        $this->guest($secret, 'GET', '/documents/'.$kept->id)->assertForbidden()->assertJsonPath('error', 'not_available');
        self::assertSame($why, AuditLog::query()->where('action', RoomGuests::REFUSED)->sole()->context['why']);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function whatCannotGoOut(): array
    {
        $part = static fn (string $name, string $says): string => pack('N', strlen($says)).$name.$says.pack('N', crc32($name.$says));
        // A few bytes that say they are a picture of 8,001 by 8,000 dots.
        $large = "\x89PNG\r\n\x1A\n".$part('IHDR', pack('NN', 8001, 8000)."\1\0\0\0\0").$part('IDAT', (string) gzcompress("\0")).$part('IEND', '');
        $layered = "%PDF-1.5\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R /OCProperties << /OCGs [5 0 R] /D << /OFF [5 0 R] >> >> >>\nendobj\n"
            ."2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /Contents 4 0 R /Resources << /Properties << /Remarks 5 0 R >> >> >>\nendobj\n"
            ."4 0 obj\n<< /Length 23 >>\nstream\n/OC /Remarks BDC EMC q Q\nendstream\nendobj\n5 0 obj\n<< /Type /OCG /Name (Remarks) >>\nendobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

        return [
            'a picture that takes more to draw than there is room for' => [$large, 'large.png', 'paper_too_large'],
            'a PDF with a layer that is switched off' => [$layered, 'layered.pdf', 'paper_hides_a_layer'],
            'a PDF whose drawing cannot be read' => [str_replace('/Length 23', '/Length 23 /Filter /Unheard', $layered), 'unread.pdf', 'paper_damaged'],
        ];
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

    /** A person names a passage as they know it, and the paper has it as the program that wrote it left it. */
    #[Test]
    public function a_passage_is_taken_out_however_the_paper_writes_it(): void
    {
        $this->requireHeadlessBrowser();
        $this->requirePdfText();
        $terms = $this->filed($this->pdf(["Paid from SD41 0000 0012 3456 or SD41-0000-0012-3456.\nThe price is 41,000.000, to R. Cobble of Exam-\nple Trading.\nThe term is 24 months."]), 'terms.pdf', ['title' => 'Terms']);
        $copy = $this->copyOf($this->takenOut([
            ['text' => 'SD41000000123456', 'kind' => 'identity'], ['text' => '41000.000', 'kind' => 'amount'],
            ['text' => 'R.Cobble', 'kind' => 'person'], ['text' => 'Example Trading', 'kind' => 'commercial'],
        ], of: $terms));

        self::assertStringContainsString('Paid from █████ or █████. The price is █████, to █████ of █████. The term is 24 months.', implode(' ', $this->pagesOf((string) $copy->attachment->toHandOver()[0])));
        self::assertSame(5, $copy->redaction['places']);

        // What a browser prints holds Arabic in the order it is drawn, in the forms its letters have there.
        $printed = ReportWriter::printed('<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"></head><body style="font-family:\'Noto Sans Arabic\',\'DejaVu Sans\'">'
            .'<p>الطرف الثاني: شركة أمثلة للتجارة</p><p>رقم الحساب ٤١٠٠ ٠٠٠٠ ١٢٣٤</p><p>المدة سنتان كاملتان.</p></body></html>');
        $passages = ['شركة أمثلة', '4100 0000 1234'];
        $copy = $this->copyOf($this->takenOut([['text' => $passages[0], 'kind' => 'commercial'], ['text' => $passages[1], 'kind' => 'identity']], of: $this->filed($printed, 'arabic.pdf', ['title' => 'Terms in Arabic'])));

        $kept = HoweverWritten::of(implode("\n", $this->pagesOf((string) $copy->attachment->toHandOver()[0])));

        self::assertSame(2, $copy->redaction['places']);
        self::assertSame([false, true], [$kept->says($passages), $kept->says(['المدة سنتان كاملتان'])]);
    }

    /** The copy is judged by what can be read in the file, not by what was meant to be put in it. */
    #[Test]
    public function a_copy_in_which_a_passage_can_still_be_read_is_not_kept(): void
    {
        $this->requireHeadlessBrowser();
        $browser = (string) tempnam(sys_get_temp_dir(), 'browser');
        file_put_contents($browser, "#!/bin/sh\nfor page in \"\$@\"; do :; done\n[ -f \"\${page#file://}\" ] && sed -i 's/█████ FZE/S a m p l e Distri-bution FZE/' \"\${page#file://}\"\nexec ".escapeshellarg((string) ReportWriter::browser()).' "$@"');
        chmod($browser, 0o700);
        config(['premier.exports.chromium_binary' => $browser]);

        $this->takenOut([['text' => 'Sample Distribution', 'kind' => 'commercial']])->assertUnprocessable()->assertJsonPath('problems', ['still_there']);
        unlink($browser);
        self::assertSame(1, LegalDocument::query()->withoutLegalEntityScope()->count());
        self::assertSame(0, AuditLog::query()->where('action', 'dataroom.redacted_copy_made')->count());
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
            'its title says it another way' => [$party, ['title' => 'Agreement with Sample-Distri-bution'], 'passage_in_the_title'],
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

    private function copyOf(TestResponse $made): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->findOrFail($made->assertCreated()->json('data.id'));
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

    /** Where the red and the blue half of a picture lie on the first page, in dots from its left and its top. @return list<array{0: float, 1: float}> */
    private function halvesIn(string $pdf): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'room');
        file_put_contents($path, $pdf);
        $seen = (string) shell_exec('pdftoppm -r 72 -f 1 -l 1 '.escapeshellarg($path).' 2>/dev/null');
        unlink($path);
        self::assertSame(1, preg_match('~\AP6\s(\d+)\s(\d+)\s\d+\s~', $seen, $head));
        $found = [[], []];

        foreach (str_split(substr($seen, strlen($head[0])), 3) as $i => $dot) {
            [$red, , $blue] = array_map(ord(...), str_split($dot));

            if (abs($red - $blue) > 100) {
                $found[$red > $blue ? 0 : 1][] = [$i % (int) $head[1], intdiv($i, (int) $head[1])];
            }
        }

        return array_map(static fn (array $dots): array => [array_sum(array_column($dots, 0)) / max(1, count($dots)), array_sum(array_column($dots, 1)) / max(1, count($dots))], $found);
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
