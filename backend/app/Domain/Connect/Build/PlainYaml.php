<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/**
 * The part of YAML descriptions of interfaces are written in: maps, lists, words with and without quotes, blocks of
 * text, and lists and maps in one line. Whatever else the language can do (names for parts used again, tags that make
 * things, several documents) is refused with its line, because it lets a small text become a large one or a word
 * become an object.
 */
final class PlainYaml
{
    private const DEEPEST = 60;

    private const MOST_LINES = 200_000;

    /** @var list<array{indent: int, text: string, line: int}> */
    private array $lines = [];

    /** @var list<string> as they stand, for blocks of text */
    private array $raw;

    private int $at = 0;

    private function __construct(string $text)
    {
        $this->raw = preg_split('/\r\n|\r|\n/', $text) ?: [];
        count($this->raw) <= self::MOST_LINES || throw NotBuilt::because('too_much');

        foreach ($this->raw as $nth => $line) {
            $plain = rtrim($line);
            $left = ltrim($plain, ' ');

            if ($left === '' || $left[0] === '#' || ($nth < 5 && ($plain === '---' || str_starts_with($plain, '%YAML')))) {
                continue;
            }

            $this->lines[] = ['indent' => strlen($plain) - strlen($left), 'text' => $left, 'line' => $nth + 1];
        }
    }

    /** @throws NotBuilt */
    public static function read(string $text): mixed
    {
        $its = new self($text);

        if ($its->lines === []) {
            return null;
        }

        $read = $its->block($its->lines[0]['indent'], 0);
        isset($its->lines[$its->at]) && $its->no();

        return $read;
    }

    private function no(?int $line = null): never
    {
        throw NotBuilt::because('yaml_line:'.($line ?? $this->lines[$this->at]['line'] ?? count($this->raw)));
    }

    private function block(int $indent, int $depth): mixed
    {
        $depth <= self::DEEPEST || $this->no();
        $first = $this->lines[$this->at];

        return match (true) {
            self::isAnItem($first['text']) => $this->listed($indent, $depth),
            $this->keyOf($first['text']) !== null => $this->mapped($indent, $depth),
            default => $this->scalar($this->lines[$this->at++]['text'], $first['line']),
        };
    }

    private static function isAnItem(string $text): bool
    {
        return $text === '-' || str_starts_with($text, '- ');
    }

    /** @return list<mixed> */
    private function listed(int $indent, int $depth): array
    {
        $all = [];

        while (isset($this->lines[$this->at]) && $this->lines[$this->at]['indent'] === $indent && self::isAnItem($this->lines[$this->at]['text'])) {
            $line = $this->lines[$this->at];
            $rest = ltrim(substr($line['text'], 1), ' ');

            if ($rest === '' || $rest[0] === '#') {
                $this->at++;
                $all[] = $this->under($indent, $depth);

                continue;
            }

            // What stands behind the stroke begins a block of its own, as far in as it stands.
            if (self::isAnItem($rest) || $this->keyOf($rest) !== null) {
                $in = $indent + strlen($line['text']) - strlen($rest);
                $this->lines[$this->at] = ['indent' => $in, 'text' => $rest, 'line' => $line['line']];
                $all[] = $this->block($in, $depth + 1);

                continue;
            }

            $this->at++;
            $all[] = $this->value($rest, $indent, $line['line']);
        }

        isset($this->lines[$this->at]) && $this->lines[$this->at]['indent'] > $indent && $this->no();

        return $all;
    }

    /** @return array<string, mixed> */
    private function mapped(int $indent, int $depth): array
    {
        $all = [];

        while (isset($this->lines[$this->at]) && $this->lines[$this->at]['indent'] === $indent && ($found = $this->keyOf($this->lines[$this->at]['text'])) !== null) {
            $line = $this->lines[$this->at]['line'];
            [$key, $rest] = $found;
            $key !== '<<' && ! array_key_exists($key, $all) || $this->no();
            $this->at++;
            $all[$key] = $rest === '' ? $this->under($indent, $depth, mayBeAList: true) : $this->value($rest, $indent, $line);
        }

        isset($this->lines[$this->at]) && $this->lines[$this->at]['indent'] > $indent && $this->no();

        return $all;
    }

    /** What stands further in, or nothing. A list may stand as far in as the name it belongs to. */
    private function under(int $indent, int $depth, bool $mayBeAList = false): mixed
    {
        $next = $this->lines[$this->at] ?? null;

        return $next !== null && ($next['indent'] > $indent || ($mayBeAList && $next['indent'] === $indent && self::isAnItem($next['text']))) ? $this->block($next['indent'], $depth + 1) : null;
    }

    /** @return array{0: string, 1: string}|null the name and what follows it in the line */
    private function keyOf(string $text): ?array
    {
        if (preg_match('/^(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\']|\'\')*)\')\s*:(?:\s+(.*)|)$/s', $text, $found) === 1) {
            $key = $text[0] === '"' ? $this->quoted('"'.$found[1].'"') : str_replace("''", "'", $found[2]);

            return [$key, self::without($found[3] ?? '')];
        }

        if ($text[0] === '{' || $text[0] === '[' || $text[0] === '"' || $text[0] === "'" || preg_match('/^((?:[^:#]|:(?!\s|$)|(?<!\s)#)+?)\s*:(?:\s+(.*)|)$/s', $text, $found) !== 1) {
            return null;
        }

        return [rtrim($found[1]), self::without($found[2] ?? '')];
    }

    private static function without(string $rest): string
    {
        return $rest !== '' && $rest[0] === '#' ? '' : $rest;
    }

    private function value(string $text, int $indent, int $line): mixed
    {
        if (preg_match('/^([|>])([+-]?)(\d?)([+-]?)\s*(?:#.*)?$/D', $text, $found) === 1) {
            return $this->textBlock($found[1], $indent, $line);
        }

        // A word without quotes, or one in quotes, may go on in the lines below it.
        while (isset($this->lines[$this->at]) && $this->lines[$this->at]['indent'] > $indent && self::isOpen($text)) {
            // Further in, and yet a name with a value: a word cannot have one.
            in_array($text[0], ['"', "'", '{', '['], true) || $this->keyOf($this->lines[$this->at]['text']) === null || $this->no();
            $text .= ' '.$this->lines[$this->at++]['text'];
        }

        return $this->scalar($text, $line);
    }

    private static function isOpen(string $text): bool
    {
        return match ($text[0]) {
            '"' => preg_match('/^"(?:[^"\\\\]|\\\\.)*"\s*(?:#.*)?$/sD', $text) !== 1,
            "'" => preg_match("/^'(?:[^']|'')*'\s*(?:#.*)?$/sD", $text) !== 1,
            '{', '[' => substr_count($text, '{') + substr_count($text, '[') > substr_count($text, '}') + substr_count($text, ']'),
            default => true,
        };
    }

    private function textBlock(string $kind, int $indent, int $line): string
    {
        [$text, $in] = [[], null];

        for ($nth = $line; $nth < count($this->raw); $nth++) {
            $one = rtrim($this->raw[$nth]);
            $left = strlen($one) - strlen(ltrim($one, ' '));

            if ($one !== '' && $left <= $indent) {
                break;
            }

            $in ??= $one === '' ? null : $left;
            $text[] = $one === '' ? '' : substr($one, min($in ?? 0, $left));
        }

        while (isset($this->lines[$this->at]) && $this->lines[$this->at]['line'] <= $nth) {
            $this->at++;
        }

        return trim(implode($kind === '|' ? "\n" : ' ', $text));
    }

    private function scalar(string $text, int $line): mixed
    {
        if ($text[0] === '"' || $text[0] === "'") {
            return $this->quoted((string) preg_replace('/\s+#[^"\']*$/', '', $text), $line);
        }

        if ($text[0] === '{' || $text[0] === '[') {
            $at = 0;
            $read = $this->flow($text, $at, $line, 0);
            preg_match('/^\s*(?:#.*)?$/sD', substr($text, $at)) === 1 || $this->no($line);

            return $read;
        }

        // A name for a part, a part used again, a tag: none of them is read.
        in_array($text[0], ['&', '*', '!', '%', '@', '`'], true) && $this->no($line);

        return self::plain(trim((string) preg_replace('/\s+#.*$/s', '', $text)));
    }

    private function quoted(string $text, ?int $line = null): string
    {
        $text = trim($text);

        if (strlen($text) < 2 || $text[0] !== $text[-1]) {
            $this->no($line);
        }

        if ($text[0] === "'") {
            return str_replace("''", "'", substr($text, 1, -1));
        }

        $read = json_decode((string) preg_replace('/\\\\(?!["\\\\\/bfnrtu])/', '\\\\\\\\', str_replace("\t", '\t', $text)));

        return is_string($read) ? $read : $this->no($line);
    }

    private function flow(string $text, int &$at, int $line, int $depth): mixed
    {
        $depth <= self::DEEPEST || $this->no($line);
        $isMap = $text[$at++] === '{';
        [$all, $key, $word] = [[], null, null];

        while (true) {
            $at += strspn($text, " \t", $at);
            $sign = $text[$at] ?? $this->no($line);

            if ($sign === ($isMap ? '}' : ']') || $sign === ',') {
                $at++;

                if ($isMap && $key !== null) {
                    $all[$key] = $word;
                } elseif (! $isMap && $word !== null) {
                    $all[] = $word;
                }

                [$key, $word] = [null, null];

                if ($sign !== ',') {
                    return $all;
                }

                continue;
            }

            if ($isMap && $sign === ':') {
                $key !== null && ! array_key_exists($key, $all) || $this->no($line);
                $at++;

                continue;
            }

            if ($sign === '{' || $sign === '[') {
                $read = $this->flow($text, $at, $line, $depth + 1);
            } elseif (preg_match('/\G("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\']|\'\')*\')/A', $text, $found, 0, $at) === 1) {
                $at += strlen($found[1]);
                $read = $this->quoted($found[1], $line);
            } elseif (preg_match($isMap && $key === null ? '/\G[^,\[\]{}:#&*!"\']+/A' : '/\G(?:[^,\[\]{}:#]|:(?!\s)|(?<!\s)#)+/A', $text, $found, 0, $at) === 1) {
                $at += strlen($found[0]);
                in_array($found[0][0], ['&', '*', '!'], true) && $this->no($line);
                $read = self::plain(trim($found[0]));
            } else {
                $this->no($line);
            }

            if ($isMap && $key === null) {
                is_scalar($read) || $this->no($line);
                $key = (string) $read;
            } else {
                $word = $read;
            }
        }
    }

    private static function plain(string $text): mixed
    {
        return match (true) {
            $text === '' || $text === '~' || in_array($text, ['null', 'Null', 'NULL'], true) => null,
            in_array($text, ['true', 'True', 'TRUE'], true) => true,
            in_array($text, ['false', 'False', 'FALSE'], true) => false,
            preg_match('/^-?(?:0|[1-9]\d{0,17})$/D', $text) === 1 => (int) $text,
            default => $text,
        };
    }
}
