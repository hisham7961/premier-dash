<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Attachments\Recognition\BoundedProgram;
use App\Domain\Ai\Attachments\Recognition\ReadsPageByPage;
use App\Domain\Ai\Attachments\Recognition\RecognisedPage;
use App\Domain\Ai\Attachments\Recognition\RecognisedPages;
use App\Domain\Ai\Attachments\Recognition\RecognitionFailed;
use App\Domain\Ai\Attachments\Recognition\TesseractPage;
use App\Domain\Ai\Attachments\Recognition\TesseractRecognition;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Tools\Definitions\AttachmentTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\ClauseReader;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Domain\Legal\Documents\Reading\NoticeBeforeTheEnd;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\Documents\Reading\ValueReader;
use App\Domain\Support\TemporaryFolder;
use App\Jobs\ReadLegalDocument;
use App\Models\AiAttachment;
use App\Models\LegalSourceText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * What is read out of a picture is marked as that wherever it goes, and a figure nobody could read is
 * never made up.
 *
 * The engine here says what the test tells it to, apart from one letter in Arabic. What Tesseract itself
 * makes of a page is tried by the pipeline too, in the image it is installed in.
 */
final class TextRecognitionTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use WatchesALegalSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function a_figure_is_given_only_where_the_engine_was_sure_of_it(): void
    {
        $page = TesseractPage::read(self::table(
            [['Licence', 96], ['20417', 70]],
            [['Fee', 95], ['1,250', 88], ['.500', 41], ['KWD', 93]],
            [['Paid', 94], ['310', 69]],
        ));

        self::assertSame("Licence 20417\nFee [?] KWD\nPaid [?]", $page->text, 'half a number is a number nobody wrote');
        self::assertSame([2, false], [$page->leftOut, $page->arabicDigits]);

        // The engine takes most Arabic-Indic digits for something else, however sure it is. So where some are on the
        // page nothing beside an Arabic word is given, and elsewhere only what it was surest of.
        $page = TesseractPage::read(self::table(
            [['تنتهي', 91], ['٢٠٢٧', 99]], [['رقم', 90], ['7', 96]], [['Licence', 92], ['20417', 89]], [['Fee', 90], ['8120', 90], ['KWD', 90], ['رسوم', 91]],
        ));

        self::assertSame("تنتهي [?]\nرقم [?]\nLicence [?]\nFee 8120 KWD رسوم", $page->text);
        self::assertTrue($page->arabicDigits, 'others may be missing without a mark');

        // Out of a page nobody could read come letters all the same. None of them is given.
        $page = TesseractPage::read(self::table([['lqqe', 52], ['ıııı', 38], ['7', 61]]));

        self::assertSame(['', 50, false], [$page->text, $page->confidence, $page->saysSomething()]);
        self::assertTrue($page->finished);
    }

    /** A file somebody else made is what most likely breaks the program that opens it. */
    #[Test]
    public function a_program_is_given_no_key_of_ours_and_no_more_time_and_memory_than_it_may_have(): void
    {
        TemporaryFolder::during(function (string $folder): void {
            $given = array_map(
                static fn (string $line): string => explode('=', $line)[0],
                explode("\n", trim((string) BoundedProgram::run([(string) BoundedProgram::find('env')], $folder, 10))),
            );
            sort($given);
            self::assertSame(['HOME', 'LC_ALL', 'OMP_THREAD_LIMIT', 'PATH', 'TMPDIR'], $given);

            $mine = posix_getrlimit(POSIX_RLIMIT_AS);
            self::assertSame('2097152', trim((string) BoundedProgram::run(['/bin/sh', '-c', 'ulimit -v'], $folder, 10)));
            self::assertSame($mine, posix_getrlimit(POSIX_RLIMIT_AS), 'this process keeps the limit it was given');

            $started = microtime(true);
            self::assertNull(BoundedProgram::run([(string) BoundedProgram::find('sleep'), '30'], $folder, 0.3));
            self::assertLessThan(10, microtime(true) - $started);
        });
    }

    /**
     * The bound is the program's and never this process's: one that has worked for hours and holds more than a program
     * may have starts it all the same, and the program still has no more than it may have.
     */
    #[Test]
    public function a_process_that_holds_more_than_a_program_may_have_still_starts_one(): void
    {
        $free = preg_match('/^MemAvailable:\s+(\d+) kB/m', (string) @file_get_contents('/proc/meminfo'), $found) === 1 ? (int) $found[1] : 0;
        if ($free < 5 * 1024 ** 2) {
            self::markTestSkipped('This machine has not the memory to hold more than a program may have.');
        }

        // In a process of its own, so that the one running the tests does not keep what is held for a moment.
        $grown = <<<'PHP'
            require $argv[1];
            ini_set('memory_limit', '-1');
            $held = [];
            for ($part = 0; $part < 22; $part++) {
                $held[] = str_repeat('x', 100 * 1024 ** 2);
            }
            $run = App\Domain\Ai\Attachments\Recognition\BoundedProgram::run(...);
            echo json_encode([memory_get_usage() > 2 * 1024 ** 3, $run(['/bin/sh', '-c', 'ulimit -v'], $argv[2], 10)]);
            PHP;

        TemporaryFolder::during(function (string $folder) use ($grown): void {
            $told = (new Process([PHP_BINARY, '-r', $grown, base_path('vendor/autoload.php'), $folder]))->mustRun()->getOutput();

            self::assertSame([true, "2097152\n"], json_decode($told, true));
        });
    }

    /**
     * The dots of Arabic are taken for dirt by the engines since 5.4, and a line that is left out leaves no
     * mark: of this letter its subject, its list of enclosures and one of them were gone.
     */
    #[Test]
    public function no_line_of_an_arabic_letter_is_left_out(): void
    {
        $engine = new TesseractRecognition(1, 60, 60);

        if (! $engine->available()) {
            $this->markTestSkipped('Text recognition is not installed here.');
        }

        [$page] = $engine->pages(base_path('tests/Fixtures/scans/arabic-letter.png'), 'png');
        $read = explode("\n", (string) preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $page));

        foreach ([
            'السادة وزارة التجارة والصناعة المحترمين', 'الموضوع: طلب تجديد رخصة تجارية', 'تحية طيبة وبعد', 'المرفقات',
            'صورة عن الرخصة السارية', 'صورة عن شهادة التسجيل', 'شهادة من الهيئة العامة للقوى العاملة', 'المدير العام',
        ] as $line) {
            self::assertContains($line, $read, $engine->version().' left it out');
        }
    }

    /** How many pages a file has is what the file says of itself. */
    #[Test]
    public function a_file_that_claims_millions_of_pages_is_looked_at_as_far_as_any_other(): void
    {
        if (! (new TesseractRecognition(2, 10, 30))->available()) {
            $this->markTestSkipped('Text recognition is not installed here.');
        }

        $path = (static function (): string {
            $objects = [
                '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 20000000 >>',
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] >>',
            ];
            $file = "%PDF-1.4\n";
            $index = "0000000000 65535 f \n";

            foreach ($objects as $before => $object) {
                $index .= sprintf("%010d 00000 n \n", strlen($file));
                $file .= ($before + 1)." 0 obj\n".$object."\nendobj\n";
            }

            // It claims as many objects too, or its pages would be counted out.
            $file .= "xref\n0 4\n".$index."trailer << /Size 20000010 /Root 1 0 R >>\nstartxref\n".strlen($file)."\n%%EOF\n";

            $path = (string) tempnam(sys_get_temp_dir(), 'claims');
            file_put_contents($path, $file);

            return $path;
        })();

        try {
            $before = memory_get_peak_usage();
            $seen = null;

            try {
                $seen = (new TesseractRecognition(2, 10, 30))->recognise($path, 'pdf');
            } catch (RecognitionFailed) {
                // Nothing on the page is an answer too.
            }

            self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
            self::assertTrue($seen === null || $seen->left > 1_000_000);
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function what_is_read_from_a_picture_is_a_proposal_no_surer_than_its_page(): void
    {
        Queue::fake([ReadLegalDocument::class]);
        $this->connect([1 => new RecognisedPage("TRADE LICENCE\nLicence No: CN-7654321\nExpiry Date: 30/06/2027\nFee: [?]", 62, 1)]);
        $filed = $this->file($this->scannedPdf(), 'scan.pdf');

        self::assertSame([AiAttachment::WAITING, []], [$filed['extraction_state'], $filed['values']], 'nobody waits for it in front of a screen');
        Queue::assertPushedOn('reading', ReadLegalDocument::class);

        $this->readNow((int) $filed['id']);
        $shown = $this->shown((int) $filed['id']);
        $number = collect($shown['values'])->firstWhere('kind', 'licence');

        self::assertTrue($shown['read_from_a_picture']);
        self::assertSame(['CN-7654321', 'proposed'], [$number['value']['number'], $number['state']]);
        self::assertNotSame([], $shown['values']);
        foreach ($shown['values'] as $value) {
            self::assertLessThanOrEqual(0.62, (float) $value['confidence'], $value['kind']);
        }

        $page = $shown['readings'][0]['recognition']['pages'][0];
        self::assertSame([1, 62, 1], [$page['page'], $page['confidence'], $page['left_out']]);
        self::assertStringContainsString('[?]', implode(' ', $shown['file']['remarks']));
    }

    /** What a label speaks of and nobody could read is unknown. It is not the next date or amount on the line. */
    #[Test]
    public function a_figure_that_was_left_out_is_not_made_up_for_by_the_next_one(): void
    {
        $read = static fn (string $category, string $words): array => array_map(
            static fn (ProposedValue $one): array => $one->value,
            (new ValueReader)->read(new DocumentText(DocumentText::EXTRACTED, 'lease.pdf', $words, paged: true), $category, 'KWD'),
        );

        foreach (['Expiry date: 14 March 2026' => ['expires'], 'Expiry date: [?] Issue date: 14 March 2026' => ['issued'], "Expiry date\n[?] 14 March 2026" => []] as $words => $kinds) {
            self::assertSame($kinds, array_column($read(DocumentCategory::COMMERCIAL_LICENCE, $words), 'kind'), $words);
        }
        self::assertSame([], $read(DocumentCategory::COMMERCIAL_LICENCE, 'Licence No: 1000 [?] 882'), 'half a number is a number nobody wrote');
        self::assertSame(['4800'], array_column($read(DocumentCategory::UNCLASSIFIED, 'The rent is KWD 4,800 a year'), 'amount'));
        foreach (['The rent is KWD [?] and the deposit KWD 500', 'The rent is KWD 12 [?] a year', 'الإيجار [?] دينار والتأمين 500 دينار'] as $words) {
            self::assertSame([], $read(DocumentCategory::UNCLASSIFIED, $words), $words);
        }
        self::assertSame(1, NoticeBeforeTheEnd::in('قبل شهر من انتهاء العقد')?->count);
        self::assertNull(NoticeBeforeTheEnd::in('قبل [?] شهر من انتهاء العقد'), 'a month in words is one month only where no number stood before it');

        $duty = static fn (string $words): array => array_values(array_filter(
            (new ClauseReader)->read(new DocumentText(DocumentText::EXTRACTED, 'lease.pdf', $words, paged: true), DocumentCategory::CONTRACT),
            static fn (object $one): bool => $one->passage !== null && $one->clause === 'obligation',
        ));
        self::assertSame('2026-12-31', $duty('The tenant shall pay by 31 December 2026.')[0]->statedOn);
        self::assertNull($duty('The tenant shall pay by [?] and the lease ends on 31 December 2026.')[0]->statedOn);
    }

    /** A copy goes to people outside, who cannot tell what is missing from it. */
    #[Test]
    public function no_copy_is_made_from_a_paper_with_a_page_nobody_read_and_the_others_carry_a_warning(): void
    {
        $this->connect([1 => new RecognisedPage('Between Sample Person One and Sarnple Person One', 84)]);
        $whole = $this->wordsOf($this->file($this->scannedPdf(), 'scan.pdf'));
        self::assertStringContainsString('Sarnple', $whole['data']['words']);
        self::assertStringContainsString('spelled in more than one way', $whole['meta']['recognised']['text']);

        $this->connect([1 => new RecognisedPage('Between Sample Person One and another', 84), 2 => new RecognisedPage('', finished: false)]);
        $lacking = $this->wordsOf($this->file($this->scannedPdf(), 'again.pdf', ['allow_duplicate' => '1']));
        self::assertNull($lacking['data']['words']);
        self::assertSame(['words_cut_short'], array_column($lacking['meta']['in_the_way'], 'key'));
    }

    #[Test]
    public function a_model_is_told_which_words_came_out_of_a_picture_and_what_nobody_read(): void
    {
        $file = (new AiAttachment)->forceFill([
            'id' => 41, 'original_name' => 'lease.pdf', 'extension' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'pages' => 4,
            'text' => "Rent is due monthly.\fThe rent is [?] a year.\f\fSigned",
            'summary' => ['format' => 'pdf', 'recognition' => ['available' => true, 'engine' => 'an engine', 'version' => '1', 'whole' => false, 'pages' => [
                ['page' => 2, 'words' => true, 'confidence' => 71, 'left_out' => 1, 'finished' => true, 'arabic_digits' => true],
                ['page' => 3, 'words' => false, 'confidence' => null, 'left_out' => 0, 'finished' => false],
            ]]],
        ]);

        $said = (new AttachmentTool([$file]))
            ->run(['attachment_id' => 41], new ToolContext($this->clerk(), app(CompanyContext::class)))
            ->data['contents'];

        self::assertStringContainsString('The words on page 2 were recognised from a picture by an engine', $said);
        self::assertStringContainsString('Never guess it', $said);
        self::assertStringContainsString('do not say of any figure that the file does not give it', $said);
        self::assertStringContainsString('Hard to read: page 2.', $said);
        self::assertStringContainsString('Not everything on page 3 was read', $said);
        self::assertStringContainsString('-----PREMIER ATTACHMENT BEGIN-----', $said, 'and all of it is a quotation');
    }

    /** One digit read wrong would be a rule nobody passed. */
    #[Test]
    public function the_text_of_a_law_is_never_taken_from_a_picture(): void
    {
        $engine = $this->connect([1 => new RecognisedPage('Article 1. The rate is 9 per cent.', 99)]);
        $source = $this->watchedSource(mayFetch: false);

        $this->actingAs($this->watcher())
            ->post("/api/v1/legal/sources/{$source->id}/texts", ['file' => $this->paper($this->scannedPdf(), 'gazette.pdf')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.state.code', AiAttachment::NO_TEXT_LAYER);
        $this->artisan('premier:read-scans')->expectsOutputToContain('0 queued to be read.')->assertSuccessful();

        self::assertNull(LegalSourceText::query()->sole()->words());

        // Where only one page is a picture the words of the others are kept, and it is named.
        $picture = "90 0 obj\n<< /Subtype /Image /Width 1240 /Height 1754 /Length 1 >>\nstream\nx\nendstream\nendobj\n";
        $partly = $this->pdf(['Article 1. The rate of this invented tax is five per cent of what is sold in a month, and it is due monthly.', '']);
        $this->post("/api/v1/legal/sources/{$source->id}/texts", ['file' => $this->paper(str_replace('trailer', $picture.'trailer', $partly), 'partly.pdf')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.state.code', LegalSourceText::READ)
            ->assertJsonPath('data.picture_pages', [2]);

        self::assertSame(0, $engine->looked);
    }

    #[Test]
    public function scans_kept_unread_are_read_once_there_is_an_engine_and_not_while_a_scan_for_malware_holds_them(): void
    {
        $filed = $this->file($this->scannedPdf(), 'scan.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        self::assertSame(AiAttachment::NO_TEXT_LAYER, $filed['extraction_state']);

        $this->artisan('premier:read-scans')->expectsOutputToContain('There is no text recognition here.')->assertFailed();

        $engine = $this->connect([1 => new RecognisedPage("TRADE LICENCE\nLicence No: CN-7654321", 92)]);
        $this->connectAScanner();
        $this->artisan('premier:read-scans')->expectsOutputToContain('0 queued to be read.')->assertSuccessful();
        self::assertSame(0, $engine->looked);

        $this->app->bind(FileScanner::class, NoFileScanner::class);
        $this->artisan('premier:read-scans')->expectsOutputToContain('1 queued to be read.')->assertSuccessful();
        self::assertSame(1, $engine->looked);
        self::assertSame(AiAttachment::EXTRACTED, $this->shown((int) $filed['id'])['extraction_state']);
        $this->artisan('premier:read-scans')->expectsOutputToContain('0 queued to be read.')->assertSuccessful();
    }

    /**
     * @param  array<int, RecognisedPage>  $pages  what it reads, by the number of the page
     */
    private function connect(array $pages): object
    {
        $engine = new class($pages) implements ReadsPageByPage
        {
            public int $looked = 0;

            /** @param  array<int, RecognisedPage>  $pages */
            public function __construct(private readonly array $pages) {}

            public function available(): bool
            {
                return true;
            }

            public function engine(): string
            {
                return 'an engine';
            }

            public function version(): string
            {
                return '1';
            }

            public function pages(string $path, string $extension): array
            {
                return array_map(static fn (RecognisedPage $page): string => $page->text, array_values($this->pages));
            }

            public function recognise(string $path, string $extension, ?array $only = null): RecognisedPages
            {
                $this->looked++;

                return new RecognisedPages($this->pages);
            }
        };
        $this->app->instance(TextRecognition::class, $engine);

        return $engine;
    }

    private function readNow(int $document): void
    {
        $this->app->call([new ReadLegalDocument((int) $this->cedar?->id, $document), 'handle']);
    }

    /**
     * What a copy without some passages would be made of.
     *
     * @param  array<string, mixed>  $filed
     * @return array<string, mixed>
     */
    private function wordsOf(array $filed): array
    {
        return $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$filed['id'].'/words')->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function shown(int $document): array
    {
        return $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$document)->assertOk()->json('data');
    }

    /**
     * The table Tesseract writes: twelve columns, and a row of the fifth level for each word.
     *
     * @param  non-empty-list<array{string, int}>  ...$lines  each word with how sure the engine was of it
     */
    private static function table(array ...$lines): string
    {
        $rows = ["level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext"];

        foreach (array_values($lines) as $line => $words) {
            foreach ($words as $at => [$text, $sure]) {
                // Words as close to one another as the figures of one number are.
                $rows[] = implode("\t", [5, 1, 1, 1, $line + 1, $at + 1, 100 + $at * 210, 100 + $line * 60, 200, 40, $sure, $text]);
            }
        }

        return implode("\n", $rows)."\n";
    }
}
