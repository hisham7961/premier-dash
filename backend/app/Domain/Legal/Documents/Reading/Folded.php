<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * Text as it is matched, which is never the text as it is quoted.
 *
 * The same word is written several ways in Arabic (أ, إ, آ and ا; ة and ه; ى and ي), with or without
 * its vowel marks, and a figure arrives in either set of digits. Patterns are written once against
 * the folded form. Anything shown to a person is cut from the original, so folding also keeps the
 * position each character came from.
 */
final readonly class Folded
{
    private const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        "\u{00A0}" => ' ', "\u{202F}" => ' ', '’' => "'", '–' => '-', '—' => '-', '‑' => '-',
    ];

    /** Vowel marks, the stretching character, and the marks that steer direction. */
    private const DROPPED = '/[\x{064B}-\x{0652}\x{0670}\x{0640}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    private function __construct(
        public string $original,
        public string $text,
    ) {}

    public static function of(string $original): self
    {
        return new self($original, self::text($original));
    }

    /** Only the folded text, for a line that is matched and not cut. */
    public static function text(string $original): string
    {
        return strtr(preg_replace(self::DROPPED, '', $original) ?? $original, self::LETTERS);
    }

    /**
     * The original characters behind part of the folded text.
     *
     * @param  int  $byte  where the part starts in {@see $text}, in bytes, as `preg_match` gives it
     */
    public function cut(int $byte, int $length): string
    {
        $from = mb_strlen(substr($this->text, 0, $byte));
        $count = mb_strlen(substr($this->text, $byte, $length));

        if (mb_strlen($this->text) === mb_strlen($this->original)) {
            return mb_substr($this->original, $from, $count);
        }

        // Characters were dropped, so find where each kept one stood. A mark belongs to the letter
        // before it, so the piece runs up to the next letter that was kept.
        $at = [];

        foreach (mb_str_split($this->original) as $index => $character) {
            if (preg_match(self::DROPPED, $character) !== 1) {
                $at[] = $index;
            }
        }

        $start = $at[$from] ?? mb_strlen($this->original);

        return mb_substr($this->original, $start, ($at[$from + $count] ?? mb_strlen($this->original)) - $start);
    }

    /**
     * The original with the characters behind some parts of the folded text left out of it. A page that
     * ended inside one still ends there, so what comes after it stays on the page it was on.
     *
     * @param  list<array{int, int}>  $parts  where each starts in {@see $text} and how long it is, in bytes, in
     *                                        order and none reaching into the next
     */
    public function without(array $parts, string $instead): string
    {
        $characters = [];

        foreach (mb_str_split($this->original) as $character) {
            // A mark goes with the letter before it, so none is left standing where a word was.
            if (preg_match(self::DROPPED, $character) === 1 && $characters !== []) {
                $characters[count($characters) - 1] .= $character;
            } elseif (preg_match(self::DROPPED, $character) !== 1) {
                $characters[] = $character;
            }
        }

        [$left, $at, $byte] = ['', 0, 0];

        foreach ($parts as [$start, $length]) {
            $from = $at + mb_strlen(substr($this->text, $byte, $start - $byte));
            $gone = substr($this->text, $start, $length);
            $left .= implode('', array_slice($characters, $at, $from - $at)).$instead.str_repeat("\f", substr_count($gone, "\f"));
            $at = $from + mb_strlen($gone);
            $byte = $start + $length;
        }

        return $left.implode('', array_slice($characters, $at));
    }
}
