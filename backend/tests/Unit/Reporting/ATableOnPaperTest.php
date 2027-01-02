<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Domain\Reporting\Files\PageWidth;
use App\Domain\Reporting\Files\PaperTable;
use App\Domain\Reporting\Files\SameButForTheDay;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What a page of the connected companies says first is what its paper leads with, a figure that came as words stands as one, and what all rows say is said once. */
final class ATableOnPaperTest extends TestCase
{
    /**
     * @param  list<list<string|null>>  $rows
     * @return array{0: PaperTable, 1: string}
     */
    private static function written(array $rows, bool $leads = true, string $locale = 'en'): array
    {
        $handle = fopen('php://temp', 'w+b');
        self::assertIsResource($handle);
        $table = new PaperTable(new PageWidth, ['columns' => ['what', 'value', 'more'], 'column_types' => ['text', 'number', 'text'], 'locale' => $locale], isDrawn: false, leads: $leads);
        $table->write($handle, ['What', 'Value', 'More about it'], (static fn () => yield from $rows)());
        rewind($handle);

        return [$table, (string) stream_get_contents($handle)];
    }

    #[Test]
    public function the_first_figure_leads_with_what_it_is_and_the_word_of_an_estimate(): void
    {
        [$table, $html] = self::written([['What is left', 'about 31,585.326 KWD', 'Before the running costs of the company, which stand on a page of their own.'], ['Orders', 'about 1376', null]]);

        self::assertSame(['figure' => '31,585<i>.326</i> <i>KWD</i>', 'says' => '<bdi>What is left</bdi>', 'about' => 'about'], $table->atAGlance());
        // The two stand in line at the end of their column, the quiet word before each.
        self::assertSame(2, substr_count($html, '<i>about</i> <bdi dir="ltr">'));
        self::assertStringContainsString('<bdi dir="ltr">1,376</bdi>', $html);
    }

    #[Test]
    public function of_how_many_it_is_one_stands_beside_it(): void
    {
        self::assertSame(['figure' => '1', 'says' => '<bdi>محدّث</bdi>، <bdi>من أصل 24</bdi>'], self::written([['محدّث', '1', 'من أصل 24'], ['متأخر', '17', null]], locale: 'ar')[0]->atAGlance());
    }

    #[Test]
    public function nought_leads_only_where_every_figure_is_nought(): void
    {
        self::assertStringContainsString('Not paid', self::written([['Not billed', '0.000 KWD', null], ['Not paid', '19917.081 KWD', null], ['Taken twice', '5.000 KWD', null]])[0]->atAGlance()['says'] ?? '');
        self::assertStringContainsString('Not billed', self::written([['Not billed', '0.000 KWD', null], ['Not paid', '0.000 KWD', null]])[0]->atAGlance()['says'] ?? '');
    }

    #[Test]
    public function why_there_is_no_figure_leads_nothing_and_nor_does_another_table(): void
    {
        self::assertNull(self::written([['What is left', 'Not known: No cost is on record for 12 of 40 orders.', null], ['Orders', '40', null]])[0]->atAGlance());
        self::assertNull(self::written([['Discovered', '7', null]], leads: false)[0]->atAGlance());
    }

    /** @param  list<list<string|null>>  $rows */
    private static function ofFindings(array $rows): string
    {
        $handle = fopen('php://temp', 'w+b');
        self::assertIsResource($handle);
        $table = new PaperTable(new PageWidth, ['columns' => ['check', 'note', 'reference', 'currency', 'amount'], 'column_types' => ['text', 'text', 'text', 'text', 'money'], 'locale' => 'en']);
        $table->write($handle, ['Check', 'What was found', 'Record', 'Currency', 'Amount'], (static fn () => yield from $rows)());
        rewind($handle);

        return (string) stream_get_contents($handle);
    }

    #[Test]
    public function what_every_row_says_stands_once_over_the_table_and_takes_no_column(): void
    {
        $html = self::ofFindings([['A', 'Short', '1/A', 'KWD', '5.000'], ['A', 'Other', '2/A', 'KWD', '5.000'], ['A', 'Third', '3/A', 'KWD', '5.000']]);

        self::assertMatchesRegularExpression('~^<p class="note">On every row: <bdi>Currency</bdi>: <b><bdi>KWD</bdi></b>\.</p>\s*<table~', $html);
        // The figures stay, however alike they are, and the row that differs keeps the column.
        self::assertStringContainsString('>.t1 col:nth-child(3),', '>'.str_replace('<style>', '', (string) strstr($html, '<style>')));
        self::assertStringNotContainsString('On every row', self::ofFindings([['A', 'Short', '1/A', 'KWD', '5.000'], ['A', 'Other', '2/A', null, '5.000'], ['A', 'Third', '3/A', 'KWD', '5.000']]));
    }

    #[Test]
    public function the_registered_name_every_row_says_is_said_once_however_long_it_is(): void
    {
        $name = 'Example Medical Supplies Trading Company W.L.L.';
        $html = self::ofFindings([['A', 'Short', $name, 'KWD', '5.000'], ['A', 'Other', $name, 'USD', '5.000'], ['A', 'Third', $name, 'KWD', '5.000']]);

        self::assertMatchesRegularExpression('~^<p class="note">On every row: <bdi>Record</bdi>: <b><bdi>'.preg_quote($name, '~').'</bdi></b>\.</p>\s*<table~', $html);
    }

    #[Test]
    public function the_rows_of_one_check_stand_under_its_name_and_a_column_of_sentences_under_its_rows(): void
    {
        $long = 'At the end of this month the books and the bank do not show the same balance.';
        $html = self::ofFindings([['A', $long, '1/A', 'KWD', '5.000'], ['A', $long, '2/A', 'USD', '6.000'], ['A', 'Matched in part.', '3/A', 'KWD', '7.000']]);

        self::assertSame(1, substr_count($html, 'class="whose"'));
        self::assertSame(3, substr_count($html, '<tr class="told'));
        self::assertStringContainsString('</b> Matched in part.</p>', $html);
    }

    #[Test]
    public function a_table_whose_columns_have_no_kind_is_a_table_of_words(): void
    {
        $handle = fopen('php://temp', 'w+b');
        self::assertIsResource($handle);

        self::assertSame(1, (new PaperTable(new PageWidth, []))->write($handle, ['A', 'B'], (static fn () => yield ['one', 'two'])()));
        rewind($handle);
        self::assertStringContainsString('two', (string) stream_get_contents($handle));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<string>  $headers
     * @param  list<list<string|null>>  $rows
     */
    private static function alone(array $meta, array $headers, array $rows, PageWidth $width = new PageWidth): string
    {
        $handle = fopen('php://temp', 'w+b');
        self::assertIsResource($handle);
        (new PaperTable($width, $meta))->write($handle, $headers, (static fn () => yield from $rows)());
        rewind($handle);

        return (string) stream_get_contents($handle);
    }

    #[Test]
    public function a_heading_that_heads_nothing_is_said_of_the_rows_over_it(): void
    {
        $html = self::alone(['columns' => ['account', 'line', 'amount'], 'column_types' => ['text', 'text', 'money']], ['Account', 'Line', 'Amount'], [
            ['', 'Income', null], ['4000', 'Sales', '10.000'], ['', 'Net profit', '10.000'], ['', 'Compared with the year 2025', null],
        ]);

        self::assertMatchesRegularExpression('~<tr class="part"><td[^>]*><bdi></bdi></td><td><bdi>Income</bdi>~', $html);
        self::assertMatchesRegularExpression('~<tr class="last"><td[^>]*><bdi></bdi></td><td><bdi>Compared with the year 2025</bdi>~', $html);
        self::assertSame(1, substr_count($html, 'class="part"'));
    }

    #[Test]
    public function a_table_without_a_row_makes_no_sheet_wider_and_still_names_its_columns(): void
    {
        $many = array_map(static fn (int $at): string => 'Measurement '.$at, range(1, 30));
        $html = self::alone(['columns' => $many, 'column_types' => []], $many, [], $width = new PageWidth);

        self::assertStringNotContainsString('<table', $html);
        self::assertStringContainsString('<bdi>Measurement 1</bdi>', $html);
        self::assertStringContainsString('<bdi>Measurement 30</bdi>', $html);
        self::assertSame('', $width->style('en'));
        // One that a sheet holds keeps its head.
        self::assertStringContainsString('<th>', self::alone(['columns' => ['a', 'b'], 'column_types' => []], ['Name', 'Amount'], []));
    }

    #[Test]
    public function a_code_is_read_in_its_words_and_one_without_words_stays(): void
    {
        $html = self::alone(['columns' => ['name', 'status'], 'column_types' => ['text', 'text'], 'words' => ['status' => ['on_track' => 'On track']]], ['Name', 'Standing'], [['One', 'on_track'], ['Two', 'another_one']]);

        self::assertStringContainsString('On track', $html);
        self::assertStringNotContainsString('on_track', $html);
        self::assertStringContainsString('another_one', $html);
    }

    #[Test]
    public function suppositions_stand_beside_each_other_with_a_row_for_each_figure(): void
    {
        $keys = ['scenario', 'period', 'revenue_measured', 'revenue_simulated', 'notes'];
        $html = self::alone(['columns' => $keys, 'column_types' => ['text', 'text', 'money', 'money', 'text']], ['Scenario', 'Period', 'Revenue, measured', 'Revenue, simulated', 'What could not be read'], [
            ['Prices up', '2026-09-01..2026-12-31', '100.000', '105.000', null], ['Sell more', '2026-09-01..2026-12-31', '100.000', null, null],
        ]);

        self::assertMatchesRegularExpression('~<th class="num"><bdi>Prices up</bdi></th><th class="num"><bdi>Sell more</bdi></th>~', $html);
        self::assertSame(3, substr_count((string) strstr($html, '<tbody>'), '<tr'));
        self::assertStringContainsString('2026-09-01 – 2026-12-31', $html);
        self::assertStringContainsString('class="new ', $html);
        // Nothing is put where a figure is not known, and a remark nobody made has no row.
        self::assertStringNotContainsString('What could not be read', $html);
    }

    #[Test]
    public function a_statement_in_parts_is_one_table_and_leads_with_what_only_the_whole_has(): void
    {
        $of = static fn (array $last): array => [
            ['Assets', '1010', 'Bank and cash', '50.000', '50.000', 'KWD'], ['Income', '4010', 'Income', '40.000', '40.000', 'KWD'],
            [null, null, 'Total: Income', '40.000', '40.000', 'KWD'], [null, null, 'Total: Result', '30.000', '30.000', 'KWD'], ...$last,
        ];
        $written = static function (array $rows): array {
            $table = new PaperTable(new PageWidth, ['columns' => ['section', 'code', 'line', 'companies', 'total', 'currency'], 'column_types' => ['text', 'text', 'text', 'money', 'money', 'text'], 'currency' => 'KWD']);
            $handle = fopen('php://memory', 'w+b');
            $table->write($handle, ['Part', 'Code', 'Line', 'Companies', 'Total', 'Currency'], (static fn () => yield from $rows)());
            rewind($handle);

            return [(string) stream_get_contents($handle), $table->leads()];
        };
        [$html, $leads] = $written($of([]));

        self::assertSame(1, substr_count($html, '<table'));
        self::assertSame(3, substr_count($html, '<tr class="part">'));
        // The totals have a name over them, and no black band stands there with nothing in it.
        self::assertStringContainsString('<bdi>Totals</bdi>', $html);
        self::assertStringNotContainsString('class="whose"', $html);
        // The head of the file names the currency.
        self::assertStringNotContainsString('On every row', $html);
        self::assertSame(['<bdi>Total: Result</bdi>'], array_column($leads, 'says'));

        [, $leads] = $written($of([[null, null, 'Result of its own owners', null, '20.000', 'KWD'], [null, null, 'Net worth of its own owners', null, '90.000', 'KWD']]));
        self::assertSame(['<bdi>Result of its own owners</bdi>', '<bdi>Net worth of its own owners</bdi>'], array_column($leads, 'says'));
    }

    #[Test]
    public function rows_of_which_one_sentence_is_all_there_is_are_named_together_over_it(): void
    {
        $why = 'The books of this company were read up to 30 December 2026, and these days go on after it.';
        $html = self::alone(['columns' => ['part', 'figure', 'one', 'two'], 'column_types' => ['text', 'text', 'number', 'number']], ['Part', 'Figure', 'First Company', 'Second Company'], [
            ['2026', 'Revenue', $why, $why], ['2026', 'Net profit', $why, $why], ['2026', 'Cash', '5.000', $why],
            ['2025', 'Revenue', '7.000', '8.000'], ['2025', 'Net profit', $why, $why], ['2025', 'Cash', '1.000', '2.000'],
        ]);

        self::assertStringContainsString('<bdi>Revenue</bdi>, <bdi>Net profit</bdi></td>', $html);
        // Said once for the two of them, once for the third, which has a figure, and once under another head.
        self::assertSame(3, substr_count($html, 'class="told"'));
        // A figure keeps its own place, though most of its column are sentences.
        self::assertSame(1, preg_match('~<bdi>Revenue</bdi></td><td[^>]*>.{0,40}7.{0,30}</td><td[^>]*>.{0,40}8~', $html));
        self::assertLessThan(strpos($html, '<bdi>2025</bdi>'), strpos($html, '<bdi>Cash</bdi>'));
    }

    #[Test]
    public function a_reason_longer_than_a_name_stands_under_its_row(): void
    {
        $html = self::alone(['columns' => ['figure', 'value', 'reason'], 'column_types' => ['text', 'money', 'text']], ['Figure', 'Value', 'If unavailable, why'], [
            ['Sales', '1.000', ''], ['Change in points', '', 'This is no share, so it has no change in points to tell.'], ['Profit', '2.000', ''],
        ]);

        self::assertMatchesRegularExpression('~<tr class="told"><td[^>]*><p><b><bdi>If unavailable, why</bdi></b> This is no share~', $html);
    }

    #[Test]
    public function a_name_every_row_has_stands_over_the_table_and_what_tells_the_rows_apart_comes_first(): void
    {
        $meta = ['columns' => ['form', 'from', 'state'], 'column_types' => ['text', 'date', 'text']];
        $heads = ['Form', 'Period from', 'State'];
        $html = self::alone($meta, $heads, [['VAT', '2026-01-01', 'Draft'], ['VAT', '2026-04-01', 'Sent'], ['VAT', '2026-07-01', 'Draft']]);

        self::assertStringContainsString('<p class="note">On every row: <bdi>Form</bdi>: <b><bdi>VAT</bdi></b>.</p>', $html);
        self::assertStringContainsString('.t1 tr>:nth-child(1):not([colspan]){display:none}', $html);
        self::assertStringContainsString('.t1 td:nth-child(2):not([colspan]){font-weight:600}', $html);
        // Where nothing else tells the rows apart the name stays.
        self::assertStringNotContainsString(':nth-child(1):not', self::alone($meta, $heads, [['VAT', '2026-01-01', 'Draft'], ['VAT', '2026-01-01', 'Draft'], ['VAT', '2026-01-01', 'Draft']]));
    }

    #[Test]
    public function the_heading_of_a_statement_without_accounts_stands_over_its_lines(): void
    {
        $html = self::alone(['columns' => ['company', 'account', 'line', 'amount'], 'column_types' => ['text', 'text', 'text', 'money']], ['Company', 'Account', 'Line', 'Amount'], [
            ['Example', null, 'Operating', null], ['Example', null, 'Received', '5.000'], ['Example', null, 'Paid', '-2.000'],
        ]);

        // The cell of the account goes from the heading as it does from every other row, or the heading moves one column on.
        self::assertStringContainsString('<tr class="part"><td></td>', str_replace(['<td><bdi></bdi></td>', '<td class="first"><bdi></bdi></td>'], '<td></td>', $html));
        self::assertStringContainsString('.t1 tr>:nth-child(1):not([colspan]){display:none}', $html);
    }

    #[Test]
    public function a_reason_many_figures_are_missing_for_stands_once_over_the_table(): void
    {
        $meta = ['columns' => ['order', 'left', 'state'], 'column_types' => ['text', 'money', 'text']];
        $why = 'Not known: The products of this order have no recorded cost.';
        $rows = [['1', $why, 'Paid'], ['2', '4.000', 'Sent'], ['3', $why, 'Paid'], ['4', $why, 'Sent'], ['5', 'Not known: The fee of this order has not been told to us yet.', 'Paid'], ['6', $why, 'Sent']];
        $html = self::alone($meta, ['Order', 'Left', 'State'], $rows);

        self::assertSame(1, substr_count($html, 'The products of this order have no recorded cost.'));
        self::assertLessThan(strpos($html, '<table'), strpos($html, 'Where it says no more than “Not known”: The products of this order'));
        self::assertSame(4, substr_count($html, '<bdi>Not known</bdi>'));
        // Another reason keeps its place under its own row, and three rows say it each for itself.
        self::assertSame(1, substr_count($html, 'class="told"'));
        self::assertStringNotContainsString('no more than', self::alone($meta, ['Order', 'Left', 'State'], array_slice($rows, 0, 4)));
    }

    #[Test]
    public function one_figure_among_reasons_is_set_as_a_figure(): void
    {
        $html = self::alone(['columns' => ['account', 'held', 'state'], 'column_types' => ['text', 'number', 'text']], ['Account', 'Restricted', 'State'], [
            ['First', 'Not known: Neither the bank nor anybody here says so.', 'Open'], ['Second', '25194.000', 'Closed'],
        ]);

        self::assertStringContainsString('25,194<i>.000</i>', $html);
        self::assertStringContainsString('<tr class="told">', $html);
    }

    #[Test]
    public function a_statement_in_the_currency_its_head_names_has_no_column_for_it(): void
    {
        $meta = ['columns' => ['company', 'account', 'line', 'amount', 'currency'], 'column_types' => ['text', 'text', 'text', 'money', 'text'], 'currency' => 'KWD'];
        $heads = ['Company', 'Account', 'Line', 'Amount', 'Currency'];
        $rows = [['Example', null, 'Assets', null, null], ['Example', '1010', 'Bank', '5.000', 'KWD'], ['Example', null, 'All assets', '5.000', 'KWD']];

        self::assertStringContainsString('.t1 tr>:nth-child(4):not([colspan]){display:none}', self::alone($meta, $heads, $rows));
        self::assertStringNotContainsString(':nth-child(4):not', self::alone($meta, $heads, [...$rows, ['Example', null, 'Of it', '2.000', 'AED']]));
    }

    #[Test]
    public function a_figure_worked_out_to_many_places_is_read_to_two_with_its_unit_or_without(): void
    {
        $html = self::alone(['columns' => ['what', 'of_before', 'rate'], 'column_types' => ['text', 'number', 'number']], ['What', 'Before', 'Rate'], [
            ['Return', '9.334445 times', '3.270450'], ['Clicks', 'about 0.981521%', '3.270450'], ['Orders, a day', '7.428571', '3.270450'], ['Spent', '75.555 KWD', '3.270450'],
        ]);

        foreach (['9.33 times', 'about 0.98%', '7.43', '75.555 KWD', '3.270450'] as $one) {
            self::assertStringContainsString($one, strip_tags(str_replace(['<i>', '</i>'], '', $html)));
        }
    }

    /**
     * @param  array<string, string>  $columns  the heading of each
     * @param  list<list<string>>  $rows
     */
    private static function ofColumns(array $columns, array $rows): string
    {
        $handle = fopen('php://temp', 'w+b');
        self::assertIsResource($handle);
        (new PaperTable(new PageWidth, ['columns' => array_keys($columns), 'column_types' => array_fill(0, count($columns), 'text'), 'locale' => 'en']))
            ->write($handle, array_values($columns), (static fn () => yield from $rows)());
        rewind($handle);

        return (string) stream_get_contents($handle);
    }

    #[Test]
    public function a_code_stands_under_the_name_it_belongs_to_and_is_not_lost(): void
    {
        $html = self::ofColumns(['key' => 'Line', 'label' => 'Figure', 'rule' => 'Rule'], [['sales:0', 'All sales', 'vat.standard'], ['output_tax', 'Output tax', 'vat.other'], ['input_tax', 'Input tax', 'vat.third']]);

        foreach (['All sales' => 'sales:0', 'Output tax' => 'output_tax', 'Input tax' => 'input_tax'] as $name => $code) {
            self::assertMatchesRegularExpression('~<td[^>]*><bdi>'.$name.'</bdi><small class="code"><bdi>'.$code.'</bdi></small></td>~', str_replace(['<wbr>', "\u{200B}"], '', $html));
        }

        self::assertStringContainsString('col:nth-child(1)', $html);
    }

    #[Test]
    public function an_area_heads_its_rows_within_a_company_and_only_where_they_follow_each_other(): void
    {
        $columns = ['company' => 'Company', 'module' => 'Area', 'kind' => 'Register', 'label' => 'Entry', 'reference' => 'Reference', 'status' => 'Status'];
        $row = static fn (string $company, string $area, int $n): array => [$company, $area, 'Contracts', 'Lease '.$n, 'KW-'.$n, 'In use'];
        $together = self::ofColumns($columns, [$row('One', 'Contracts', 1), $row('One', 'Contracts', 2), $row('One', 'Contracts', 3), $row('One', 'Privacy', 4), $row('Two', 'Privacy', 5), $row('Two', 'Privacy', 6)]);

        self::assertSame(3, substr_count($together, '<tr class="part">'), 'an area is said again where another company begins');
        self::assertSame(2, substr_count($together, '<bdi>Privacy</bdi>'));
        self::assertStringContainsString('<small class="code"><bdi>KW-6</bdi></small>', str_replace(['<wbr>', "\u{200B}"], '', $together));

        $apart = self::ofColumns($columns, [$row('One', 'A', 1), $row('One', 'B', 2), $row('One', 'A', 3), $row('One', 'B', 4), $row('Two', 'A', 5), $row('Two', 'B', 6)]);
        self::assertStringNotContainsString('<tr class="part">', $apart);
    }

    #[Test]
    public function how_a_row_stands_keeps_its_two_words_on_one_line(): void
    {
        self::assertStringContainsString('<td class="tight"><bdi>Not known</bdi></td>', self::ofColumns(['what' => 'What', 'status' => 'State', 'more' => 'More'], [['Sales', 'Not known', 'a'], ['Costs', 'Measured', 'b'], ['Left', 'Estimate', 'c']]));
    }

    #[Test]
    public function what_a_check_found_stands_under_the_sentence_that_is_true_of_it_and_is_counted_first(): void
    {
        $row = static fn (string $check, string $note, string $reference): array => [$check, $note, $reference, 'Journal: BNK1'];
        $html = self::ofColumns(['check' => 'Check', 'note' => 'What was found', 'reference' => 'Record', 'evidence' => 'Evidence'], [
            $row('Bank', 'Not matched.', 'B1'), $row('Bank', 'Matched in part.', 'B2'), $row('Bank', 'Not matched.', 'B3'), $row('Drafts', 'Still a draft.', 'D1'),
        ]);

        // Each sentence once, over all it is true of, and no row lost.
        self::assertSame(1, substr_count($html, 'Not matched.'));
        self::assertMatchesRegularExpression('/Not matched\..*B1.*B3.*Matched in part\..*B2.*Still a draft\..*D1/s', $html);
        // How many each check found comes before the first of them, and a check is named again only quietly.
        self::assertMatchesRegularExpression('/<ul class="found"><li><span><bdi>Bank<\/bdi><b>3<\/b>.*<bdi>Drafts<\/bdi><b>1<\/b>.*class="whose"/s', $html);
        self::assertSame(2, substr_count($html, 'class="whose"'));
        self::assertSame(1, substr_count($html, '<small><bdi>Bank</bdi></small>'));
        self::assertSame(4, substr_count($html, 'Journal: BNK1'));
    }

    #[Test]
    public function what_is_said_of_one_day_after_another_is_said_once_with_all_its_days(): void
    {
        $of = static fn (int $day): string => "The channel told an amount far from the usual on {$day} December 2026. Nobody has looked at it yet.";
        $known = 'Known from 1 November 2026 to 30 December 2026 only.';

        self::assertSame(
            'The channel told an amount far from the usual on 9 and 15 to 17 December 2026. Nobody has looked at it yet. '.$known,
            SameButForTheDay::of(implode(' ', [...array_map($of, [9, 15, 16, 17]), $known]), false),
        );
        self::assertSame('بعيد عن المعتاد في 9 و15 إلى 17 ديسمبر 2026.', SameButForTheDay::of(implode(' ', array_map(static fn (int $day): string => "بعيد عن المعتاد في {$day} ديسمبر 2026.", [9, 15, 16, 17])), true));
        // Twice is no wall, and two days of one sentence are its own.
        self::assertSame($of(9).' '.$of(15), SameButForTheDay::of($of(9).' '.$of(15), false));
        self::assertSame($known.' '.$of(3), SameButForTheDay::of($known.' '.$of(3), false));
    }

    #[Test]
    public function a_statement_of_books_without_numbers_of_accounts_rules_its_totals_and_no_other_line(): void
    {
        $html = self::alone(['columns' => ['account', 'line', 'amount'], 'column_types' => ['text', 'text', 'money'], 'locale' => 'en'], ['Account', 'Line', 'Amount'], [
            ['', 'Assets', null], ['', 'Bank', '10.000'], ['', 'Total assets', '10.000'],
            ['', 'From the entries of this company\'s own books. No tax return, invoice or bank statement was read for it.', null],
        ]);

        self::assertSame(1, substr_count($html, 'class="sum'));
        self::assertMatchesRegularExpression('/class="sum[^>]*>.*Total assets/s', $html);
        self::assertStringContainsString('<p>From the entries', $html);
    }
}
