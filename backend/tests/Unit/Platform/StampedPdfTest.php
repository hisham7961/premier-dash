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
        $paper = self::paper(['A page) Tj /PdStampA Do (of its own'], page: '/Resources << /XObject << /PdStampA 20 0 R >> >>', more: [20 => self::stream('(Its own drawing) Tj', '/Type /XObject /Subtype /Form')]);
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

    /**
     * Taken out of a paper, a page is often still in the file. Something else in there goes on leading to it.
     *
     * @param  array<int, string>  $more
     */
    #[Test]
    #[DataProvider('whatLeadsToAPageThatWasTakenOut')]
    public function a_page_that_was_taken_out_is_not_in_it(string $catalogue, string $page, array $more): void
    {
        $copy = StampedPdf::of(self::paper(['The page that is there) Tj /Its Do (and more'], $catalogue, $page, more: $more + [
            50 => '<< /Type /Page /Parent 2 0 R /Contents 51 0 R >>',
            51 => self::stream('(A page taken out) Tj'),
        ]), self::stamp());

        self::assertStringContainsString('The page that is there', self::pagesOf($copy)[0]['drawn'][1]);
        self::assertCount(1, self::pagesOf($copy));
        self::assertStringNotContainsString('taken out', $copy);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<int, string>}> */
    public static function whatLeadsToAPageThatWasTakenOut(): array
    {
        $link = static fn (string $does): array => [60 => '<< /Type /Annot /Subtype /Link /Rect [0 0 9 9] '.$does.' >>'];
        $field = [
            60 => '<< /FT /Tx /T (a) /V (Typed on the page taken out) /Kids [61 0 R] >>',
            61 => '<< /Type /Annot /Subtype /Widget /Rect [0 0 9 9] /Parent 60 0 R /P 50 0 R >>',
        ];

        return [
            'a bookmark' => ['/Outlines 60 0 R', '', [
                60 => '<< /Type /Outlines /First 61 0 R /Last 61 0 R /Count 1 >>',
                61 => '<< /Title (Of a page taken out) /Parent 60 0 R /Dest [50 0 R /Fit] >>',
            ]],
            'a small picture of it' => ['', '/Thumb 60 0 R', [60 => self::stream('How a page taken out looked', '/Width 1 /Height 1')]],
            'the tags for a screen reader' => ['/StructTreeRoot 60 0 R /MarkInfo << /Marked true >>', '/StructParents 0', [
                60 => '<< /Type /StructTreeRoot /K 61 0 R >>',
                61 => '<< /S /P /P 60 0 R /Pg 50 0 R /ActualText (Words of a page taken out) >>',
            ]],
            'a place with a name' => ['/Dests << /Chapter [50 0 R /Fit] >>', '', []],
            'the same in a list' => ['/Names << /Dests << /Kids [60 0 R] >> >>', '', [60 => '<< /Names [(Of a page taken out) [50 0 R /Fit]] >>']],
            'the same with more to it' => ['/Names << /Dests << /Names [(Of a page taken out) << /D [50 0 R /Fit] >>] >> >>', '', []],
            'a tag beside a place that is there' => ['/Names << /Dests << /Names [(a) << /D [40 0 R /Fit] /SD [61 0 R /Fit] >>] >> >>', '', [
                61 => '<< /S /P /Pg 50 0 R /ActualText (Words of a page taken out) >>',
            ]],
            'the page it opens at' => ['/OpenAction [50 0 R /Fit]', '', []],
            'a page kept to be used again' => ['/Names << /Templates << /Names [(a) 50 0 R] >> >>', '', []],
            'a thread through its columns' => ['/Threads [60 0 R]', '/B [61 0 R]', [
                60 => '<< /Type /Thread /F 61 0 R /I << /Title (Of a page taken out) >> >>',
                61 => '<< /Type /Bead /T 60 0 R /N 62 0 R /P 40 0 R >>',
                62 => '<< /Type /Bead /T 60 0 R /N 61 0 R /P 50 0 R >>',
            ]],
            'a link on another page' => ['', '/Annots [60 0 R]', $link('/Dest [50 0 R /Fit]')],
            'a link that says what it does' => ['', '/Annots [60 0 R]', $link('/A << /S /GoTo /D [50 0 R /Fit] >>')],
            'the same, spelled so as not to be found' => ['', '/Annots [60 0 R]', $link('/A << /S /Go#54o /D [50 0 R /Fit] >>')],
            'what a link does next' => ['', '/Annots [60 0 R]', $link('/A << /S /URI /URI (https://example.test) /Next << /S /GoTo /D [50 0 R /Fit] >> >>')],
            'the tag a link goes to' => ['', '/Annots [60 0 R]', $link('/A << /S /GoTo /D [40 0 R /Fit] /SD [61 0 R /Fit] >>') + [
                61 => '<< /S /P /Pg 50 0 R /ActualText (Words of a page taken out) >>',
            ]],
            'a page that does not say it is one' => ['', '/Annots [60 0 R]', [50 => '<< /Parent 2 0 R /Contents 51 0 R >>'] + $link('/P 50 0 R')],
            'a note that belongs to one there' => ['', '/Annots [60 0 R]', $link('/Popup 61 0 R') + [
                61 => '<< /Subtype /Popup /Rect [0 0 9 9] /Contents (Said on a page taken out) >>',
            ]],
            'a field somebody filled in' => ['/AcroForm << /Fields [60 0 R] >>', '', $field],
            'a field that a button clears' => ['', '/Annots [62 0 R]', $field + [
                62 => '<< /Type /Annot /Subtype /Widget /FT /Btn /Rect [0 0 9 9] /MK << /CA (Clear) >> /A << /S /ResetForm /Fields [60 0 R] >> >>',
            ]],
            'the list of things all pages share' => ['', '/Resources 60 0 R', [
                60 => '<< /XObject << /Its 61 0 R /Gone 62 0 R >> /Font << /Gone 63 0 R >> >>',
                61 => self::stream('(A drawing of the page) Tj', '/Subtype /Form'),
                62 => self::stream('(A drawing of a page taken out) Tj', '/Subtype /Form'),
                63 => '<< /Type /Font /Subtype /Type3 /FontBBox [0 0 9 9] /CharProcs << /a 64 0 R >> >>',
                64 => self::stream('(A letter of a page taken out) Tj'),
            ]],
            'the same list, on a drawing of the page' => ['', '/Resources << /XObject << /Its 61 0 R >> >>', [
                61 => self::stream('(A drawing of the page) Tj', '/Subtype /Form /Resources << /XObject << /Gone 62 0 R >> >>'),
                62 => self::stream('(A drawing of a page taken out) Tj', '/Subtype /Form'),
            ]],
        ];
    }

    #[Test]
    public function a_link_to_a_page_that_is_there_goes_there_still(): void
    {
        $link = static fn (string $does): string => '<< /Type /Annot /Subtype /Link /Rect [0 0 9 9] '.$does.' >>';
        $file = PdfFile::open(StampedPdf::of(self::paper(['The first', 'The second'],
            catalogue: '/Dests << /Older [41 0 R /Fit] >> /Names << /Dests << /Kids [60 0 R] >> >>',
            page: '/Annots ['.$link('/Dest [41 0 R /Fit]').$link('/A << /S /GoTo /D [41 0 R /Fit] >>').$link('/A << /S /GoTo /D (chapter) >>').$link('/Dest /Older').']',
            more: [60 => '<< /Limits [(chapter) (chapter)] /Names [(chapter) << /D [41 0 R /Fit] >>] >>'],
        ), self::stamp()));
        $catalogue = $file->catalogue()->of;
        [$dest, $action, $named, $older] = array_map(static fn (PdfDict $note): array => $note->of, $file->pages()[0][1]->of['Annots']);
        [$name, $place] = $catalogue['Names']->of['Dests']->of['Names'];

        self::assertSame(['(chapter)', '(chapter)', '/Older'], [$named['A']->of['D'], $name, $older['Dest']]);

        foreach ([$dest['Dest'], $action['A']->of['D'], $place, $catalogue['Dests']->of['Older']] as $goes) {
            self::assertSame([$file->pages()[1][0], '/Fit'], [$goes[0]->number, $goes[1]]);
        }
    }

    /** Left out by mistake, it would be missing from the copy and nobody would be told. */
    #[Test]
    public function what_a_page_is_drawn_with_comes_along_however_deep_it_lies(): void
    {
        $form = static fn (string $words, string $says = ''): string => self::stream('('.$words.') Tj', '/Subtype /Form '.$says);
        $paper = self::paper(
            ['A page) Tj /A#66 Do /Pat scn /Letters 9 Tf /Veil gs /Bare Do (and more'],
            page: '/Resources 60 0 R /Annots [80 0 R]',
            more: [
                60 => '<< /ProcSet [/PDF] /ColorSpace << /Ink [/Separation /Blue /DeviceCMYK 90 0 R] >>'
                    .' /XObject << /Af 61 0 R /Near 62 0 R /Deep 63 0 R /In#50 64 0 R /OfALetter 65 0 R /OfANote 66 0 R /Bare 67 0 R /Same 91 0 R /Left 92 0 R >>'
                    .' /Pattern << /Pat 70 0 R >> /Font << /Letters 71 0 R >> /ExtGState << /Veil << /SMask << /S /Luminosity /G 73 0 R >> >> >> >>',
                // It brings a list of its own, and what is not on that is on the list of the page.
                61 => $form('01 a drawing) Tj /Near Do /Same Do /Around Do (', '/Resources << /XObject << /Same 68 0 R /Around 69 0 R /Spare 93 0 R >> >>'),
                62 => $form('02 one that has no list) Tj /Deep Do ('),
                63 => $form('03 one named in there'),
                64 => $form('04 one in a pattern'),
                65 => $form('05 one in a letter'),
                66 => $form('06 one in a note'),
                67 => $form('07 one that has a list for nothing', '/Resources << >>'),
                68 => $form('08 its own of a name the page has as well'),
                69 => $form('09 one with a list of its own) Tj /Same Do (', '/Resources << /Font << >> >>'),
                70 => self::stream('(10 a pattern) Tj /InP Do', '/PatternType 1 /Resources << /XObject << >> >>'),
                71 => '<< /Type /Font /Subtype /Type3 /CharProcs << /a 72 0 R >> >>',
                72 => self::stream('(11 a letter) Tj /OfALetter Do'),
                73 => $form('12 a mask'),
                80 => '<< /Type /Annot /Subtype /Stamp /Rect [0 0 9 9] /AP << /N << /On 81 0 R >> >> >>',
                81 => $form('13 how a note looks) Tj /OfANote Do ('),
                90 => '<< /FunctionType 2 /Domain [0 1] /N 1 >>',
                92 => $form('What nobody draws'),
                93 => $form('What nobody draws'),
            ],
        );
        $copy = StampedPdf::of($paper, self::stamp());

        foreach (['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13'] as $which) {
            self::assertSame(1, preg_match('~\('.$which.' ~', $copy), $which.' is not there once.');
        }

        self::assertStringContainsString('/Separation', $copy);
        self::assertStringNotContainsString('What nobody draws', $copy);
    }

    #[Test]
    public function a_picture_of_the_name_a_drawing_has_for_its_own_stays_behind(): void
    {
        $paper = self::paper(['A page) Tj /Its Do (and more'], page: '/Resources << /XObject << /Its 61 0 R /Im0 62 0 R >> >>', more: [
            61 => self::stream('/Im0 Do', '/Subtype /Form /Resources << /XObject << /Im0 63 0 R >> >>'),
            62 => self::stream('Of another page', '/Subtype /Image'),
            63 => self::stream('Of this page', '/Subtype /Image'),
        ]);
        $copy = StampedPdf::of($paper, self::stamp());

        self::assertStringContainsString('Of this page', $copy);
        self::assertStringNotContainsString('Of another page', $copy);
    }

    #[Test]
    #[DataProvider('howANoteIsShown')]
    public function a_note_that_nobody_sees_stays_behind(string $flags, bool $stays): void
    {
        $note = '<< /Type /Annot /Subtype /Text /Rect [0 0 9 9] /Contents (Not for them) '.$flags.' >>';

        foreach (['[60 0 R]', '['.$note.']', '61 0 R'] as $said) {
            $copy = StampedPdf::of(self::paper(['A page'], page: '/Annots '.$said, more: [60 => $note, 61 => '[60 0 R]']), self::stamp());
            self::assertSame($stays, str_contains($copy, 'Not for them'));
        }
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function howANoteIsShown(): array
    {
        return [
            'nothing is said of it' => ['', true],
            'on the screen and in print' => ['/F 4', true],
            'in print only' => ['/F 36', true],
            'hidden' => ['/F 2', false],
            'hidden, and printed if it were not' => ['/F 6', false],
            'neither on the screen nor in print' => ['/F 32', false],
        ];
    }

    #[Test]
    public function a_form_that_was_filled_in_is_one_still(): void
    {
        $widget = static fn (string $of, string $flags = ''): string => '<< /Type /Annot /Subtype /Widget /Rect [0 0 9 9] /Parent '.$of.' '.$flags.' >>';
        $copy = StampedPdf::of(self::paper(['A page'],
            catalogue: '/AcroForm << /Fields [60 0 R 63 0 R] /DA (/Helv 0 Tf) /DR << /Font << /Helv 66 0 R >> /XObject << /Spare 67 0 R >> >> /XFA (All of it once more) >>',
            page: '/Annots [61 0 R 64 0 R]',
            more: [
                60 => '<< /FT /Tx /T (name) /V (Typed on the page) /Kids [62 0 R 61 0 R] >>',
                61 => $widget('60 0 R', '/P 40 0 R'),
                62 => $widget('60 0 R', '/P 50 0 R /MK << /CA (Of a page taken out) >>'),
                63 => '<< /FT /Tx /T (kept from view) /V (Typed where nobody sees it) /Kids [64 0 R] >>',
                64 => $widget('63 0 R', '/F 2'),
                66 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
                67 => self::stream('What no field is drawn with'),
            ],
        ), self::stamp());

        $file = PdfFile::open($copy);
        $form = $file->resolve($file->catalogue()->of['AcroForm'])->of;
        [$field] = $file->resolve($form['Fields']);
        self::assertCount(1, $form['Fields']);
        // The field leads to the very note that stands on the page, or a reader shows neither.
        self::assertEquals($file->pages()[0][1]->of['Annots'], $file->resolve($field)->of['Kids']);
        self::assertSame(['/Helv 0 Tf', '/BaseFont /Helvetica'], [trim((string) $form['DA'], '()'), str_contains($copy, '/BaseFont /Helvetica') ? '/BaseFont /Helvetica' : null]);
        self::assertStringContainsString('Typed on the page', $copy);

        foreach (['Of a page taken out', 'Typed where nobody sees it', 'All of it once more', 'What no field is drawn with'] as $left) {
            self::assertStringNotContainsString($left, $copy);
        }
    }

    /** Whoever has the file can switch a layer on, so it goes to nobody while one is off. */
    #[Test]
    #[DataProvider('howALayerIsSwitched')]
    public function a_paper_with_a_layer_switched_off_is_not_copied(string $opens, bool $drawnOn, bool $isCopied): void
    {
        $paper = self::paper(
            [$drawnOn ? 'A page) Tj /OC /Under BDC (what is under it) Tj EMC (and more' : 'A page'],
            catalogue: '/OCProperties << /OCGs [60 0 R] /D << '.$opens.' >> >>',
            page: '/Resources << /Properties << /Under 60 0 R >> >>',
            more: [60 => '<< /Type /OCG /Name (Remarks) >>'],
        );

        if (! $isCopied) {
            $this->expectExceptionObject(PdfRefused::hidesALayer());
        }

        self::assertStringContainsString('A page', StampedPdf::of($paper, self::stamp()));
    }

    /** @return array<string, array{0: string, 1: bool, 2: bool}> */
    public static function howALayerIsSwitched(): array
    {
        return [
            'on' => ['', true, true],
            'off' => ['/OFF [60 0 R]', true, false],
            'off with all the others' => ['/BaseState /OFF', true, false],
            'on, where the others are off' => ['/BaseState /OFF /ON [60 0 R]', true, true],
            'off, and no page draws on it' => ['/OFF [60 0 R]', false, true],
        ];
    }

    // ── Photographs in it ─────────────────────────────────────────────────────────────

    /** Where it was taken, by whom, and how it looked before it was cut are not seen on the page. */
    #[Test]
    public function a_photograph_keeps_what_is_seen_and_nothing_a_telephone_wrote_beside_it(): void
    {
        $as = static fn (int $kind, string $says): string => "\xFF".chr($kind).pack('n', strlen($says) + 2).$says;
        $taken = self::photograph(
            $as(0xE1, "Exif\0\0Taken by R. Cobble at 1 2 3 N".self::photograph()),
            $as(0xE2, 'MPF'."\0".'Where the next picture is'),
            $as(0xE2, "ICC_PROFILE\0\1\1 of a telephone"),
            $as(0xEE, "Adobe\0\x64\0\0\0\0\1 and more"),
            $as(0xFE, 'A remark'),
        ).self::photograph().'A film of the minute before';
        $bare = self::photograph($as(0xEE, "Adobe\0\x64\0\0\0\0\1"));

        foreach ([
            'as it is' => [$taken, '/Filter /DCTDecode'],
            'by its short name' => [$taken, '/Filter /DCT'],
            'packed once more' => [bin2hex($taken).'>', '/Filter [/ASCIIHexDecode /DCTDecode] /DecodeParms [null << /ColorTransform 0 >>]'],
            'with something in front of it' => ["\r\n".$taken, '/Filter [/DCTDecode]'],
            'cut off at its end' => [substr($bare, 0, -2), '/Filter /DCTDecode'],
        ] as $how => [$bytes, $says]) {
            $picture = self::pictureIn(self::withAPicture($bytes, $says));
            self::assertSame(bin2hex($bare), bin2hex($picture->raw), $how);
            self::assertSame('/DCTDecode', $picture->dict->of['Filter']);
            self::assertSame(str_contains($says, 'ColorTransform') ? '0' : null, ($picture->dict->of['DecodeParms'] ?? null)?->of['ColorTransform'] ?? null);
        }
    }

    #[Test]
    public function a_picture_of_the_newer_kind_leaves_the_same_behind(): void
    {
        $box = static fn (string $name, string $says): string => pack('N', strlen($says) + 8).$name.$says;
        $drawn = $box('jP  ', "\r\n\x87\n").$box('ftyp', 'jp2 ').$box('jp2h', 'What it measures').$box('jp2c', 'What is seen');
        $taken = str_replace($box('jp2c', 'What is seen'), $box('xml ', 'Taken by R. Cobble').$box('uuid', 'At 1 2 3 N').pack('N', 1).'jp2c'.pack('J', 28).'What is seen', $drawn);

        self::assertSame(
            str_replace($box('jp2c', 'What is seen'), pack('N', 1).'jp2c'.pack('J', 28).'What is seen', $drawn),
            self::pictureIn(self::withAPicture($taken, '/Filter /JPXDecode'))->raw,
        );
        // One that is the picture and nothing around it.
        self::assertSame('What is seen', self::pictureIn(self::withAPicture('What is seen', '/Filter /JPXDecode'))->raw);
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
            'a file that stays where it is' => ['/S /GoToR /F (somewhere.pdf) /D [0 /Fit]', false],
            'something nobody has named yet' => ['/S /Else /F (somewhere)', false],
            'a program once the address is open' => ['/S /URI /URI (https://example.test) /Next << /S /Launch /F (somewhere.exe) >>', false],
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
            'its drawing is packed in a way nobody knows' => [self::savedAgain($paper, 5, self::stream('?', '/Filter /Unheard')), PdfRefused::DAMAGED],
            'its photograph is none' => [self::withAPicture('Not a picture', '/Filter /DCTDecode'), PdfRefused::DAMAGED],
        ];
    }

    /** Asked before a paper is put where others are sent it, so that whoever puts it there hears of it. */
    #[Test]
    public function whether_one_can_be_copied_is_asked_without_a_stamp(): void
    {
        StampedPdf::tryOn(self::paper(['A page']));
        $this->expectExceptionObject(PdfRefused::damaged());
        StampedPdf::tryOn(self::withAPicture('Not a picture', '/Filter /DCTDecode'));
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

    /** The least a JPEG can be, with whatever is written beside what it is drawn with. */
    private static function photograph(string ...$beside): string
    {
        $part = static fn (int $kind, string $says): string => "\xFF".chr($kind).pack('n', strlen($says) + 2).$says;
        // Its head has room for a small picture of it as well.
        $small = $beside === [] || str_contains(implode('', $beside), 'Exif') ? "\1\1Tiny" : "\0\0";

        return "\xFF\xD8".$part(0xE0, "JFIF\0\1\2\1\0\x48\0\x48".$small).implode('', $beside)
            .$part(0xDB, "\0".str_repeat("\1", 64)).$part(0xC0, "\x08\0\x10\0\x10\1\1\x11\0").$part(0xC4, str_repeat("\0", 17))
            .$part(0xDA, "\1\1\0\0\x3F\0")."\x12\xFF\0\x34\xFF\xD0\x56\xFF\xD9";
    }

    private static function withAPicture(string $bytes, string $says): string
    {
        return self::paper(['A page) Tj /Photo Do (and more'], page: '/Resources << /XObject << /Photo 60 0 R >> >>', more: [
            60 => self::stream($bytes, '/Type /XObject /Subtype /Image /Width 16 /Height 16 '.$says),
        ]);
    }

    /** The picture as it stands in the copy of such a paper. */
    private static function pictureIn(string $paper): PdfStream
    {
        $file = PdfFile::open(StampedPdf::of($paper, self::stamp()));
        $picture = $file->resolve($file->pages()[0][1]->of['Resources']->of['XObject']->of['Photo']);
        self::assertInstanceOf(PdfStream::class, $picture);

        return $picture;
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
