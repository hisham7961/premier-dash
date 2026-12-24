<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Support\Reading\Folded;
use Normalizer;

/**
 * The words of a paper, in which a passage is found however they write it.
 *
 * A file writes one word in many ways: with letters drawn together or in other forms, with a hyphen where
 * the line ends or a mark nobody sees, a number in groups, and Arabic in the order it is drawn. So both sides
 * are brought to their plain letters, and a passage stands where it is written as it was given, or where its
 * letters and digits are the same and what is written between them does not part them.
 *
 * {@see Folded} is for reading: there one letter stays one letter. The web and the phone mark the places by
 * the same rules (`lib/redaction.js`, `core/redaction.dart`), and all three are held to one list of cases
 * (`tests/Fixtures/passages.json`).
 */
final readonly class HoweverWritten
{
    /** Stands for what was taken out. One length for all, because a length is a hint. */
    public const MARK = '█████';

    /** Fewer characters than this are not looked for: they would stand everywhere. */
    public const SHORTEST = 2;

    /** From so many letters and digits on they are looked for by themselves, without the signs between them. */
    private const ENOUGH = 4;

    /** And from so many on with anything between them, where they are no part of a longer word. */
    private const PLENTY = 6;

    /** What Unicode does not count as another form of the plain letter or sign. */
    private const PLAIN = [
        'ٱ' => 'ا', 'ى' => 'ي', 'ی' => 'ي', 'ة' => 'ه', 'ە' => 'ه', 'ہ' => 'ه', 'ھ' => 'ه', 'ک' => 'ك', 'ڪ' => 'ك',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'đ' => 'd', 'ł' => 'l', 'ı' => 'i', 'ς' => 'σ',
        '٫' => '.', '٬' => ',', '،' => ',', '؛' => ';', '؟' => '?', '٪' => '%', '⁄' => '/', '−' => '-',
        '‘' => "'", '’' => "'", '‚' => "'", '‛' => "'", '′' => "'", 'ʹ' => "'", 'ʻ' => "'", 'ʼ' => "'", 'ʽ' => "'", 'ʾ' => "'", 'ʿ' => "'", '`' => "'",
        '“' => '"', '”' => '"', '„' => '"', '‟' => '"', '«' => '"', '»' => '"',
    ];

    private const SPACE = '/[\p{Z}\t-\r\x{85}]/u';

    private const LINE_END = '/[\n\v\r\x{85}\x{2028}\x{2029}]/u';

    /** Marks over and under a letter, those nobody sees, and the stretching character. */
    private const DROPPED = '/[\p{M}\p{Cf}\p{Cc}\x{0640}]/u';

    /** At the end of a name they are no part of it: the number of a note, the sign of a trade mark. */
    private const RAISED = '/[\x{B2}\x{B3}\x{B9}\x{2070}\x{2074}-\x{2079}\x{2120}\x{2122}]/u';

    private const SOFT_HYPHEN = "\u{AD}";

    /** A place where something was taken out joins nothing, so its mark is among them. */
    private const LETTER = '/[\p{L}\p{N}█]/u';

    private const FROM_THE_RIGHT = '\p{Arabic}\p{Hebrew}';

    /** @var array{0: string, 1: list<int>} all but the spaces, and for each byte of it which character it is of */
    private array $signs;

    /** @var array{0: string, 1: list<int>} the letters and digits alone, in the same way */
    private array $letters;

    /**
     * @param  list<string>  $characters  the plain ones, in order
     * @param  list<int>  $begins  where in the words each of them begins, in bytes
     */
    private function __construct(
        private string $words,
        private array $characters,
        private array $begins,
    ) {
        $this->signs = self::only('/[^ \n\f]/', $characters);
        $this->letters = self::only(self::LETTER, $characters);
    }

    public static function of(string $words): self
    {
        [$characters, $begins, $at, $plain, $all] = [[], [], 0, [], mb_str_split($words)];

        foreach ($all as $index => $character) {
            // A soft hyphen is drawn only where a line ends.
            $isDrawn = $character === self::SOFT_HYPHEN && preg_match(self::SPACE, $all[$index + 1] ?? '') === 1;

            foreach ($isDrawn ? ['-'] : $plain[$character] ??= mb_str_split(self::plain($character)) as $one) {
                $characters[] = $one;
                $begins[] = $at;
            }

            $at += strlen($character);
        }

        return new self($words, $characters, $begins);
    }

    public static function isTooShort(string $passage): bool
    {
        return self::of($passage)->isShort();
    }

    /**
     * Every place a passage stands in, inside a longer word too.
     *
     * @return list<array{int, int}> from and up to where in the words, in bytes, in order and none touching the next
     */
    public function placesOf(string $passage): array
    {
        $sought = self::of($passage);

        return $sought->isShort() ? [] : self::together(array_merge(...array_map(
            $this->matching(...),
            $sought->canBeDrawnFromTheRight() ? [$sought, ...$sought->asDrawn()] : [$sought],
        )));
    }

    /** @param  list<string>  $passages */
    public function says(array $passages): bool
    {
        return array_any($passages, fn (string $passage): bool => $this->placesOf($passage) !== []);
    }

    /**
     * Whether a passage can be made out more often here than in the words this was printed from.
     *
     * What is read out of a printed file can have a line end where two letters were moved together, and Arabic
     * in the order it was drawn. So the letters and digits alone are counted, whatever is between them: what
     * they make by chance is in both.
     *
     * @param  list<string>  $passages
     */
    public function saysMoreOf(array $passages, self $than): bool
    {
        return array_any($passages, fn (string $passage): bool => $this->tracesOf($passage) > $than->tracesOf($passage));
    }

    /**
     * The words without some places. A page that ended inside one still ends there, so what comes after it
     * stays on the page it was on.
     *
     * @param  list<array{int, int}>  $places
     */
    public function without(array $places): string
    {
        [$left, $at] = ['', 0];

        foreach (self::together($places) as [$from, $to]) {
            $left .= substr($this->words, $at, $from - $at).self::MARK.str_repeat("\f", substr_count($this->words, "\f", $from, $to - $from));
            $at = $to;
        }

        return $left.substr($this->words, $at);
    }

    private function isShort(): bool
    {
        return mb_strlen(trim(implode('', $this->characters))) < self::SHORTEST;
    }

    private function tracesOf(string $passage): int
    {
        $sought = self::of($passage);

        return array_sum(array_map(fn (self $one): int => mb_strlen($one->letters[0]) < self::ENOUGH
            ? count($this->matches($this->signs, $one->signs, $this->isAsGiven(...)))
            : substr_count($this->letters[0], $one->letters[0]), [$sought, ...$sought->asDrawn()]));
    }

    /**
     * Fewer letters than are looked for by themselves are another word when they are turned round, and words
     * of a script that is written from the left keep their order.
     */
    private function canBeDrawnFromTheRight(): bool
    {
        return mb_strlen($this->letters[0]) >= self::ENOUGH
            && preg_match('/['.self::FROM_THE_RIGHT.']|^\P{L}*$/u', $this->letters[0]) === 1;
    }

    /**
     * As many files hold Arabic: in the order it is drawn, seen from the left. Each number in it is written the
     * way it is read, and so are the words of another script. Lam and alef are one letter in most fonts and
     * two in some.
     *
     * @return list<self>
     */
    private function asDrawn(): array
    {
        [$right, $drawn] = [self::FROM_THE_RIGHT, []];

        foreach (['لا|', ''] as $asOne) {
            preg_match_all("/{$asOne}(?![{$right}])\\p{L}(?:[^{$right}]*[^{$right}\\s])?|\\p{N}(?:[^{$right}\\s]*\\p{N})?|./su", implode('', $this->characters), $parts);
            $drawn[] = implode('', array_reverse($parts[0]));
        }

        return array_map(static fn (string $one): self => new self('', mb_str_split($one), []), array_values(array_unique($drawn)));
    }

    /**
     * Two that overlap or touch leave one gap.
     *
     * @param  list<array{int, int}>  $places
     * @return list<array{int, int}>
     */
    private static function together(array $places): array
    {
        sort($places);
        $parts = [];

        foreach ($places as [$from, $to]) {
            $last = count($parts) - 1;

            if ($last >= 0 && $from <= $parts[$last][1]) {
                $parts[$last][1] = max($parts[$last][1], $to);
            } else {
                $parts[] = [$from, $to];
            }
        }

        return $parts;
    }

    /** @return list<array{int, int}> */
    private function matching(self $sought): array
    {
        $count = mb_strlen($sought->letters[0]);

        return [
            ...$this->matches($this->signs, $sought->signs, $this->isAsGiven(...)),
            ...$count < self::ENOUGH ? [] : $this->matches($this->letters, $sought->letters, fn (array $here, array $there): bool => $this->saysTheSame($here, $there, $count)),
        ];
    }

    /**
     * @param  array{0: string, 1: list<int>}  $of
     * @param  array{0: string, 1: list<int>}  $sought
     * @param  callable(list<int>, list<int>): bool  $isOne  told which characters they are, here and in the passage
     * @return list<array{int, int}>
     */
    private function matches(array $of, array $sought, callable $isOne): array
    {
        [$length, $at, $found] = [strlen($sought[0]), 0, []];

        while ($length > 0 && ($at = strpos($of[0], $sought[0], $at)) !== false) {
            $here = array_slice($of[1], $at, $length);

            if (! $isOne($here, $sought[1])) {
                $at++;

                continue;
            }

            [$last, $at] = [$here[$length - 1], $at + $length];

            // One character can stand for several letters, and is taken out whole.
            for ($next = $last + 1; isset($this->begins[$next]) && $this->begins[$next] === $this->begins[$last]; $next++);

            $found[] = [$this->begins[$here[0]] ?? 0, $this->begins[$next] ?? strlen($this->words)];
        }

        return $found;
    }

    /**
     * Sign by sign, with a space more or less between two words and beside what is no letter. A line can end
     * within a word: many files begin another where two letters were moved together.
     *
     * @param  list<int>  $here
     * @param  list<int>  $there
     */
    private function isAsGiven(array $here, array $there): bool
    {
        return self::holdsTogether($here, $there, fn (int $one, int $other): bool => $this->kindOf($one) === null
            || $this->kindOf($other) === null
            || preg_match('/[\n\f]/', $this->between($one, $other)) === 1);
    }

    /**
     * The same letters and digits, whatever is written where one word of the passage ends and the next begins.
     * They are never a part of a longer number, and a few of them are no part of a longer word either.
     *
     * @param  list<int>  $here
     * @param  list<int>  $there
     */
    private function saysTheSame(array $here, array $there, int $count): bool
    {
        [$first, $last] = [$here[0], $here[count($here) - 1]];
        $goesOn = [$this->kindOfBoth($first - 1, $first), $this->kindOfBoth($last, $last + 1)];
        $isAlone = $goesOn === [null, null];

        return match (true) {
            in_array('digit', $goesOn, true), $count < self::PLENTY && ! $isAlone => false,
            $count >= self::PLENTY && $isAlone => true,
            default => self::holdsTogether($here, $there, $this->isOneWord(...)),
        };
    }

    /**
     * Whether everything written between two of these characters, where the passage has nothing, may stand there.
     *
     * @param  list<int>  $here
     * @param  list<int>  $there
     * @param  callable(int, int): bool  $mayStand
     */
    private static function holdsTogether(array $here, array $there, callable $mayStand): bool
    {
        for ($at = 1; isset($here[$at]); $at++) {
            if ($here[$at] - $here[$at - 1] > 1 && $there[$at] - $there[$at - 1] <= 1 && ! $mayStand($here[$at - 1], $here[$at])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether what stands between two letters leaves them one word: a hyphen, one other sign or the end of a line,
     * and between two digits a space too, because a number is written in groups.
     */
    private function isOneWord(int $one, int $other): bool
    {
        $isNumber = $this->kindOf($one) === 'digit' || $this->kindOf($other) === 'digit';

        return preg_match($isNumber ? '/^\s*\S?\s*$/Du' : '/^(?:[\n\f]*-\s*|\S|\s*[\n\f]\s*)$/Du', $this->between($one, $other)) === 1;
    }

    private function between(int $one, int $other): string
    {
        return implode('', array_slice($this->characters, $one + 1, $other - $one - 1));
    }

    private function kindOfBoth(int $one, int $other): ?string
    {
        $kind = $this->kindOf($one);

        return $kind === $this->kindOf($other) ? $kind : null;
    }

    private function kindOf(int $index): ?string
    {
        $character = $this->characters[$index] ?? '';

        return match (true) {
            ctype_digit($character) => 'digit',
            preg_match('/[\p{L}\p{N}]/u', $character) === 1 => 'letter',
            default => null,
        };
    }

    /**
     * Only the characters of one kind, and for each byte of them which character it is of.
     *
     * @param  list<string>  $characters
     * @return array{0: string, 1: list<int>}
     */
    private static function only(string $kind, array $characters): array
    {
        [$text, $of, $is] = ['', [], []];

        foreach ($characters as $index => $character) {
            if ($is[$character] ??= preg_match($kind, $character) === 1) {
                $text .= $character;

                for ($byte = strlen($character); $byte > 0; $byte--) {
                    $of[] = $index;
                }
            }
        }

        return [$text, $of];
    }

    /** The plain characters behind one of the words, or none. */
    private static function plain(string $character): string
    {
        if (preg_match(self::SPACE, $character) === 1) {
            return match (true) {
                $character === "\f" => "\f",
                preg_match(self::LINE_END, $character) === 1 => "\n",
                default => ' ',
            };
        }

        if (preg_match(self::RAISED, $character) === 1) {
            return '';
        }

        $apart = Normalizer::normalize($character, Normalizer::FORM_KD);
        $plain = preg_replace([self::DROPPED, '/\p{Pd}/u'], ['', '-'], $apart === false ? $character : $apart) ?? $character;

        // An accent by itself is a space with the accent over it.
        return $plain === ' ' ? '' : strtr(mb_strtolower($plain), self::PLAIN);
    }
}
