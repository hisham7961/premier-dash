<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Files;

use App\Domain\Connect\Files\FileRefused;
use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Connect\Files\Written\Amounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\TestCase;
use ZipArchive;

/** Nothing of a table is dropped, guessed or taken for something else without a word. */
final class ATableIsReadAsItIsWrittenTest extends TestCase
{
    use FilesWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheEnterprise();
    }

    #[Test]
    public function a_line_that_was_cut_in_the_wrong_places_is_told_and_not_taken_in(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->readAsProposed($source, $this->bring($source, 'january.csv', implode("\n", [
            'Date,Description,Amount', '2026-01-05,Invented rent,-100.50', '2026-01-06,Invented sale,1,250.50', '2026-01-07,"Invented lamp,20.75', '2026-01-08,Invented chair",30.25', '2026-01-09,Invented table,40.75', '',
        ])));

        self::assertSame([[3, 'more_cells_than_columns'], [4, 'lines_run_together']], array_map(static fn (array $one): array => [$one['line'], $one['why']], $import->found['seen']['lines']));
        self::assertContains('lines_refused', self::codes($import));
        $this->takeFile($source, $import);
        self::assertSame(['-100.500000', '40.750000'], array_column($this->standing($source, 'movements'), 'amount'));

        $import = $this->bring($source, 'open.csv', "Date,Description,Amount\n2026-01-05,Invented 5\" pipe,1.50\n2026-01-06,\"Never closed,2.50\n2026-01-07,Invented sale,3.50\n");
        self::assertSame(FileRefused::QUOTE_LEFT_OPEN, $import->state_why);
    }

    #[Test]
    public function the_other_sheets_of_a_workbook_are_named_and_change_nothing_of_the_one_that_is_read(): void
    {
        $source = $this->fileSource($this->ours);
        $row = static fn (int $line, string $day, string $amount): string => "<row r=\"{$line}\"><c r=\"A{$line}\" t=\"inlineStr\"><is><t>{$day}</t></is></c><c r=\"B{$line}\" t=\"inlineStr\"><is><t>Description</t></is></c><c r=\"C{$line}\" t=\"inlineStr\"><is><t>{$amount}</t></is></c></row>";
        $first = $row(1, 'Date', 'Amount').$row(2, '2026-01-05', '100.50').$row(3, '2026-01-06', '-20.25');
        $import = $this->bring($source, 'months.xlsx', self::workbook([
            $first, $row(1, 'Date', 'Amount').$row(2, '2026-02-05', '9.50').'<row r="3"><c r="A3"><f>TODAY()</f></c><c r="C3"><f>B1</f></c></row>', $row(1, 'A note', 'alone'),
        ]));
        $import = $this->readAsProposed($source, $import);

        self::assertSame(['sheets' => [2]], collect($import->found['findings'])->firstWhere('code', 'other_sheets')['with'] ?? null);
        $this->takeFile($source, $import);
        self::assertSame(['100.500000', '-20.250000'], array_column($this->standing($source, 'movements'), 'amount'));
    }

    #[Test]
    public function a_day_or_an_amount_that_can_be_read_two_ways_is_asked_wherever_in_the_table_it_stands(): void
    {
        $source = $this->fileSource($this->ours);
        $lines = ['Date,Description,Amount', ...array_fill(0, 510, '2026-01-05,Invented rent,-7')];
        $import = $this->readAsProposed($source, $this->bring($source, 'long.csv', implode("\n", [...$lines, '2026-01-06,Invented sale,"1,250"', ''])));
        self::assertContains('amounts_either_way', self::codes($import), 'the first lines said nothing of it');

        // The days of the next file fit the way the table is read by, and lie months ahead of today when they are.
        $other = $this->fileSource($this->ownBooks);
        $this->takeFile($other, $this->readAsProposed($other, $this->bring($other, 'january.csv', "Date,Description,Amount\n01/13/2026,Invented rent,-7.50\n01/14/2026,Invented sale,9.50\n")));
        $next = $this->bring($other, 'february.csv', "Date,Description,Amount\n01/02/2026,Invented rent,-7.50\n08/02/2026,Invented rent,-7.25\n12/02/2026,Invented sale,9.50\n");
        self::assertContains('days_either_way', self::codes($next));
        self::assertContains('days_another_way', self::codes($this->bring($other, 'march.csv', "Date,Description,Amount\n13/03/2026,Invented rent,-7.50\n14/03/2026,Invented sale,9.50\n05/03/2026,Invented sale,9.75\n")));
        self::assertNotContains('days_either_way', self::codes($this->bring($other, 'more.csv', "Date,Description,Amount\n01/15/2026,Invented rent,-7.50\n01/02/2026,Invented rent,-7.25\n")));
    }

    #[Test]
    public function what_columns_mean_is_settled_for_each_source_by_itself(): void
    {
        $file = "Date,Description,Amount\n%s,Invented rent,-100.50\n%s,Invented sale,20.25\n";
        $source = $this->fileSource($this->ours);
        $this->readAsProposed($source, $this->bring($source, 'first.csv', sprintf($file, '13/01/2026', '14/01/2026')), ['currency' => 'KWD']);

        $other = $this->fileSource($this->ours, name: 'Another bank', currency: 'USD');
        $import = $this->bring($other, 'other.csv', sprintf($file, '01/02/2026', '03/04/2026'));

        self::assertSame(['shape_needed'], self::codes($import));
        self::assertSame([null, null, ['Date']], [$import->found['proposal']['currency'], $import->found['proposal']['days'], $import->found['proposal']['columns']['booked_on']['from']], 'the columns are proposed, and neither the currency nor the order of the days');
        self::assertCount(2, $import->found['days']);

        // Amounts that say another currency than the source are asked.
        $import = $this->readAsProposed($other, $this->bring($other, 'euro.csv', "Date,Description,Amount\n2026-01-05,Invented rent,€100.50\n"));
        self::assertSame(['EUR' => 1], $import->found['seen']['currencies']);
        self::assertContains('another_currency', self::codes($import));
        self::assertNotNull($import->looked_digest, 'asked, and not forbidden');
    }

    #[Test]
    public function a_sign_beside_an_amount_says_its_currency_or_has_to_go_with_it(): void
    {
        self::assertSame([['250.25', 'AED'], ['7.10', 'EUR'], ['3.00', '$']], array_map(static fn (string $said): array => Amounts::read($said, Amounts::POINT), ['د.إ 250.25', '€7.10', '$3.00']));

        $source = $this->fileSource($this->ours);
        $import = $this->readAsProposed($source, $this->bring($source, 'signs.csv', "Date,Description,Amount\n2026-01-05,Invented rent,$100.50\n2026-01-06,Invented sale,20.25\n"));
        self::assertSame([[2, 'two_currencies']], array_map(static fn (array $one): array => [$one['line'], $one['why']], $import->found['seen']['lines']), 'a dollar is no dinar');

        $dollars = $this->fileSource($this->ours, name: 'Dollars', currency: 'USD');
        $import = $this->readAsProposed($dollars, $this->bring($dollars, 'signs.csv', "Date,Description,Amount\n2026-01-05,Invented rent,$100.50\n"));
        self::assertSame(['USD' => 1], $import->found['seen']['currencies']);
    }

    #[Test]
    public function what_a_table_calls_pending_is_not_booked_and_columns_nobody_reads_are_named(): void
    {
        $source = $this->fileSource($this->ours);
        $import = $this->readAsProposed($source, $this->bring($source, 'states.csv', "Date,Transaction ID,Description,Amount,Status,Branch\n2026-01-05,T1,Invented rent,-100.50,Posted,North\n2026-01-06,T2,Invented sale,20.25,Pending,North\n2026-01-07,T3,Invented sale,30.25,Bounced,North\n"));

        self::assertSame(['columns' => ['Branch']], collect($import->found['findings'])->firstWhere('code', 'columns_not_read')['with'] ?? null);
        self::assertSame([[4, 'word_not_known']], array_map(static fn (array $one): array => [$one['line'], $one['why']], $import->found['seen']['lines']));
        $this->takeFile($source, $import);
        self::assertSame(['T1' => 'booked', 'T2' => 'pending'], array_column($this->standing($source, 'movements'), 'state', 'key'));

        $paid = $this->fileSource($this->ours, 'carrier', 'Invented carrier');
        $payout = "Payout number,Payout date,Status,AWB,COD amount,Net amount\nP-1,2026-01-31,%s,AWB-1,18.50,17.25\n";
        $this->takeFile($paid, $this->readAsProposed($paid, $this->bring($paid, 'payout.csv', sprintf($payout, 'Pending')), [], ['given' => ['key' => 'P-1']]));
        self::assertSame(['planned'], array_column($this->standing($paid, 'payouts'), 'state'));
    }

    #[Test]
    public function the_number_of_a_card_is_kept_nowhere_however_it_is_written(): void
    {
        self::assertSame('Card ****1111 and ****1111, 12345', Unwelcome::without("Card ٤١١١١١١١١١١١١١١١ and 4111\u{00A0}1111\u{00A0}1111\u{00A0}1111, 12345"));

        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'cards.csv', "Date,Transaction ID,Reference,Description,Amount\n2026-01-05,T1,Purchase 4111 1111 1111 1111 Invented,Card ٤١١١١١١١١١١١١١١١ Invented,-100.50\n2026-01-06,POS 4111111111111111,R2,Invented,-9.50\n")));
        $kept = json_encode([$this->standing($source, 'movements'), DB::table('fabric_records')->where('connect_source_id', $source->id)->get(), DB::table('connect_import_rows')->get()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        self::assertCount(2, $this->standing($source, 'movements'));
        self::assertDoesNotMatchRegularExpression('/4111 ?1111|٤١١١/u', $kept);
        self::assertStringContainsString('****1111', $kept);
    }

    /** @param  list<string>  $sheets  the rows of each, in the order a person sees them. The parts lie in the file the other way round */
    private static function workbook(array $sheets): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'workbook');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $last = count($sheets);
        $all = static fn (callable $one): string => implode('', array_map($one, array_keys($sheets)));
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relations = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $types = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="'.$types.'.sheet.main+xml"/>'
            .$all(static fn (int $at): string => '<Override PartName="/xl/worksheets/sheet'.($last - $at).'.xml" ContentType="'.$types.'.worksheet+xml"/>').'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$relations.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="'.$main.'" xmlns:r="'.$relations.'"><sheets>'.$all(static fn (int $at): string => '<sheet name="S'.($at + 1).'" sheetId="'.($at + 1).'" r:id="rId'.($at + 1).'"/>').'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$all(static fn (int $at): string => '<Relationship Id="rId'.($at + 1).'" Type="'.$relations.'/worksheet" Target="worksheets/sheet'.($last - $at).'.xml"/>').'</Relationships>');

        foreach ($sheets as $at => $rows) {
            $zip->addFromString('xl/worksheets/sheet'.($last - $at).'.xml', '<?xml version="1.0"?><worksheet xmlns="'.$main.'"><sheetData>'.$rows.'</sheetData></worksheet>');
        }

        $zip->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
