<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Support\Pdf\PdfDict;
use App\Domain\Support\Pdf\PdfFile;
use App\Domain\Support\Pdf\PdfRefused;
use App\Domain\Support\Pdf\PdfStream;
use App\Domain\Support\Pdf\StampedPdf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A paper of the business, written out anew with a stamp on every page.
 *
 * Each PDF is built here, so that what a file hides can be read beside the expectation that it does
 * not travel. The stamp is one of these too: which program draws it is not what this is about.
 */
final class StampedPdfTest extends TestCase
{
    private const FOOT = 'Copy given to R. Cobble';

    private const ACROSS = 'Cobble Bank';

    #[Test]
    public function every_page_keeps_what_is_on_it_and_carries_the_stamp(): void
    {
        $pages = self::pagesOf(StampedPdf::of(self::paper(['The first page', 'The second page']), self::stamp()));

        self::assertCount(2, $pages);

        foreach (['The first page', 'The second page'] as $i => $words) {
            self::assertStringContainsString($words, $pages[$i]['drawn'][1]);
            // Closed off from the page's own drawing, so that nothing there moves or colours it.
            self::assertSame('q', trim($pages[$i]['drawn'][0]));
            self::assertMatchesRegularExpression('~^\s*Q\s+q [-0-9. ]+ cm /PdStampA Do Q\s+q [-0-9. ]+ cm /PdStampB Do Q\s*$~', end($pages[$i]['drawn']));
            self::assertStringContainsString(self::ACROSS, $pages[$i]['forms']['PdStampA']);
            self::assertStringContainsString(self::FOOT, $pages[$i]['forms']['PdStampB']);
        }
    }

    #[Test]
    public function a_drawing_that_has_the_name_of_the_stamp_already_keeps_it(): void
    {
        $paper = self::paper(['A page'], page: '/Resources << /XObject << /PdStampA 20 0 R >> >>', more: [20 => self::stream('(Its own drawing) Tj', '/Type /XObject /Subtype /Form')]);
        $page = self::pagesOf(StampedPdf::of($paper, self::stamp()))[0];

        self::assertStringContainsString('Its own drawing', $page['forms']['PdStampA']);
        self::assertStringContainsString(self::ACROSS, $page['forms']['PdStampXA']);
        self::assertStringContainsString('/PdStampXB Do', end($page['drawn']));
    }

    /** Nobody who is sent a page is sent what the file held beside it. */
    #[Test]
    public function what_no_page_leads_to_does_not_come_along(): void
    {
        $paper = self::paper(['What was written first'],
            catalogue: '/Names << /EmbeddedFiles << /Names [(a) 21 0 R] >> /JavaScript << /Names [(b) 23 0 R] >> >> /OpenAction 23 0 R /Metadata 24 0 R /AF [21 0 R]',
            page: '/Annots [25 0 R] /AA << /O 23 0 R >>',
            more: [
                21 => '<< /Type /Filespec /F (figures.txt) /EF << /F 22 0 R >> >>',
                22 => self::stream('A file inside the file'),
                23 => '<< /S /JavaScript /JS (app.alert\(1\)) >>',
                24 => self::stream('Written by R. Cobble on a laptop'),
                25 => '<< /Type /Annot /Subtype /FileAttachment /Rect [0 0 9 9] /FS 21 0 R >>',
                26 => '(Known to nobody)',
            ],
        );
        // Saved again, a file keeps what it said before in front of what it says now.
        $paper = self::savedAgain($paper, 5, self::stream('(What is said now) Tj'));
        self::assertStringContainsString('What was written first', $paper);

        $copy = StampedPdf::of($paper, self::stamp());
        self::assertStringContainsString('What is said now', self::pagesOf($copy)[0]['drawn'][1]);

        foreach (['What was written first', 'A file inside the file', 'app.alert', 'Written by R. Cobble', 'Known to nobody'] as $left) {
            self::assertStringNotContainsString($left, $copy);
        }

        self::assertStringNotContainsString($paper, $copy);
    }

    /** A paper that goes out under somebody's name opens a page of the web and runs nothing. */
    #[Test]
    #[DataProvider('whatALinkDoes')]
    public function a_link_in_it_goes_to_an_address_and_runs_nothing(string $action, bool $stays): void
    {
        $paper = self::paper(['A page'], page: '/Annots [21 0 R]', more: [
            21 => '<< /Type /Annot /Subtype /Link /Rect [0 0 9 9] /A 22 0 R >>',
            22 => '<< '.$action.' >>',
        ]);

        self::assertSame($stays, str_contains(StampedPdf::of($paper, self::stamp()), 'somewhere'));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function whatALinkDoes(): array
    {
        return [
            'an address' => ['/S /URI /URI (https://somewhere.example.test)', true],
            'a program' => ['/S /Launch /F (somewhere.exe)', false],
            'a program, spelled so as not to be found' => ['/S /L#61unch /F (somewhere.exe)', false],
            'a file elsewhere' => ['/S /ImportData /F (somewhere.fdf)', false],
            'a form that is sent' => ['/S /SubmitForm /F (https://somewhere.example.test)', false],
        ];
    }

    /**
     * Two corners of the stamp say how it lies: where a page begins and ends at its foot, as somebody
     * reading it sees it.
     *
     * @param  array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}  $foot
     */
    #[Test]
    #[DataProvider('pagesAsTheyLie')]
    public function the_stamp_stands_at_the_foot_of_a_page_however_it_lies(string $page, array $foot): void
    {
        $drawn = self::pagesOf(StampedPdf::of(self::paper(['A page'], page: $page), self::stamp()))[0]['drawn'];
        preg_match('~q ([-0-9. ]+) cm /PdStampB Do~', end($drawn), $found);
        [$a, $b, $c, $d, $e, $f] = array_map(floatval(...), explode(' ', $found[1]));

        self::assertEqualsWithDelta($foot, [[$e, $f], [800 * $a + $e, 800 * $b + $f]], 0.1);
        // It is not mirrored either.
        self::assertGreaterThan(0, $a * $d - $b * $c);
    }

    /** @return array<string, array{0: string, 1: array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}}> */
    public static function pagesAsTheyLie(): array
    {
        return [
            'upright' => ['/MediaBox [0 0 600 800]', [[0.0, 0.0], [600.0, 0.0]]],
            'turned to the right' => ['/MediaBox [0 0 600 800] /Rotate 90', [[600.0, 0.0], [600.0, 800.0]]],
            'on its head' => ['/MediaBox [0 0 600 800] /Rotate 180', [[600.0, 800.0], [0.0, 800.0]]],
            'turned to the left' => ['/MediaBox [0 0 600 800] /Rotate -90', [[0.0, 800.0], [0.0, 0.0]]],
            'cut to a part of the sheet' => ['/MediaBox [0 0 600 800] /CropBox [50 100 450 700]', [[50.0, 100.0], [450.0, 100.0]]],
            'the size of a receipt' => ['/MediaBox [0 0 200 90]', [[0.0, 0.0], [200.0, 0.0]]],
        ];
    }

    #[Test]
    public function a_file_that_packs_its_objects_is_read_as_any_other(): void
    {
        $page = self::pagesOf(StampedPdf::of(self::packed('A page of a newer file'), self::stamp()))[0];

        self::assertStringContainsString('A page of a newer file', $page['drawn'][1]);
        self::assertStringContainsString(self::FOOT, $page['forms']['PdStampB']);
    }

    /** Many programs count their own bytes wrongly, and every reader puts up with it. */
    #[Test]
    public function a_file_whose_table_is_wrong_is_read_all_the_same(): void
    {
        $paper = (string) preg_replace('/startxref\n\d+/', "startxref\n7", self::paper(['A page']));

        self::assertStringContainsString('A page', self::pagesOf(StampedPdf::of($paper, self::stamp()))[0]['drawn'][1]);
    }

    #[Test]
    #[DataProvider('whatIsNotCopied')]
    public function one_that_cannot_be_written_out_whole_is_refused(string $bytes, string $why): void
    {
        try {
            StampedPdf::of($bytes, self::stamp());
            self::fail('It was copied.');
        } catch (PdfRefused $refused) {
            self::assertSame($why, $refused->why);
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function whatIsNotCopied(): array
    {
        $paper = self::paper(['A page']);

        return [
            'it opens with a password' => [self::paper(['A page'], trailer: '/Encrypt 20 0 R', more: [20 => '<< /Filter /Standard /V 1 >>']), PdfRefused::LOCKED],
            'the same, with a table that is wrong' => [
                (string) preg_replace('/startxref\n\d+/', "startxref\n7", self::paper(['A page'], trailer: '/Encrypt 20 0 R', more: [20 => '<< /Filter /Standard /V 1 >>'])),
                PdfRefused::LOCKED,
            ],
            'it is not one' => ['A letter, and not a PDF.', PdfRefused::DAMAGED],
            'it is cut off' => [substr($paper, 0, 60), PdfRefused::DAMAGED],
            'it has no pages' => [self::paper([]), PdfRefused::DAMAGED],
        ];
    }

    // ── Files built by hand ───────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $pages  what each page says; the drawing of the first is object 5
     * @param  array<int, string>  $more
     */
    private static function paper(array $pages, string $catalogue = '', string $page = '', string $trailer = '', array $more = []): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R '.$catalogue.' >>',
            2 => '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $i): string => (40 + $i).' 0 R', array_keys($pages))).'] /Count '.count($pages).' >>',
        ];

        foreach ($pages as $i => $words) {
            $objects[40 + $i] = '<< /Type /Page /Parent 2 0 R /Contents '.(5 + $i).' 0 R '.$page.' >>';
            $objects[5 + $i] = self::stream('('.$words.') Tj');
        }

        return self::bound($objects + $more, $trailer);
    }

    private static function stamp(): string
    {
        return self::paper([self::FOOT, self::ACROSS], page: '/MediaBox [0 0 800 800]');
    }

    private static function stream(string $bytes, string $says = ''): string
    {
        return '<< '.$says.' /Length '.strlen($bytes)." >>\nstream\n".$bytes."\nendstream";
    }

    /** @param  array<int, string>  $objects */
    private static function bound(array $objects, string $trailer = '', string $before = "%PDF-1.7\n", string $previous = ''): string
    {
        $pdf = $before;
        $table = '';

        foreach ($objects as $number => $object) {
            $table .= $number." 1\n".sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $number." 0 obj\n".$object."\nendobj\n";
        }

        return $pdf."xref\n".$table.'trailer << /Size 100 /Root 1 0 R '.$trailer.$previous." >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    /** What a program does that saves a file by adding to its end. */
    private static function savedAgain(string $paper, int $number, string $object): string
    {
        preg_match('/startxref\n(\d+)/', $paper, $found);

        return self::bound([$number => $object], before: $paper, previous: ' /Prev '.$found[1]);
    }

    /** The same paper with its objects packed in one stream and its table in another, each row told by the one above it. */
    private static function packed(string $words): string
    {
        $inside = ['1' => '<< /Type /Catalog /Pages 2 0 R >>', '2' => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '3' => '<< /Type /Page /Parent 2 0 R /Contents 5 0 R >>'];
        [$head, $body] = ['', ''];

        foreach ($inside as $number => $object) {
            $head .= $number.' '.strlen($body).' ';
            $body .= $object.' ';
        }

        $pack = static fn (string $bytes, string $says): string => self::stream((string) gzcompress($bytes), $says.' /Filter /FlateDecode');
        $pdf = "%PDF-1.7\n";
        $at = [];

        foreach ([4 => $pack($head.$body, '/Type /ObjStm /N 3 /First '.strlen($head)), 5 => $pack('('.$words.') Tj', '')] as $number => $object) {
            $at[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$object."\nendobj\n";
        }

        $rows = [[0, 0, 0], [2, 4, 0], [2, 4, 1], [2, 4, 2], [1, $at[4], 0], [1, $at[5], 0], [1, strlen($pdf), 0]];
        [$above, $table] = [array_fill(0, 4, 0), ''];

        foreach ($rows as [$kind, $second, $third]) {
            $row = [$kind, $second >> 8, $second & 0xFF, $third];
            $table .= chr(2).implode('', array_map(static fn (int $now, int $then): string => chr(($now - $then) & 0xFF), $row, $above));
            $above = $row;
        }

        $start = strlen($pdf);
        $says = '/Type /XRef /Size 7 /Root 1 0 R /W [1 2 1] /DecodeParms << /Predictor 12 /Columns 4 >>';

        return $pdf."6 0 obj\n".$pack($table, $says)."\nendobj\nstartxref\n".$start."\n%%EOF\n";
    }

    /** @return list<array{drawn: list<string>, forms: array<string, string>}> */
    private static function pagesOf(string $pdf): array
    {
        $file = PdfFile::open($pdf);
        $bytes = static function (mixed $value) use ($file): string {
            $value = $file->resolve($value);
            self::assertInstanceOf(PdfStream::class, $value);

            return $file->opened($value);
        };

        return array_map(static function (array $one) use ($file, $bytes): array {
            $resources = $file->resolve($one[1]->of['Resources']);
            self::assertInstanceOf(PdfDict::class, $resources);

            return ['drawn' => array_map($bytes, $file->resolve($one[1]->of['Contents'])), 'forms' => array_map($bytes, $file->resolve($resources->of['XObject'])->of)];
        }, $file->pages());
    }
}
