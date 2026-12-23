<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers\Pdf;

use Normalizer;

/**
 * What the codes of one font stand for, and how much room each takes.
 *
 * A font that is put into a file with only the letters it needs numbers them as it likes. Its character map
 * says which letter each number is; without one nobody knows, and the numbers are handed on as they are so
 * that they are seen to be no words.
 */
final class PdfFont
{
    /** A map of more than this many codes is a malformed file, and expanding it would be the whole of the attack. */
    private const MOST_CODES = 70000;

    /** Letters as a program draws them, joined and in one piece with others, which are ordinary letters to a reader. */
    private const DRAWN_FORMS = '/[\x{FB00}-\x{FB06}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}]/u';

    /** How wide Helvetica is, from the space to the tilde, in thousandths. A file need not say it of a font every reader has. */
    private const HELVETICA = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /**
     * @param  array<int, string>  $says  code => letters
     * @param  array<int, float>  $widths  code => width, for letters of height one
     * @param  ?string  $page  the code page of what the map says nothing of, or null where it is known to be nothing
     */
    private function __construct(
        private readonly array $says,
        private readonly array $widths,
        private readonly float $otherwise,
        private readonly bool $twoBytes = false,
        private readonly ?string $page = 'Windows-1252',
    ) {}

    /** A font the file says nothing about. */
    public static function plain(): self
    {
        return new self([], self::known(''), 0.556);
    }

    public static function of(PdfObjects $file, string $font): self
    {
        $map = preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R\b/', $font, $found) === 1 ? $file->stream((int) $found[1]) : null;
        $says = $map === null ? [] : self::map($map);

        if (preg_match('/\/Subtype\s*\/Type0\b/', $font) === 1) {
            $below = $file->under($font, 'DescendantFonts') ?? '';
            $letters = str_contains($below, '<<') ? $below : (string) $file->says(PdfObjects::references($below)[0] ?? -1);

            return new self(
                $says,
                self::ofLetters($file->under($letters, 'W') ?? ''),
                (preg_match('/\/DW\s+([\d.]+)/', $letters, $found) === 1 ? (float) $found[1] : 1000.0) / 1000,
                twoBytes: true,
                page: preg_match('/\/Encoding\s*\/Uni\w+-(?:UCS2|UTF16)-H\b/', $font) === 1 ? 'UTF-16BE' : null,
            );
        }

        $page = str_contains($font, '/MacRomanEncoding') ? 'MACINTOSH' : 'Windows-1252';
        $widths = $file->under($font, 'Widths');

        return new self(
            $says,
            $widths === null ? self::known($font) : self::inARow($widths, $font),
            $widths === null ? 0.556 : 0.0,
            // A map that leaves a code out says that it is no letter, unless the font keeps to a known code page.
            page: $says !== [] && preg_match('/(?:WinAnsi|MacRoman|Standard)Encoding\b/', $font) !== 1 ? null : $page,
        );
    }

    public function hasAMap(): bool
    {
        return $this->says !== [];
    }

    /**
     * @return list<array{0: string, 1: float, 2: bool}> what each code says, how wide it is, and whether it is the
     *                                                   one that is widened where words are spread over a line
     */
    public function read(string $bytes): array
    {
        $read = [];

        foreach ($bytes === '' ? [] : str_split($bytes, $this->twoBytes ? 2 : 1) as $unit) {
            $code = $this->twoBytes ? (ord($unit[0]) << 8) | ord($unit[1] ?? "\0") : ord($unit);
            $read[] = [$this->says[$code] ?? $this->unknown($unit), $this->widths[$code] ?? $this->otherwise, ! $this->twoBytes && $code === 32];
        }

        return $read;
    }

    private function unknown(string $unit): string
    {
        return match (true) {
            // Not every build knows the old Macintosh page, whose plain letters are the same.
            $this->page === 'MACINTOSH' => @iconv($this->page, 'UTF-8', $unit) ?: (string) mb_convert_encoding($unit, 'UTF-8', 'Windows-1252'),
            $this->page !== null => (string) mb_convert_encoding($unit, 'UTF-8', $this->page),
            $this->says !== [] => '',
            // Numbers of drawings with nothing to say what they are.
            default => "\u{FFFD}",
        };
    }

    /**
     * The map a font carries, from its codes to letters.
     *
     *   `<0041> <0061>`                    one code to one letter or to several
     *   `<0041> <0043> <0061>`             a run of codes, from a letter on
     *   `<0041> <0043> [<0061> <0062> …]`  a run of codes to a list of letters
     *
     * @return array<int, string>
     */
    private static function map(string $map): array
    {
        $says = [];
        preg_match_all('/beginbfchar(.*?)endbfchar/s', $map, $single);
        preg_match_all('/beginbfrange(.*?)endbfrange/s', $map, $runs);

        foreach ($single[1] as $section) {
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f\s]*)>/', $section, $pairs, PREG_SET_ORDER);

            foreach ($pairs as [, $code, $letters]) {
                $says[(int) hexdec($code)] = self::letters($letters);
            }
        }

        foreach ($runs[1] as $section) {
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:\[(.*?)\]|<([0-9A-Fa-f\s]*)>)/s', $section, $found, PREG_SET_ORDER);

            foreach ($found as $run) {
                [$from, $to] = [(int) hexdec($run[1]), (int) hexdec($run[2])];

                if (! isset($run[4])) {
                    preg_match_all('/<([0-9A-Fa-f\s]*)>/', $run[3], $each);

                    foreach ($each[1] as $at => $letters) {
                        $says[$from + $at] = self::letters($letters);
                    }

                    continue;
                }

                $first = (string) preg_replace('/\s+/', '', $run[4]);
                [$before, $last] = [substr($first, 0, -4), (int) hexdec(substr($first, -4))];

                for ($code = $from; $code <= $to && count($says) < self::MOST_CODES; $code++) {
                    $says[$code] = self::letters($before.sprintf('%04X', ($last + $code - $from) & 0xFFFF));
                }
            }
        }

        return $says;
    }

    private static function letters(string $hex): string
    {
        $bytes = @hex2bin((string) preg_replace('/\s+/', '', $hex));

        return $bytes === false || $bytes === '' ? '' : self::ordinary((string) mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE'));
    }

    /** Letters as they are written, for the forms they are drawn in. */
    public static function ordinary(string $letters): string
    {
        if (preg_match(self::DRAWN_FORMS, $letters) !== 1) {
            return $letters;
        }

        $plain = Normalizer::normalize($letters, Normalizer::FORM_KC);

        // A vowel mark that is drawn by itself comes with something to stand on, which nobody wrote.
        return $plain === false ? $letters : (string) preg_replace('/^[ \x{0640}](?=\p{Mn}+$)/u', '', $plain);
    }

    /**
     * Widths of a font of many letters: `12 [500 600]` from a code on, `12 40 500` for a run of codes.
     *
     * @return array<int, float>
     */
    private static function ofLetters(string $list): array
    {
        $widths = [];
        preg_match_all('/(\d+)\s*(?:\[([^\]]*)\]|\s(\d+)\s+([\d.]+))/', trim($list, "[] \r\n\t").']', $found, PREG_SET_ORDER);

        foreach ($found as $run) {
            if (isset($run[3])) {
                for ($code = (int) $run[1]; $code <= (int) $run[3] && count($widths) < self::MOST_CODES; $code++) {
                    $widths[$code] = (float) $run[4] / 1000;
                }

                continue;
            }

            foreach (preg_split('/\s+/', trim($run[2]), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $at => $width) {
                $widths[(int) $run[1] + $at] = (float) $width / 1000;
            }
        }

        return $widths;
    }

    /** @return array<int, float> */
    private static function inARow(string $list, string $font): array
    {
        $first = preg_match('/\/FirstChar\s+(\d+)/', $font, $found) === 1 ? (int) $found[1] : 0;
        // A font that is drawn by the file itself says in which measure.
        $measure = preg_match('/\/Subtype\s*\/Type3\b/', $font) === 1
            && preg_match('/\/FontMatrix\s*\[\s*([\d.eE+-]+)/', $font, $found) === 1 ? abs((float) $found[1]) : 0.001;
        $widths = [];

        foreach (preg_split('/\s+/', trim($list, "[] \r\n\t"), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $at => $width) {
            $widths[$first + $at] = (float) $width * $measure;
        }

        return $widths;
    }

    /** @return array<int, float> of a font every reader has, which the file only names */
    private static function known(string $font): array
    {
        $widths = [];

        foreach (self::HELVETICA as $at => $width) {
            $widths[32 + $at] = str_contains($font, 'Courier') ? 0.6 : $width / 1000;
        }

        return $widths;
    }
}
