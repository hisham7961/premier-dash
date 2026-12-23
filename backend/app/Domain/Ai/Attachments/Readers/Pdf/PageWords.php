<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers\Pdf;

use App\Domain\Ai\Attachments\Limits;
use RuntimeException;

/**
 * What is written on a page, line by line in the order it was drawn.
 *
 * Every letter is put where the page puts it. That is the only way to an Arabic line, which is drawn from the
 * left like everything else, and to a word that a program draws in pieces to move two of its letters closer.
 * A line goes on for as long as what is drawn stands beside it, so the two columns of a contract in two
 * languages stay apart.
 *
 * Only what puts letters on the page is looked at. Paths, colours and pictures say nothing.
 */
final class PageWords
{
    /** How far beside a line something may stand and still be of it, for letters of height one. */
    private const BESIDE = 1.8;

    /** How far above or below it, which a raised figure and a vowel mark do. */
    private const RAISED = 0.5;

    /** A form may hold another. More than this is a file that holds itself. */
    private const FORMS_IN_FORMS = 6;

    /**
     * How much is looked through of one file, in streams as long as one may be, and what a form costs beside
     * its length. A form of a few letters that draws itself twenty times over would never come to an end.
     */
    private const STREAMS_AT_MOST = 8;

    private const A_FORM_COSTS = 10_000;

    private const NUMBER = '[+-]?(?:\d++\.?\d*+|\.\d++)';

    /** What there is to see, each kind with its name behind it. Everything else falls through. */
    private const PIECES = '~(?(DEFINE)(?<said>\((?:[^\\\\()]++|\\\\.|(?&said))*+\))'
        .'(?<held>[^<>()]++|<[0-9A-Fa-f\s]*+>|(?&said)|<<(?&held)*+>>))'
        .'(?|((?&said)|<[0-9A-Fa-f\s]*+>)\s*(Tj|\'|")(*:shown)'
        .'|\[((?:[^\[\]()]++|(?&said))*+)\]\s*TJ(*:spread)'
        .'|(?<![\w.+-])((?:'.self::NUMBER.'\s+){6})(Tm|cm)\b(*:placed)'
        .'|(?<![\w.+-])((?:'.self::NUMBER.'\s+){2})T([dD])\b(*:moved)'
        .'|T(\*)(*:next)'
        .'|/([^\s()<>\[\]{}/%]++)\s+('.self::NUMBER.')\s+Tf\b(*:font)'
        .'|(?<![\w.+-])('.self::NUMBER.')\s+T([cwzLs])\b(*:set)'
        .'|/[^\s()<>\[\]{}/%]*+\s*<<((?&held)*+)>>\s*BDC\b(*:marked)'
        .'|(?<![^\s\])>])(BT|BMC|BDC|EMC|q|Q)(?![^\s\[(</%])(*:word)'
        .'|/([^\s()<>\[\]{}/%]++)\s+Do\b(*:form)'
        .'|(?<!\S)BI\s(?:.*?)\sID\s.*?\sEI(?!\S)(*:picture)'
        .'|(?&said)(*:aside)'
        .')~s';

    private int $left;

    /** @var list<PageLine> */
    private array $lines = [];

    private bool $missed = false;

    /** @var array<string, PdfFont> by the object it is described in */
    private array $fonts = [];

    /** @var list<array{says: string, from: float, to: float, at: ?array{float, float, float, float}}|null> what stands for letters that are drawn, for each part that is marked */
    private array $instead = [];

    /** @var array{turned: list<float>, font: PdfFont, size: float, apart: float, words: float, wide: float, down: float, raised: float} */
    private array $state;

    /** @var list<array<string, mixed>> */
    private array $kept = [];

    /** @var list<float> */
    private array $pen = [1, 0, 0, 1, 0, 0];

    /** @var list<float> where the line that is being written began */
    private array $margin = [1, 0, 0, 1, 0, 0];

    /** @param  array<string, string>  $elsewhere  fonts of the file by the name they are used under, for a page that does not say */
    public function __construct(private readonly PdfObjects $file, private readonly array $elsewhere = [])
    {
        $this->state = $this->atFirst();
        $this->left = self::STREAMS_AT_MOST * Limits::inflatedStreamBytes();
    }

    /**
     * The lines of one page.
     *
     * @return list<string>
     */
    public function on(string $content, string $resources): array
    {
        $this->lines = $this->instead = $this->kept = [];
        $this->missed = false;
        $this->state = $this->atFirst();
        $this->draw($content, $resources, 0);

        return PageLine::read($this->lines);
    }

    /** Whether the page read last has something on it that could not be opened. */
    public function missedSomething(): bool
    {
        return $this->missed;
    }

    /** Whether there was more on the pages than is looked through. */
    public function stoppedShort(): bool
    {
        return $this->left < 0;
    }

    /** Of how many fonts it was known what their codes stand for. */
    public function mapped(): int
    {
        return count(array_filter($this->fonts, static fn (PdfFont $font): bool => $font->hasAMap()));
    }

    private function draw(string $content, string $resources, int $deep): void
    {
        $this->left -= strlen($content) + ($deep > 0 ? self::A_FORM_COSTS : 0);

        if ($this->stoppedShort()) {
            return;
        }

        $fonts = $this->file->under($resources, 'Font') ?? '';
        $forms = $this->file->under($resources, 'XObject') ?? '';

        preg_replace_callback(self::PIECES, function (array $piece) use ($fonts, $forms, $resources, $deep): string {
            match ($piece['MARK']) {
                'shown' => $this->shown($piece[3], $piece[4]),
                'spread' => $this->show(self::parts($piece[3])),
                'placed' => $this->placed(self::numbers($piece[3]), $piece[4] === 'cm'),
                'moved' => $this->moved(self::numbers($piece[3]), $piece[4] === 'D'),
                'next' => $this->next(),
                'font' => $this->use($this->font($fonts, $piece[3]), (float) $piece[4]),
                'set' => $this->set($piece[4], (float) $piece[3]),
                'marked' => $this->mark($piece[3]),
                'word' => $this->word($piece[3]),
                'form' => $this->form($forms, $piece[3], $resources, $deep),
                default => null,
            };

            return '';
        }, $content) ?? throw new RuntimeException('A page could not be taken apart.');
    }

    private function word(string $word): void
    {
        match ($word) {
            'q' => $this->kept[] = $this->state,
            'Q' => $this->state = array_pop($this->kept) ?? $this->state,
            'EMC' => $this->unmark(),
            'BMC', 'BDC' => $this->instead[] = null,
            default => $this->pen = $this->margin = [1, 0, 0, 1, 0, 0],
        };
    }

    private function set(string $which, float $to): void
    {
        match ($which) {
            'c' => $this->state['apart'] = $to,
            'w' => $this->state['words'] = $to,
            'z' => $this->state['wide'] = $to / 100,
            'L' => $this->state['down'] = $to,
            default => $this->state['raised'] = $to,
        };
    }

    private function use(PdfFont $font, float $size): void
    {
        $this->state['font'] = $font;
        $this->state['size'] = $size;
    }

    /** @param  list<float>  $to */
    private function placed(array $to, bool $page): void
    {
        if ($page) {
            $this->state['turned'] = self::times($to, $this->state['turned']);
        } else {
            $this->pen = $this->margin = $to;
        }
    }

    /** @param  list<float>  $by */
    private function moved(array $by, bool $apart): void
    {
        if ($apart) {
            $this->state['down'] = -$by[1];
        }

        $this->pen = $this->margin = self::times([1, 0, 0, 1, $by[0], $by[1]], $this->margin);
    }

    private function next(): void
    {
        $this->moved([0.0, -$this->state['down']], false);
    }

    private function shown(string $words, string $how): void
    {
        if ($how !== 'Tj') {
            $this->next();
        }

        $this->show(self::parts($words));
    }

    /** @param  list<string|float>  $parts  codes, and how far to go back between them in thousandths */
    private function show(array $parts): void
    {
        ['font' => $font, 'size' => $size, 'apart' => $apart, 'words' => $words, 'wide' => $wide, 'raised' => $raised] = $this->state;
        $at = self::times($this->pen, $this->state['turned']);
        $long = hypot($at[0], $at[1]);
        $height = abs($size) * hypot($at[2], $at[3]);
        $gone = 0.0;
        $letters = [];
        [$least, $most] = [INF, -INF];
        // Along the line and across it, whichever way the line lies on the page.
        [$x, $y] = $long > 0.0 ? [$at[0] / $long, $at[1] / $long] : [1.0, 0.0];
        [$left, $base] = [$at[4] + $raised * $at[2], $at[5] + $raised * $at[3]];
        $start = $left * $x + $base * $y;

        foreach ($parts as $part) {
            if (is_float($part)) {
                $gone -= $part / 1000 * $size * $wide;

                continue;
            }

            foreach ($font->read($part) as [$says, $width, $isASpace]) {
                $ends = $gone + ($width * $size + $apart) * $wide;
                $from = $start + min($gone, $ends) * $long;
                $to = $start + max($gone, $ends) * $long;
                [$least, $most] = [min($least, $from), max($most, $to)];
                $gone = $ends + ($isASpace ? $words * $wide : 0.0);
                // A stroke that only lengthens a word says nothing, and there is no gap where it stands.
                $letters[] = [$from, $to, $says];
            }
        }

        $this->pen = self::times([1, 0, 0, 1, $gone, 0], $this->pen);

        if ($height <= 0.0 || $most < $least) {
            return;
        }

        $this->put($letters, $least, $most, [$x, $y, $base * $x - $left * $y, $height]);
    }

    /**
     * @param  list<array{0: float, 1: float, 2: string}>  $letters
     * @param  array{float, float, float, float}  $at  which way the line lies, how far across the page, and how high its letters are
     */
    private function put(array $letters, float $from, float $to, array $at): void
    {
        foreach (array_reverse(array_keys($this->instead)) as $one) {
            if ($this->instead[$one] === null) {
                continue;
            }

            // The file says what these drawings mean, all of them together.
            $this->instead[$one]['at'] ??= $at;

            if (abs($this->instead[$one]['at'][2] - $at[2]) <= $at[3]) {
                $this->instead[$one]['from'] = min($this->instead[$one]['from'], $from);
                $this->instead[$one]['to'] = max($this->instead[$one]['to'], $to);
            }

            return;
        }

        if ($letters === []) {
            return;
        }

        $line = $this->lines[count($this->lines) - 1] ?? null;

        if ($line === null || ! $line->goesOnWith($from, $to, $at, self::BESIDE, self::RAISED)) {
            $line = $this->lines[] = new PageLine($at);
        }

        $line->take($letters, $from, $to, $at[3]);

        // Part of a line may be drawn from its far end on, and then it comes up to the rest of it.
        $before = $this->lines[count($this->lines) - 2] ?? null;

        if ($before !== null && $before->isMetBy($line, self::BESIDE, self::RAISED)) {
            array_pop($this->lines);
        }
    }

    private function mark(string $with): void
    {
        $says = preg_match('~/ActualText\s*(\((?:[^\\\\()]++|\\\\.)*+\)|<[0-9A-Fa-f\s]*+>)~s', $with, $found) === 1 ? self::said((string) self::parts($found[1])[0]) : null;
        $this->instead[] = $says === null ? null : ['says' => $says, 'from' => INF, 'to' => -INF, 'at' => null];
    }

    private function unmark(): void
    {
        $meant = array_pop($this->instead);

        if ($meant !== null && $meant['at'] !== null && $meant['says'] !== '') {
            $this->put([[$meant['from'], $meant['to'], PdfFont::ordinary($meant['says'])]], $meant['from'], $meant['to'], $meant['at']);
        }
    }

    private function form(string $forms, string $name, string $resources, int $deep): void
    {
        $number = preg_match('/\/'.preg_quote($name, '/').'\s+(\d+)\s+\d+\s+R\b/', $forms, $found) === 1 ? (int) $found[1] : null;
        $says = $number === null ? null : $this->file->says($number);

        if ($says === null || preg_match('/\/Subtype\s*\/Form\b/', $says) !== 1) {
            return;
        }

        $content = $deep >= self::FORMS_IN_FORMS ? null : $this->file->stream($number);

        if ($content === null) {
            $this->missed = true;

            return;
        }

        $before = [$this->state, $this->kept, $this->pen, $this->margin];

        if (preg_match('/\/Matrix\s*\[([^\]]*)\]/', $says, $found) === 1 && count($turned = self::numbers($found[1])) === 6) {
            $this->state['turned'] = self::times($turned, $this->state['turned']);
        }

        $this->draw($content, $this->file->under($says, 'Resources') ?? $resources, $deep + 1);
        [$this->state, $this->kept, $this->pen, $this->margin] = $before;
    }

    private function font(string $fonts, string $name): PdfFont
    {
        $says = preg_match('/\/'.preg_quote($name, '/').'\s*(?:(\d+)\s+\d+\s+R\b|<<)/', $fonts, $found) === 1
            ? (isset($found[1]) ? $this->file->says((int) $found[1]) : $this->file->under($fonts, preg_quote($name, '/')))
            : $this->elsewhere[$name] ?? null;

        return $says === null ? PdfFont::plain() : $this->fonts[$says] ??= PdfFont::of($this->file, $says);
    }

    /** @return array{turned: list<float>, font: PdfFont, size: float, apart: float, words: float, wide: float, down: float, raised: float} */
    private function atFirst(): array
    {
        return ['turned' => [1, 0, 0, 1, 0, 0], 'font' => PdfFont::plain(), 'size' => 1.0, 'apart' => 0.0, 'words' => 0.0, 'wide' => 1.0, 'down' => 0.0, 'raised' => 0.0];
    }

    /**
     * Codes as they are, and the numbers between them.
     *
     * @return list<string|float>
     */
    private static function parts(string $list): array
    {
        preg_match_all('~(?<said>\((?:[^\\\\()]++|\\\\.|(?&said))*+\))|<([0-9A-Fa-f\s]*+)>|'.self::NUMBER.'~s', $list, $found, PREG_SET_ORDER);

        return array_map(static function (array $one): string|float {
            if (isset($one[2])) {
                $hex = (string) preg_replace('/\s+/', '', $one[2]);

                return (string) hex2bin(strlen($hex) % 2 === 0 ? $hex : $hex.'0');
            }

            return isset($one[1]) ? self::unescaped(substr($one[1], 1, -1)) : (float) $one[0];
        }, $found);
    }

    private static function unescaped(string $said): string
    {
        return ! str_contains($said, '\\') ? $said : (string) preg_replace_callback(
            '/\\\\(?:([0-7]{1,3})|(\r\n|\r|\n)|(.))/s',
            static fn (array $one): string => match (true) {
                isset($one[3]) => ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f"][$one[3]] ?? $one[3],
                // The line of the file ends here and the words do not.
                isset($one[2]) => '',
                default => chr((int) octdec($one[1]) & 0xFF),
            },
            $said,
        );
    }

    /** Words the file gives as words and not as codes of a font. */
    private static function said(string $bytes): string
    {
        return match (true) {
            str_starts_with($bytes, "\xFE\xFF") => (string) mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($bytes, "\xEF\xBB\xBF") => mb_scrub(substr($bytes, 3), 'UTF-8'),
            default => (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };
    }

    /** @return list<float> */
    private static function numbers(string $list): array
    {
        return array_map(floatval(...), preg_split('/\s+/', trim($list)) ?: []);
    }

    /**
     * One change of place after another.
     *
     * @param  list<float>  $one
     * @param  list<float>  $then
     * @return list<float>
     */
    private static function times(array $one, array $then): array
    {
        return [
            $one[0] * $then[0] + $one[1] * $then[2],
            $one[0] * $then[1] + $one[1] * $then[3],
            $one[2] * $then[0] + $one[3] * $then[2],
            $one[2] * $then[1] + $one[3] * $then[3],
            $one[4] * $then[0] + $one[5] * $then[2] + $then[4],
            $one[4] * $then[1] + $one[5] * $then[3] + $then[5],
        ];
    }
}
