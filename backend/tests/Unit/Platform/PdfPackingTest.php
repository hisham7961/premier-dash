<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Domain\Support\Pdf\Packing;
use App\Domain\Support\Pdf\PdfRefused;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The ways a PDF packs its bytes. What a page is drawn with is told from its drawing, so each has to open to the last byte. */
final class PdfPackingTest extends TestCase
{
    #[Test]
    #[DataProvider('whatIsPacked')]
    public function it_opens_to_what_was_packed(callable $open, string $packed, string $was): void
    {
        self::assertSame(bin2hex($was), bin2hex($open($packed)));
    }

    /** @return array<string, array{0: callable(string): string, 1: string, 2: string}> */
    public static function whatIsPacked(): array
    {
        $words = str_repeat("BT /F1 12 Tf (words) Tj ET\n", 900);
        $lzw = static fn (string $packed): string => Packing::lzw($packed, 1);

        return [
            'the usual way' => [Packing::flate(...), (string) gzcompress($words), $words],
            'the usual way, with a sum that is wrong' => [Packing::flate(...), substr((string) gzcompress($words), 0, -4).'xxxx', $words],
            'the usual way, with something behind it' => [Packing::flate(...), gzcompress($words)."\r\nand more", $words],
            // The example of the standard itself, ISO 32000-1, 7.4.4.2.
            'by codes' => [$lzw, (string) hex2bin('800B6050220C0C8501'), "\x2D\x2D\x2D\x2D\x2D\x41\x2D\x2D\x2D\x42"],
            'by codes that end without saying so' => [$lzw, (string) hex2bin('800B6050220C0C85'), "\x2D\x2D\x2D\x2D\x2D\x41\x2D\x2D\x2D\x42"],
            'in letters' => [Packing::ascii85(...), "<~87cUR\nD]i,\"\0 Ebo7~> and more", 'Hello World'],
            'in letters, with nothing said shortly' => [Packing::ascii85(...), 'z87cURDZ~>', "\0\0\0\0Hello"],
            'in figures' => [Packing::asciiHex(...), "48 65\n6C6C 6F2> and more", 'Hello '],
            'by how often' => [Packing::runLength(...), "\x02abc\xFEx\x00d\x80 and more", 'abcxxxd'],
        ];
    }

    /** Each row of a table is told by the one above it or by what stands to the left. */
    #[Test]
    public function rows_that_say_how_they_differ_are_told_in_full(): void
    {
        $rows = "\0\x0A\x14\x1E\x28"."\1\x01\x02\x03\x04"."\2\x01\x01\x01\x01"."\3\x02\x02\x02\x02"."\4\x01\x01\x01\x01";

        // Each worked out by hand from the row above it, one colour of a byte each.
        self::assertSame('0a141e28'.'0103060a'.'0204070b'.'0305080b'.'0406090c', bin2hex(Packing::unpredicted($rows, 15, 4, 1, 8)));
        self::assertSame('as it is', Packing::unpredicted('as it is', 1, 4, 1, 8));
    }

    /** @param  callable(): string  $open */
    #[Test]
    #[DataProvider('whatIsNotOpened')]
    public function what_cannot_be_opened_is_refused(callable $open, string $why): void
    {
        try {
            $open();
            self::fail('It was opened.');
        } catch (PdfRefused $refused) {
            self::assertSame($why, $refused->why);
        }
    }

    /** @return array<string, array{0: callable(): string, 1: string}> */
    public static function whatIsNotOpened(): array
    {
        return [
            // A few kilobytes that would fill the memory of the server.
            'it opens to more than there is room for' => [static function (): string {
                $state = deflate_init(ZLIB_ENCODING_DEFLATE);
                self::assertNotFalse($state);
                $packed = '';

                for ($sent = 0; $sent <= Packing::MOST; $sent += 1 << 20) {
                    $packed .= deflate_add($state, str_repeat(' ', 1 << 20), ZLIB_NO_FLUSH);
                }

                return Packing::flate($packed.deflate_add($state, '', ZLIB_FINISH));
            }, PdfRefused::TOO_LARGE],
            'a code nobody made known' => [static fn (): string => Packing::lzw((string) hex2bin('807FC0'), 1), PdfRefused::DAMAGED],
            'letters that are none' => [static fn (): string => Packing::ascii85('v{}~>'), PdfRefused::DAMAGED],
            'figures that are none' => [static fn (): string => Packing::asciiHex('48zz>'), PdfRefused::DAMAGED],
            'rows told in another way' => [static fn (): string => Packing::unpredicted('abc', 2, 3, 1, 8), PdfRefused::DAMAGED],
        ];
    }
}
