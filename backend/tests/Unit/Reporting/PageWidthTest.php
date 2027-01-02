<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Domain\Reporting\Files\PageWidth;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A column of figures is on the page or the page says that it is wider than a sheet. It is never cut off. */
final class PageWidthTest extends TestCase
{
    /** @return array{0: string, 1: float} what the pages are told, and how wide they are in millimetres */
    private function of(int $columns, string $figure, string $language = 'en'): array
    {
        $width = new PageWidth;
        $width->table(array_fill(0, $columns, 'Total in the company currency'));

        foreach (range(0, $columns - 1) as $column) {
            $width->cell($column, $figure, true);
        }

        $style = $width->style($language);

        return [$style, preg_match('/size: ([\d.]+)mm/', $style, $found) === 1 ? (float) $found[1] : 297.0];
    }

    #[Test]
    public function a_table_that_fits_a_sheet_changes_nothing(): void
    {
        self::assertSame('', $this->of(7, '-1,234,567.500')[0]);
    }

    #[Test]
    public function a_wider_one_makes_the_page_wider_and_says_so_in_the_language_of_the_report(): void
    {
        [$style, $wide] = $this->of(20, '-12,345,678.500');
        [, $wider] = $this->of(30, '-12,345,678.500');

        self::assertGreaterThan(20 * 20, $wide, 'twenty figures of fifteen characters are more than two centimetres each');
        self::assertGreaterThan($wide, $wider);
        self::assertStringContainsString('wider than an A4 sheet', $style);
        self::assertStringContainsString('الجدول أعرض من ورقة A4', $this->of(20, '-12,345,678.500', 'ar')[0]);
    }

    #[Test]
    public function a_vowel_mark_takes_no_room_beside_its_letter(): void
    {
        $sheets = array_map(static function (string $word): string {
            $width = new PageWidth;
            $width->table(array_fill(0, 10, 'من'));
            array_map(static fn (int $column) => $width->cell($column, $word, false), range(0, 9));

            return $width->style('ar');
        }, ['المتحققمنهم', 'المُتَحَقَّقُمِنْهُم']);

        self::assertSame(['', ''], $sheets);
    }

    #[Test]
    public function the_widest_of_several_tables_decides(): void
    {
        $width = new PageWidth;
        $width->table(array_fill(0, 24, 'Total'));

        foreach (range(0, 23) as $column) {
            $width->cell($column, '-12,345,678.500', true);
        }

        $width->table(['One']);
        $width->cell(0, 'word', false);

        self::assertNotSame('', $width->style('en'));
    }

    #[Test]
    public function a_long_code_may_be_broken_and_stays_escaped(): void
    {
        $code = str_repeat('a', 60);

        self::assertSame(implode('<wbr>', [str_repeat('a', 24), str_repeat('a', 24), str_repeat('a', 12)]), PageWidth::breakable($code));
        self::assertSame('Two &lt;words&gt;', PageWidth::breakable('Two <words>'));
        self::assertStringNotContainsString('<b', str_replace('<wbr>', '', PageWidth::breakable('<b>'.$code)));
    }

    #[Test]
    public function a_state_of_two_words_keeps_its_width_where_long_texts_want_the_sheet(): void
    {
        $shares = static function (string $state): array {
            $width = new PageWidth;
            $width->table([...array_fill(0, 8, 'Text'), 'State']);

            foreach (range(0, 7) as $at) {
                $width->cell($at, str_repeat('word ', 30), false);
            }

            $width->cell(8, $state, false);

            return $width->shares();
        };

        // 13 letters at some 1.5 mm each and the space beside them, of 273 mm. By length alone it had half of that.
        self::assertGreaterThan(7.0, $shares('in use by now')[8]);
        self::assertEqualsWithDelta(100.0, array_sum($shares('in use by now')), 0.1);
    }
}
