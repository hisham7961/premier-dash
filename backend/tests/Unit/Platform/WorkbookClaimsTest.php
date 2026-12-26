<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Ai\Attachments\Readers\WorkbookReader;
use App\Domain\Support\Tables\NotATable;
use App\Domain\Support\Tables\TableFile;
use App\Domain\Support\WorkbookClaims;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/** A small file that claims to hold more than any sheet can is turned away before room is made for it. */
final class WorkbookClaimsTest extends TestCase
{
    private const SHEET = 'xl/worksheets/sheet1.xml';

    /** @var list<string> */
    private array $made = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->made, is_file(...)));

        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function absurd(): iterable
    {
        yield 'a row over more columns than there are' => [self::SHEET, '<row r="1" spans="1:999999999"/>'];
        yield 'the same in the other quotation marks' => [self::SHEET, "<row r='1' spans = '1:999999999\"'/>"];
        yield 'less than no columns' => [self::SHEET, '<row r="1" spans="1:-1"/>'];
        yield 'a figure written another way' => [self::SHEET, '<row r="1" spans="1&#58;999999999"/>'];
        yield 'the figure far from its name' => [self::SHEET, '<row r="1" spans'.str_repeat(' ', 400).'="1:999999999"/>'];
        yield 'a figure that begins late' => [self::SHEET, '<row r="1" spans="'.str_repeat(' ', 400).'1:999999999"/>'];
        yield 'behind a sign that looks like the end of a tag' => [self::SHEET, '<row x=">" spans="1:999999999"/>'];
        yield 'where two pieces meet' => [self::SHEET, '<!--'.str_repeat('x', 1024 * 1024 - 40).'--><row r="1" spans="1:999999999"/>'];
        yield 'given to every row at once' => [self::SHEET, '<!DOCTYPE w [<!ATTLIST row spans CDATA "1:999999999">]><w><row r="1"/></w>'];
        yield 'a sheet that goes by another name' => ['xl/media/image1.bin', '<row r="1" spans="1:999999999"/>'];
        yield 'letters of two bytes' => [self::SHEET, "\xFF\xFE".mb_convert_encoding('<row spans="1:999999999"/>', 'UTF-16LE')];
        yield 'a list of letters of its own' => [self::SHEET, '<?xml version="1.0" encoding="UTF-7"?><row/>'];
        yield 'one mark for a thousand million spaces' => ['content.xml', '<text:p><text:s text:c="999999999"/></text:p>'];
        yield 'many marks for as many together' => ['content.xml', '<text:p>'.str_repeat('<text:s text:c="32767"/>', 200).'</text:p>'];
        yield 'a cell repeated without end' => ['content.xml', '<table:table-row><table:table-cell table:number-columns-repeated="999999999"/></table:table-row>'];
        yield 'many cells of one row, each repeated' => ['content.xml', '<table:table-row>'.str_repeat('<table:table-cell table:number-columns-repeated="16384"/>', 5).'</table:table-row>'];
    }

    #[Test]
    #[DataProvider('absurd')]
    public function what_claims_more_than_a_sheet_can_hold_is_not_opened(string $part, string $says): void
    {
        $path = $this->archive([$part => $says]);

        self::assertTrue(WorkbookClaims::areAbsurd($path));
        self::assertSame('suspicious_archive', (new WorkbookReader)->read($path, str_starts_with($part, 'xl/') ? 'xlsx' : 'ods')->failure);

        $this->expectException(NotATable::class);
        iterator_to_array(TableFile::rows($path, 'xlsx'));
    }

    /** Down to what a full sheet says of itself, and to words that only look like it. */
    #[Test]
    public function a_workbook_that_holds_what_it_says_is_read(): void
    {
        $rows = str_repeat('<table:table-row table:number-rows-repeated="1048540"><table:table-cell table:number-columns-repeated="16384"/></table:table-row>', 40);

        foreach ([
            [self::SHEET => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><row r="1" spans="1:16384"/><row r="2" spans="1:5 7:9"/><row r="3" spans=""/>'],
            ['content.xml' => '<table:table-column table:number-columns-repeated="16384"/>'.$rows.'<text:s text:c="2"/><text:s/>'],
            ['xl/sharedStrings.xml' => '<t>The bridge spans = 5 bays, and spans two banks</t>', 'xl/media/image1.png' => "\x89PNG\r\n spans=\"x\""],
        ] as $parts) {
            self::assertFalse(WorkbookClaims::areAbsurd($this->archive($parts)), (string) array_key_first($parts));
        }

        foreach (['xlsx' => new XlsxWriter, 'ods' => new OdsWriter] as $format => $writer) {
            $writer->openToFile($path = $this->path());
            $writer->addRow(Row::fromValues(['Account', 'Fixture  with   spaces', '12.500']));
            $writer->close();

            self::assertFalse(WorkbookClaims::areAbsurd($path), $format);
            self::assertStringContainsString('Account | Fixture', (string) (new WorkbookReader)->read($path, $format)->text);
        }
    }

    #[Test]
    public function what_is_no_archive_is_left_to_its_reader(): void
    {
        file_put_contents($path = $this->path(), 'Account,Amount');

        self::assertFalse(WorkbookClaims::areAbsurd($path));
    }

    /** @param  array<string, string>  $parts */
    private function archive(array $parts): string
    {
        $zip = new ZipArchive;
        $zip->open($path = $this->path(), ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($parts as $name => $says) {
            $zip->addFromString($name, $says);
            // As it is and not packed, so that it is this check and not the one for what a file grows to.
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }

        $zip->close();

        return $path;
    }

    private function path(): string
    {
        return $this->made[] = (string) tempnam(sys_get_temp_dir(), 'claims');
    }
}
