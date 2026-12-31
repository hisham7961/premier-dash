<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Domain\Reporting\Files\PageWidth;
use App\Domain\Reporting\Files\PaperTable;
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
}
