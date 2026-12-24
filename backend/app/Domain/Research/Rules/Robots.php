<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

/**
 * What a site's robots file says to a reader of our name.
 *
 * Read as RFC 9309 has it: the groups that name the reader and, only where none does, the ones for
 * everybody; the longest line that fits decides, and between two of one length the one that allows.
 */
final readonly class Robots
{
    private const MOST_LINES = 20_000;

    /**
     * @param  list<array{allows: bool, path: string}>  $lines
     * @param  list<string>  $siteMaps
     */
    private function __construct(private array $lines, public ?int $secondsBetween, public array $siteMaps) {}

    public static function of(string $text, string $reader): self
    {
        $reader = strtolower($reader);
        $groups = ['' => [], '*' => []];
        $delays = [];
        $siteMaps = [];
        $speaksTo = [];
        $isNaming = false;
        $isNamed = false;

        foreach (array_slice(preg_split('/\r\n|\r|\n/', (string) preg_replace('/^\xEF\xBB\xBF/', '', $text)) ?: [], 0, self::MOST_LINES) as $line) {
            $line = trim(explode('#', $line, 2)[0]);

            if (preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $line, $said) !== 1) {
                continue;
            }

            [$word, $value] = [strtolower($said[1]), trim($said[2])];

            if ($word === 'user-agent') {
                $speaksTo = $isNaming ? $speaksTo : [];
                $isNaming = true;
                // A name in the file ends where its own letters end: "Reader/1.0" speaks to "Reader".
                $name = preg_match('/^[a-z_-]+/i', $value, $letters) === 1 ? strtolower($letters[0]) : $value;
                $who = $value === '*' ? '*' : ($name === $reader ? '' : null);
                $isNamed = $isNamed || $who === '';
                $speaksTo[] = $who;

                continue;
            }

            if ($word === 'sitemap') {
                $siteMaps[] = $value;

                continue;
            }

            $isNaming = false;

            foreach (array_unique(array_filter($speaksTo, is_string(...))) as $who) {
                if (($word === 'allow' || $word === 'disallow') && $value !== '') {
                    $groups[$who][] = ['allows' => $word === 'allow', 'path' => self::spelt($value)];
                } elseif ($word === 'crawl-delay' && is_numeric($value) && $value > 0) {
                    $delays[$who] = max($delays[$who] ?? 0, (int) min(86_400, ceil((float) $value)));
                }
            }
        }

        $who = $isNamed ? '' : '*';

        return new self($groups[$who], $delays[$who] ?? null, array_slice(array_values(array_unique($siteMaps)), 0, 50));
    }

    public static function none(): self
    {
        return new self([], null, []);
    }

    /** @param  string  $path  with what follows the question mark */
    public function allows(string $path): bool
    {
        $path = self::spelt($path);
        [$longest, $allows] = [-1, true];

        foreach ($this->lines as $line) {
            $length = strlen($line['path']);

            if (($length > $longest || ($length === $longest && $line['allows'])) && self::fits($line['path'], $path)) {
                [$longest, $allows] = [$length, $line['allows']];
            }
        }

        return $allows;
    }

    /**
     * Whether a path begins as a line of the file has it, where `*` is anything and `$` the end.
     *
     * Piece by piece and never as a pattern of its own: the file is somebody else's, and a pattern made of
     * many stars can take a program for ever.
     */
    private static function fits(string $line, string $path): bool
    {
        $toTheEnd = str_ends_with($line, '$');
        $pieces = explode('*', $toTheEnd ? substr($line, 0, -1) : $line);
        $first = array_shift($pieces);

        if (! str_starts_with($path, $first)) {
            return false;
        }

        $at = strlen($first);
        $last = $pieces === [] ? null : array_pop($pieces);

        foreach ($pieces as $piece) {
            $found = $piece === '' ? $at : strpos($path, $piece, $at);

            if ($found === false) {
                return false;
            }

            $at = $found + strlen($piece);
        }

        return match (true) {
            $last === null => ! $toTheEnd || $at === strlen($path),
            $last === '' => true,
            $toTheEnd => strlen($path) - strlen($last) >= $at && str_ends_with($path, $last),
            default => strpos($path, $last, $at) !== false,
        };
    }

    /** One spelling for both sides: what is sent as it is stands bare, everything else as its number. */
    private static function spelt(string $path): string
    {
        return (string) preg_replace_callback(
            '/%[0-9a-f]{2}|[^\x21-\x7E]/i',
            static fn (array $one): string => match (true) {
                strlen($one[0]) === 1 => rawurlencode($one[0]),
                preg_match('/[A-Za-z0-9._~-]/', rawurldecode($one[0])) === 1 => rawurldecode($one[0]),
                default => strtoupper($one[0]),
            },
            $path,
        );
    }
}
