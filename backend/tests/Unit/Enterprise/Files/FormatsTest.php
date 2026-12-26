<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Files;

use App\Domain\Connect\Files\Ceiling;
use App\Domain\Connect\Files\FileRefused;
use App\Domain\Connect\Files\Format;
use App\Domain\Connect\Files\LettersOfAFile;
use App\Domain\Support\TemporaryFolder;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/** Every kind of file that is read, as banks and platforms write it, and whatever else calls itself by its name. */
final class FormatsTest extends TestCase
{
    private const FILES = __DIR__.'/../../../Fixtures/enterprise/files/';

    #[Test]
    public function a_statement_of_iso_20022_is_read_with_its_batch_its_other_currency_and_what_is_pending(): void
    {
        $rows = $this->read((string) file_get_contents(self::FILES.'statement.camt053.xml'), 'xml');
        $entries = $this->only($rows, 'entry');

        $this->assertSame(['KW81CBKU0000000000001234560101', 'KWD', '2027-01-25', '2027-01-31', '2027-02-01T06:00:00+03:00', true], $this->pick($rows[0], 'number', 'currency', 'from', 'to', 'made_at', 'is_whole'));
        $this->assertSame([['opening', 'booked', '1000.000'], ['closing', 'booked', '1243.750'], ['closing', 'available', '1193.750']], array_map(fn (array $one): array => $this->pick($one, 'when', 'kind', 'amount'), $this->only($rows, 'balance')));
        $this->assertSame([['booked', '300.000', 'B-100', 'PAYOUT-55', 'transfer', '2027-01-26', '2027-01-27'], ['booked', '-56.250', 'B-101', 'INV-9', 'transfer', '2027-01-28', null], ['pending', '-50.000', 'B-102', null, 'card', '2027-01-31', null]],
            array_map(fn (array $one): array => $this->pick($one, 'state', 'amount', 'number', 'reference', 'kind', 'booked_on', 'value_on'), $entries));
        $this->assertSame([['200.000', 'E-1'], ['100.000', 'E-2']], array_map(fn (array $part): array => $this->pick($part, 'amount', 'reference'), $entries[0]['parts']));
        $this->assertTrue($entries[0]['parts_fit']);
        $this->assertSame(['183.00', 'USD', '0.30738', 'AE070331234567890123456', 'فاتورة ٩'], $this->pick($entries[1], 'original_amount', 'original_currency', 'rate', 'other_side', 'about'));
    }

    /** The same three messages, in an older version: the state is a bare word and the parts say their amount elsewhere. */
    #[Test]
    public function the_older_versions_the_report_of_a_day_and_the_notice_are_read_too(): void
    {
        foreach (['052' => ['BkToCstmrAcctRpt', 'Rpt'], '053' => ['BkToCstmrStmt', 'Stmt'], '054' => ['BkToCstmrDbtCdtNtfctn', 'Ntfctn']] as $message => [$all, $one]) {
            $rows = $this->read(<<<XML
                <?xml version="1.0" encoding="windows-1256"?>
                <Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.{$message}.001.02"><{$all}><GrpHdr><MsgId>1</MsgId></GrpHdr><{$one}><Id>9</Id><Acct><Id><Othr><Id>77001</Id></Othr></Id></Acct>
                <Ntry><Amt Ccy="AED">30.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><RvslInd>true</RvslInd><Sts>BOOK</Sts><BookgDt><DtTm>2027-03-01T09:00:00</DtTm></BookgDt><BkTxCd/><NtryDtls>
                <TxDtls><AmtDtls><TxAmt><Amt Ccy="AED">10.00</Amt></TxAmt></AmtDtls></TxDtls><TxDtls><AmtDtls><TxAmt><Amt Ccy="AED">19.00</Amt></TxAmt></AmtDtls></TxDtls></NtryDtls></Ntry>
                <Ntry><Amt Ccy="AED">1.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts>INFO</Sts><BookgDt><Dt>2027-03-01</Dt></BookgDt></Ntry></{$one}></{$all}></Document>
                XML, 'xml');

            $this->assertSame(['account', 'entry', 'left'], array_column($rows, 'what'), $message);
            $this->assertSame(['77001', null], $this->pick($rows[0], 'number', 'currency'));
            // A credit that was taken back goes out, and its parts come to one less than it.
            $this->assertSame(['-30.00', true, false, 'unknown', '2027-03-01'], $this->pick($rows[1], 'amount', 'is_reversal', 'parts_fit', 'kind', 'booked_on'));
        }
    }

    #[Test]
    public function a_statement_of_swift_is_read_with_and_without_a_day_of_booking_and_with_what_is_taken_back(): void
    {
        $rows = $this->read((string) file_get_contents(self::FILES.'statement.sta'), 'sta');

        $this->assertSame(['12345678/0001234567', 'KWD', '00012/001'], $this->pick($rows[0], 'number', 'currency', 'statement'));
        $this->assertSame([
            // Of value on the last day of a year, booked on the thirtieth of the December before it.
            ['200.500', '2026-12-31', '2026-12-30', 'B-1', 'ORDER-77', false, 'transfer'],
            ['-0.250', '2027-01-02', '2027-01-02', 'B-2', null, false, 'fee'],
            ['-100', '2027-01-03', '2027-01-03', 'B-3', 'INV-1001', true, 'transfer'],
            ['50', '2027-01-04', '2027-01-04', 'B-4', 'INV-0999', true, 'transfer'],
        ], array_map(fn (array $one): array => $this->pick($one, 'amount', 'value_on', 'booked_on', 'number', 'reference', 'is_reversal', 'kind'), $this->only($rows, 'entry')));
        $this->assertSame('Transfer in /EREF/ORDER-77/REMI/Payment of the invoice/NAME/INVENTED SHOP', $this->only($rows, 'entry')[0]['about']);
        $this->assertSame('INVENTED SHOP', $this->only($rows, 'entry')[0]['other_side']);
        $this->assertSame([['opening', '1000.000'], ['closing', '1150.250'], ['closing', '1100.250']], array_map(fn (array $one): array => $this->pick($one, 'when', 'amount'), $this->only($rows, 'balance')));
    }

    #[Test]
    public function numbered_parts_of_a_german_statement_are_put_together(): void
    {
        $entry = $this->only($this->read(":20:A\n:25:1\n:28C:1\n:60F:D270101EUR10,\n:61:270102C5,NTRFNONREF\n:86:166?00GUTSCHRIFT?20EREF+A-1SVWZ+In\n?21voice 5?31DE00123?32Invented\n?33 House\n:62F:D270102EUR5,\n-", 'txt'), 'entry')[0];

        $this->assertSame(['A-1', 'DE00123', 'GUTSCHRIFTEREF+A-1SVWZ+Invoice 5 Invented House', null], $this->pick($entry, 'reference', 'other_side', 'about', 'number'));
    }

    #[Test]
    public function ofx_is_read_in_both_of_its_spellings_and_says_what_replaces_what(): void
    {
        $first = $this->read((string) file_get_contents(self::FILES.'statement.sgml.ofx'), 'ofx');
        $this->assertSame(['123456789 00098765', 'USD', '2027-01-01', '2027-01-31', '2027-02-01T06:00:00+03:00'], $this->pick($first[0], 'number', 'currency', 'from', 'to', 'made_at'));
        $this->assertSame([['1250.00', '2027-01-03', 'F1', null, 'PAYOUT SHOP & CO PO-1'], ['-15.5', '2027-01-04', 'F2', null, 'WIRE FEE'], ['-99.90', '2027-01-10', 'F4', 'F3', 'TOOL']],
            array_map(fn (array $one): array => $this->pick($one, 'amount', 'booked_on', 'number', 'instead_of', 'about'), $this->only($first, 'entry')));
        $this->assertSame(['2134.60', '2100.00'], array_column($this->only($first, 'balance'), 'amount'));

        $second = $this->read('<?xml version="1.0" encoding="UTF-8"?><?OFX OFXHEADER="200" VERSION="211" SECURITY="NONE"?><OFX><CREDITCARDMSGSRSV1><CCSTMTTRNRS><CCSTMTRS><CURDEF>AED</CURDEF><CCACCTFROM><ACCTID>4111111111111111</ACCTID></CCACCTFROM>'
            .'<BANKTRANLIST><DTSTART>20270101</DTSTART><DTEND>20270131</DTEND><STMTTRN><TRNTYPE>POS</TRNTYPE><DTPOSTED>20270105</DTPOSTED><TRNAMT>-10,25</TRNAMT><FITID>X9</FITID><MEMO></MEMO><ORIGCURRENCY><CURRATE>3.6725</CURRATE><CURSYM>USD</CURSYM></ORIGCURRENCY></STMTTRN>'
            .'<STMTTRN><TRNTYPE>POS</TRNTYPE><DTPOSTED>20270132</DTPOSTED><TRNAMT>-1</TRNAMT><FITID>X10</FITID></STMTTRN></BANKTRANLIST></CCSTMTRS></CCSTMTTRNRS></CREDITCARDMSGSRSV1></OFX>', 'ofx');
        $this->assertTrue($second[0]['is_card']);
        $this->assertSame(['-10.25', 'card', 'USD', '3.6725'], $this->pick($second[1], 'amount', 'kind', 'original_currency', 'rate'));
        $this->assertSame(['refused', 'booked_on', 'not_a_day'], $this->pick($second[2], 'what', 'field', 'why'));
    }

    #[Test]
    public function a_table_is_found_under_what_stands_above_it_in_the_letters_of_the_region(): void
    {
        $said = "كشف حساب\n\nالحساب;0001\nالتاريخ;البيان;المبلغ;المبلغ\n31/01/2027;\"شركة; مثال\";١٢٫٥;1\n";

        foreach (['UTF-8' => null, 'CP1256' => null, 'UTF-16LE' => null, 'UTF-16BE' => null, 'ISO-8859-6' => 'iso_8859_6'] as $letters => $told) {
            $plain = $letters === 'ISO-8859-6' ? str_replace('١٢٫٥', '12.5', $said) : $said;
            $bytes = $letters === 'CP1256' ? iconv('UTF-8', $letters, str_replace('١٢٫٥', '12.5', $said)) : iconv('UTF-8', $letters, $plain);
            $rows = $this->read((string) $bytes, 'csv', $told);

            $this->assertSame([5], array_keys($rows), $letters);
            $this->assertSame(['التاريخ' => '31/01/2027', 'البيان' => 'شركة; مثال', 'المبلغ' => $letters === 'UTF-8' || str_starts_with($letters, 'UTF-16') ? '١٢٫٥' : '12.5', 'المبلغ (2)' => '1'], $rows[5], $letters);
        }

        $marked = $this->read("\xFF\xFE".iconv('UTF-8', 'UTF-16LE', $said), 'csv');
        $this->assertSame('31/01/2027', $marked[5]['التاريخ']);
    }

    /** A formula is what stands beside it. Where nothing does, there is nothing, and not a nought. */
    #[Test]
    public function a_formula_is_never_worked_out_and_one_without_a_result_is_empty(): void
    {
        TemporaryFolder::during(function (string $folder): void {
            $writer = new Writer;
            $writer->openToFile($folder.'/made.xlsx');
            $writer->addRow(Row::fromValues(['sku', 'price', 'total']));
            $writer->addRow(new Row([Cell::fromValue('A'), Cell::fromValue(2.5), new Cell\FormulaCell('=B2*2', null)]));
            $writer->addRow(new Row([Cell::fromValue('=HYPERLINK("https://leads.example")'), Cell::fromValue(1), Cell::fromValue(0)]));
            $writer->close();

            // As a program writes it that worked nothing out.
            $zip = new ZipArchive;
            $zip->open($folder.'/made.xlsx');
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->addFromString('xl/worksheets/sheet1.xml', (string) preg_replace('#(<f>[^<]*</f>)<v>[^<]*</v>#', '$1', $sheet));
            $zip->close();

            $rows = $this->read((string) file_get_contents($folder.'/made.xlsx'), 'xlsx');
            $this->assertSame(['sku' => 'A', 'price' => '2.5', 'total' => ''], $rows[2]);
            $this->assertSame('0', $rows[3]['total']);
        });

        $this->assertSame('=1+1', $this->read("a,b\nx,=1+1\n", 'csv')[2]['b']);
    }

    #[Test]
    public function rows_of_json_are_read_as_a_list_under_a_name_and_line_by_line(): void
    {
        $expected = [['id' => '9007199254740993', 'money.amount' => '12.5', 'money.currency' => 'AED', 'note' => 'a } "b" ]', 'many' => '']];
        $row = '{"id":9007199254740993,"money":{"amount":12.5,"currency":"AED"},"note":"a } \"b\" ]","many":[1,2]}';

        foreach (["[{$row}]", "{\"count\":1,\"rows\":[\n{$row}],\"next\":null}", $row."\n"] as $said) {
            $this->assertEquals($expected[0], array_diff_key(array_values($this->read(str_replace('9007199254740993', '99999999999999999999', $said), 'json'))[0], ['id' => 1]) + ['id' => '9007199254740993'], $said);
        }

        $this->assertSame('99999999999999999999', $this->read('[{"id":99999999999999999999}]', 'json')[1]['id']);
        $this->assertCount(2, $this->read("{\"a\":1}\n{\"a\":[]}\n", 'json'));
        $this->assertSame([], $this->read('{"rows": []}', 'json'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function whatIsTurnedDown(): iterable
    {
        $camt = (string) file_get_contents(self::FILES.'statement.camt053.xml');
        $swift = (string) file_get_contents(self::FILES.'statement.sta');
        $ofx = (string) file_get_contents(self::FILES.'statement.sgml.ofx');
        $bomb = '<?xml version="1.0"?><!DOCTYPE Document [<!ENTITY a "ha"><!ENTITY b "&a;&a;&a;&a;">]><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08">&b;</Document>';

        yield 'nothing' => ['', 'csv', FileRefused::EMPTY];
        yield 'only spaces' => ["  \n \n", 'csv', FileRefused::EMPTY];
        yield 'camt cut in an entry' => [substr($camt, 0, (int) strpos($camt, 'B-101')), 'xml', FileRefused::CUT_OFF];
        yield 'camt cut between two entries' => [substr($camt, 0, (int) strrpos($camt, '<Ntry>')), 'xml', FileRefused::CUT_OFF];
        yield 'camt with a list of replacements' => [$bomb, 'xml', FileRefused::ENTITIES];
        yield 'camt with replacements far below' => [str_replace('<Id>STMT-7', str_repeat(' ', 70_000).'<!DOCTYPE x><Id>STMT-7', $camt), 'xml', FileRefused::ENTITIES];
        yield 'camt in a version nobody read' => [str_replace('053.001.08', '053.001.77', $camt), 'xml', FileRefused::NOT_KNOWN];
        yield 'another message' => ['<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.001.001.03"/>', 'xml', FileRefused::NOT_KNOWN];
        yield 'camt that goes too deep' => [str_replace('<BkTxCd>', '<BkTxCd>', '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08">'.str_repeat('<A>', 40).str_repeat('</A>', 40).'</Document>'), 'xml', FileRefused::TOO_DEEP];
        yield 'swift without its end' => [substr($swift, 0, (int) strpos($swift, ':62F:')), 'sta', FileRefused::CUT_OFF];
        yield 'swift cut in the heading' => [":20:A\n:25:1\n:28C:1\n", 'sta', FileRefused::CUT_OFF];
        yield 'an interim report of swift' => [":20:A\n:25:1\n:28C:1\n:34F:KWD0,\n", 'sta', FileRefused::INTERIM];
        yield 'ofx cut off' => [substr($ofx, 0, (int) strpos($ofx, '<LEDGERBAL>')), 'ofx', FileRefused::CUT_OFF];
        yield 'ofx cut in a tag' => [substr($ofx, 0, (int) strpos($ofx, 'BALAMT>') + 3), 'ofx', FileRefused::CUT_OFF];
        yield 'ofx with definitions' => ['<?xml version="1.0"?><?OFX OFXHEADER="200"?><!DOCTYPE OFX [<!ENTITY a "b">]><OFX></OFX>', 'ofx', FileRefused::ENTITIES];
        yield 'ofx that carries an error' => [str_replace('<TRNUID>1<STATUS><CODE>0<SEVERITY>INFO', '<TRNUID>1<STATUS><CODE>2000<SEVERITY>ERROR', $ofx), 'ofx', FileRefused::ERROR_INSIDE];
        yield 'json cut off' => ['[{"a":1},{"a":', 'json', FileRefused::CUT_OFF];
        yield 'json that is no list of rows' => ['[1,2]', 'json', FileRefused::NOT_WHAT_IT_SAYS];
        yield 'json too deep' => ['[{"a":'.str_repeat('{"b":', 20).'1'.str_repeat('}', 20).'}]', 'json', FileRefused::TOO_DEEP];
        yield 'a page to sign in on' => ['<!DOCTYPE html><html><body>Sign in</body></html>', 'csv', FileRefused::ENTITIES];
        yield 'a page without a declaration' => ['<html><body>Sign in</body></html>', 'csv', FileRefused::NOT_KNOWN];
        yield 'a statement that calls itself a table' => [$swift, 'csv', FileRefused::NOT_WHAT_IT_SAYS];
        yield 'a table that calls itself a workbook' => ["a,b\n1,2\n", 'xlsx', FileRefused::NOT_WHAT_IT_SAYS];
        yield 'bytes' => [random_bytes(16)."\0\1\2\0\0\3", 'csv', FileRefused::NOT_KNOWN];
        yield 'a table with no headings' => ["1,2\n3,4\n", 'csv', FileRefused::NO_HEADINGS];
        yield 'a quotation mark that is never closed' => ["a,b\n\"x,1\n".str_repeat("y,2\n", 10_000), 'csv', FileRefused::CELL_TOO_LONG];
        yield 'too many columns' => [implode(',', array_fill(0, Ceiling::MOST_COLUMNS + 1, 'x'))."\n", 'csv', FileRefused::TOO_MANY_COLUMNS];
        yield 'too many rows' => ["a,b\n".str_repeat("x,1\n", Ceiling::MOST_ROWS + 1), 'csv', FileRefused::TOO_MANY_ROWS];
        yield 'half a workbook' => ["PK\x03\x04".str_repeat('x', 100), 'xlsx', FileRefused::CUT_OFF];
        yield 'an archive that is no workbook' => [self::archive(['notes.txt' => 'x']), 'xlsx', FileRefused::NOT_KNOWN];
        yield 'a workbook with a macro' => [self::archive(['xl/workbook.xml' => '<workbook/>', 'xl/vbaProject.bin' => 'x']), 'xlsx', FileRefused::MACRO];
        yield 'an archive that unpacks to far more' => [self::archive(['xl/workbook.xml' => '<workbook/>', 'xl/worksheets/sheet1.xml' => str_repeat('<row></row>', 11_000_000)]), 'xlsx', FileRefused::BROKEN];
    }

    #[Test]
    #[DataProvider('whatIsTurnedDown')]
    public function what_is_not_what_it_should_be_is_turned_down_whole(string $said, string $name, string $why): void
    {
        try {
            $this->read($said, $name);
            $this->fail('It was read.');
        } catch (FileRefused $refused) {
            $this->assertSame($why, $refused->why);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function read(string $said, string $name, ?string $letters = null): array
    {
        return TemporaryFolder::during(function (string $folder) use ($said, $name, $letters): array {
            file_put_contents($folder.'/came', $said);
            $letters = str_starts_with($said, 'PK') ? null : LettersOfAFile::of($folder.'/came', $letters);
            $format = Format::of($folder.'/came', $name, $letters);

            if ($letters !== null) {
                LettersOfAFile::writeOver($folder.'/came', $folder.'/read', $letters);
            }

            $rows = [];

            foreach (Format::reader($format)->rows($folder.($letters === null ? '/came' : '/read')) as $line => $row) {
                Format::isAStatement($format) ? $rows[] = $row : $rows[$line] = $row;
            }

            return $rows;
        });
    }

    /** @param  array<string, string>  $parts */
    private static function archive(array $parts): string
    {
        return TemporaryFolder::during(function (string $folder) use ($parts): string {
            $zip = new ZipArchive;
            $zip->open($folder.'/a.zip', ZipArchive::CREATE);
            array_walk($parts, static fn (string $said, string $name) => $zip->addFromString($name, $said));
            $zip->close();

            return (string) file_get_contents($folder.'/a.zip');
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function only(array $rows, string $what): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => $row['what'] === $what));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<mixed>
     */
    private function pick(array $row, string ...$names): array
    {
        return array_map(static fn (string $name): mixed => $row[$name], $names);
    }
}
