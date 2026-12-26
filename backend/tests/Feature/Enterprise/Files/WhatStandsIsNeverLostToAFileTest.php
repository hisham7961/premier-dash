<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Files;

use App\Domain\Connect\Files\Imports;
use App\Models\ConnectImport;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\TestCase;

/** What several files of one account say together: each movement once, none of them lost, and each of them back when a file is taken back. */
final class WhatStandsIsNeverLostToAFileTest extends TestCase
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
    public function a_number_the_bank_gives_again_names_a_second_movement_and_the_first_one_stays(): void
    {
        $files = [
            self::mt940('2026-01-01', '100.000', '2026-01-31', '150.000', [['2026-01-05', '100.000', 'BK1'], ['2026-01-10', '-50.000', 'SO77']]),
            // The standing order goes out again, and the payment is taken back under the number it came with.
            str_replace(':61:2602030203D100', ':61:2602030203RC100', self::mt940('2026-02-01', '150.000', '2026-02-28', '0.000', [['2026-02-03', '-100.000', 'BK1'], ['2026-02-10', '-50.000', 'SO77']], number: '2')),
        ];

        foreach ([$this->ours, $this->ownBooks] as $at => $company) {
            $source = $this->fileSource($company);

            foreach ($at === 0 ? $files : array_reverse($files) as $file) {
                $import = $this->takeFile($source, $this->bring($source, 'statement.sta', $file));
                self::assertNotContains('number_used_again', self::codes($import), 'each statement comes to its closing balance, so nothing has to be asked');
            }

            self::assertSame([['2026-01-05', '100.000000'], ['2026-01-10', '-50.000000'], ['2026-02-03', '-100.000000'], ['2026-02-10', '-50.000000']], self::told($this->standing($source, 'movements')));
        }

        $source = $this->fileSource($this->ours, name: 'Another account');
        $this->takeFile($source, $this->bring($source, 'statement.sta', $files[0]));
        $this->takeFile($source, $this->bring($source, 'statement.sta', $files[1]));
        $movements = $this->standing($source, 'movements');
        self::assertSame([$movements[0]->key, null], [$movements[2]->reverses_key, $movements[3]->reverses_key]);

        // Nothing proves it where the balances do not fit, so a person is asked.
        $import = $this->bring($source, 'march.sta', self::mt940('2026-03-01', '0.000', '2026-03-31', '9.000', [['2026-03-10', '-50.000', 'SO77']], number: '3'));
        self::assertContains('number_used_again', self::codes($import));

        // The same file again finds each of them under the number it has here.
        $again = $this->bring($source, 'february-again.sta', $files[1]."\r\n");
        self::assertSame(3, collect($again->found['findings'])->firstWhere('code', 'already_there')['with']['rows'] ?? 0, 'two movements and a balance');
    }

    #[Test]
    public function a_file_that_is_taken_back_leaves_what_the_others_say_and_can_be_brought_again(): void
    {
        $source = $this->fileSource($this->ours);
        $right = "Date,Transaction ID,Description,Amount,Reference\n2026-01-05,T1,Invented rent,-100.50,R1\n2026-01-20,T2,Invented sale,250.75,R2\n";
        $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'january.csv', $right)));
        $before = $this->facts($source);

        $wrong = $this->takeFile($source, $this->bring($source, 'wrong.csv', str_replace(['Invented sale', 'R2'], ['Something else', 'R9'], $right)."2026-01-21,T3,Not ours,9.25,R3\n"));
        self::assertNotSame($before, $this->facts($source));

        $this->undoFile($source, $wrong);
        self::assertSame($before, $this->facts($source), 'what the file changed is as it was, and what it added is gone');
        $words = fn (): array => array_map(static fn (object $one): bool => $one->about !== null, $this->standing($source, 'movements'));
        self::assertSame([true, false], $words(), 'the words beside a movement are closed and kept once, so those that were written over are gone');
        $this->takeFile($source, $this->bring($source, 'january-again.csv', $right."\n"));
        self::assertSame([[true, true], $before], [$words(), $this->facts($source)], 'and come back with the file that tells them');

        $this->takeFile($source, $this->bring($source, 'wrong.csv', str_replace('Invented sale', 'Something else', $right)."2026-01-21,T3,Not ours,9.25,R3\n"));
        self::assertCount(3, $this->standing($source, 'movements'), 'taken back is not forbidden');
    }

    #[Test]
    public function what_a_later_statement_let_go_is_expected_again_when_that_statement_is_taken_back(): void
    {
        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->bring($source, 'first.xml', self::camt('053', '2026-03-01', '2026-03-05', [['P1', '40.000', 'PDNG', '2026-03-04'], ['B1', '10.000', 'BOOK', '2026-03-02']], '0.000', '10.000')));
        self::assertSame(['B1' => 'booked', 'P1' => 'pending'], $this->states($source));

        $later = $this->takeFile($source, $this->bring($source, 'second.xml', self::camt('053', '2026-03-01', '2026-03-06', [['B1', '10.000', 'BOOK', '2026-03-02']], '0.000', '10.000')));
        self::assertSame(['B1' => 'booked'], $this->states($source));

        $this->undoFile($source, $later);
        self::assertSame(['B1' => 'booked', 'P1' => 'pending'], $this->states($source));
    }

    #[Test]
    public function movements_that_stand_under_other_numbers_are_told_before_they_would_count_twice(): void
    {
        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->bring($source, 'january.sta', self::mt940('2026-01-01', '0.000', '2026-01-31', '75.000', [['2026-01-05', '100.000', 'A1'], ['2026-01-12', '-25.000', 'A2']])));
        $import = $this->readAsProposed($source, $this->bring($source, 'january.csv', "Date,Description,Amount\n2026-01-05,Invented sale,100.00\n2026-01-12,Invented fee,-25.00\n2026-01-13,Invented fee,-1.00\n"));

        self::assertSame(['rows' => 2], collect($import->found['findings'])->firstWhere('code', 'stand_under_another_number')['with'] ?? null);
    }

    #[Test]
    public function statements_of_one_file_that_share_days_bring_each_movement_once(): void
    {
        $source = $this->fileSource($this->ours);
        // Two payments of one amount on one day stay two; the week that is told inside the month adds none.
        $month = self::mt940('2026-01-01', '0.000', '2026-01-31', '27.000', [['2026-01-05', '10.000', ''], ['2026-01-05', '10.000', ''], ['2026-01-20', '7.000', '']]);
        $week = self::mt940('2026-01-04', '0.000', '2026-01-10', '20.000', [['2026-01-05', '10.000', ''], ['2026-01-05', '10.000', '']], number: '2');
        $import = $this->bring($source, 'both.sta', $month.$week);

        self::assertSame(['statements_overlap'], self::codes($import));
        self::assertSame(['rows' => 2], $import->found['findings'][0]['with']);
        $this->takeFile($source, $import);
        self::assertCount(3, $this->standing($source, 'movements'));

        // A day that ends in one statement and goes on in the next is told once by each.
        $other = $this->fileSource($this->ownBooks);
        $halves = self::mt940('2026-01-05', '0.000', '2026-01-05', '10.000', [['2026-01-05', '10.000', '']]).self::mt940('2026-01-05', '10.000', '2026-01-05', '20.000', [['2026-01-05', '10.000', '']], number: '2');
        $import = $this->bring($other, 'halves.sta', $halves);
        self::assertSame([], self::codes($import));
        $this->takeFile($other, $import);
        self::assertCount(2, $this->standing($other, 'movements'));
    }

    #[Test]
    public function a_file_is_looked_at_anew_where_another_one_came_in_since(): void
    {
        $source = $this->fileSource($this->ours);
        $ours = $this->bring($source, 'ours.sta', self::mt940('2026-01-01', '0.000', '2026-01-31', '5.000', [['2026-01-05', '5.000', 'A1']]));
        $theirs = $this->bring($source, 'theirs.sta', self::mt940('2026-02-01', '0.000', '2026-02-28', '6.000', [['2026-02-05', '6.000', 'B1']], account: '0999888777'));
        $this->takeFile($source, $ours);
        $theirs = $this->takeFile($source, $theirs);

        self::assertSame([ConnectImport::LOOKED, 'looked_anew', null], [$theirs->state, $theirs->state_why, $theirs->taken_at]);
        self::assertContains('another_account', self::codes($theirs));
        self::assertCount(1, $this->standing($source, 'movements'));

        // While one comes in no other one of the source does.
        $next = $this->bring($source, 'next.sta', self::mt940('2026-02-01', '5.000', '2026-02-28', '6.000', [['2026-02-05', '1.000', 'A2']]));
        $ours->update(['state' => ConnectImport::TAKING]);
        $this->expectExceptionMessage('another_is_being_taken');
        $this->inCompany($this->ours, $this->owner, fn (): ConnectImport => app(Imports::class)->take($next, $this->owner, (string) $next->looked_digest, [], null));
    }

    #[Test]
    public function a_notice_of_one_movement_says_nothing_of_the_others_of_its_day(): void
    {
        $source = $this->fileSource($this->ours);
        $this->takeFile($source, $this->bring($source, 'first.xml', self::camt('053', '2026-03-01', '2026-03-05', [['P1', '40.000', 'PDNG', '2026-03-04'], ['P2', '30.000', 'PDNG', '2026-03-04']], '0.000', '0.000')));
        $this->takeFile($source, $this->bring($source, 'notice.xml', self::camt('054', null, null, [['P1', '40.000', 'BOOK', '2026-03-04']], null, null, made: '2026-03-06T09:00:00Z')));

        self::assertSame(['P1' => 'booked', 'P2' => 'pending'], $this->states($source));
    }

    #[Test]
    public function what_is_newer_stays_whichever_file_comes_last(): void
    {
        $source = $this->fileSource($this->ours);
        $table = static fn (string $state, string $more = ''): string => "Date,Transaction ID,Description,Amount,Status\n2026-01-05,T1,Invented rent,-100.50,{$state}\n{$more}";
        $this->takeFile($source, $this->readAsProposed($source, $this->bring($source, 'later.csv', $table('Posted', "2026-01-20,T2,Invented sale,9.000,Posted\n"))));
        $this->takeFile($source, $this->bring($source, 'earlier.csv', $table('Pending')));
        self::assertSame(['T1' => 'booked', 'T2' => 'booked'], $this->states($source));

        // The balance a day ended with is not replaced by one of the middle of it.
        $other = $this->fileSource($this->ownBooks);
        $interim = str_replace(':62F:', ':62M:', self::mt940('2026-01-05', '10.000', '2026-01-05', '15.000', [['2026-01-05', '5.000', 'A2']], number: '1'));
        $this->takeFile($other, $this->bring($other, 'day.sta', self::mt940('2026-01-05', '0.000', '2026-01-05', '10.000', [['2026-01-05', '10.000', 'A1']]).$interim));
        self::assertSame(['10.000000'], array_column($this->standing($other, 'balances'), 'amount'));

        // A list of prices does not say when it was made, so whoever brings it says that it is the newer one.
        $prices = $this->fileSource($this->ours, 'table', 'Prices of an invented supplier', 'USD');
        $list = "Item code,Item name,Price,Currency\nA-1,Invented lamp,%s,USD\nA-2,Invented chair,20.00,USD\n";
        $this->takeFile($prices, $this->readAsProposed($prices, $this->bring($prices, 'march.csv', sprintf($list, '12.40'))));
        self::assertSame(['rows' => 1], collect($this->bring($prices, 'february.csv', sprintf($list, '11.00'))->found['findings'])->firstWhere('code', 'changes_what_stands')['with'] ?? null);
    }

    #[Test]
    public function an_amount_in_another_currency_is_kept_in_that_one(): void
    {
        $source = $this->fileSource($this->ours);
        $ofx = "OFXHEADER:100\r\nDATA:OFXSGML\r\nVERSION:102\r\nENCODING:USASCII\r\nCHARSET:1252\r\n\r\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><CURDEF>KWD<BANKACCTFROM><BANKID>1<ACCTID>0100200300<ACCTTYPE>CHECKING</BANKACCTFROM><BANKTRANLIST><DTSTART>20260101<DTEND>20260131"
            .'<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20260105<TRNAMT>-50.00<FITID>F1<NAME>Invented hotel<CURRENCY><CURRATE>0.31<CURSYM>USD</CURRENCY></STMTTRN>'
            .'<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20260106<TRNAMT>-15.500<FITID>F2<NAME>Invented shop<ORIGCURRENCY><CURRATE>0.31<CURSYM>USD</ORIGCURRENCY></STMTTRN></BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>';
        $this->takeFile($source, $this->bring($source, 'card.ofx', $ofx));

        self::assertSame([['-50.000000', 'USD', null], ['-15.500000', 'KWD', 'USD']], array_map(static fn (object $one): array => [$one->amount, $one->currency, $one->original_currency], $this->standing($source, 'movements')));
    }

    /** @return array<string, string> */
    private function states(ConnectSource $source): array
    {
        $states = array_column($this->standing($source, 'movements'), 'state', 'key');
        ksort($states);

        return $states;
    }

    /** @return list<array<string, mixed>> what counts of each movement, without what is only true of one writing of it */
    private function facts(ConnectSource $source): array
    {
        return array_map(static fn (object $one): array => array_diff_key((array) $one, array_flip(['id', 'revision', 'fabric_record_id', 'seen_at', 'taken_at', 'created_at', 'updated_at', 'about'])), $this->standing($source, 'movements'));
    }

    /**
     * @param  list<object>  $movements
     * @return list<array{string, string}>
     */
    private static function told(array $movements): array
    {
        return array_map(static fn (object $one): array => [$one->booked_on, $one->amount], $movements);
    }

    /** @param  list<array{string, string, string, string}>  $entries  number, amount, status, day */
    private static function camt(string $message, ?string $from, ?string $to, array $entries, ?string $opening, ?string $closing, ?string $made = null): string
    {
        [$whole, $one] = $message === '054' ? ['BkToCstmrDbtCdtNtfctn', 'Ntfctn'] : ['BkToCstmrStmt', 'Stmt'];
        $balance = static fn (string $code, ?string $amount, ?string $day): string => $amount === null ? '' : "<Bal><Tp><CdOrPrtry><Cd>{$code}</Cd></CdOrPrtry></Tp><Amt Ccy=\"KWD\">{$amount}</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>{$day}</Dt></Dt></Bal>";
        $its = implode('', array_map(static fn (array $entry): string => "<Ntry><Amt Ccy=\"KWD\">{$entry[1]}</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts>{$entry[2]}</Sts><BookgDt><Dt>{$entry[3]}</Dt></BookgDt><AcctSvcrRef>{$entry[0]}</AcctSvcrRef></Ntry>", $entries));
        $made ??= $to.'T20:00:00Z';
        $span = $from === null ? '' : "<FrToDt><FrDtTm>{$from}T00:00:00Z</FrDtTm><ToDtTm>{$to}T20:00:00Z</ToDtTm></FrToDt>";

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?><Document xmlns=\"urn:iso:std:iso:20022:tech:xsd:camt.{$message}.001.02\"><{$whole}><GrpHdr><MsgId>M1</MsgId><CreDtTm>{$made}</CreDtTm></GrpHdr><{$one}><Id>S1</Id><CreDtTm>{$made}</CreDtTm>{$span}"
            ."<Acct><Id><Othr><Id>0100200300</Id></Othr></Id><Ccy>KWD</Ccy></Acct>{$balance('OPBD', $opening, $from)}{$balance('CLBD', $closing, $to)}{$its}</{$one}></{$whole}></Document>";
    }
}
