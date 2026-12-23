<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * The objects of a PDF, and its pages in their order.
 *
 * Structure and nothing else: no text is read, no picture is opened, and nothing in the file is run.
 * A name, a number, a word and a string are kept as the characters they are written in, so what is
 * written out again is what was there. One that is locked with a password is refused, whoever has it.
 */
final class PdfFile
{
    private const DEEPEST = 100;

    /** Most bytes one packed table of the file may open to. */
    private const MOST = 64 * 1024 * 1024;

    private const INHERITED = ['Resources', 'MediaBox', 'CropBox', 'Rotate'];

    /** @var array<int, int|array{0: int, 1: int}|null> its place in the file, or the stream that holds it, or null once deleted */
    private array $where = [];

    /** @var array<int, mixed> */
    private array $read = [];

    /** @var array<int, array<int, mixed>> */
    private array $unpacked = [];

    private ?PdfDict $trailer = null;

    /** @var list<array{0: int, 1: PdfDict}> */
    private array $pages = [];

    private function __construct(private readonly string $bytes) {}

    /** @throws PdfRefused */
    public static function open(string $bytes): self
    {
        $start = strpos(substr($bytes, 0, 1024), '%PDF-');

        if ($start === false) {
            throw PdfRefused::damaged();
        }

        $file = new self($start === 0 ? $bytes : substr($bytes, $start));

        try {
            $file->readTables();
            $file->pages = $file->findPages();
        } catch (PdfRefused $why) {
            if ($why->why === PdfRefused::LOCKED) {
                throw $why;
            }

            // Its table of contents is wrong, which many programs write and every reader puts up with.
            $file->lookThroughIt();
            $file->pages = $file->findPages();
        }

        return $file;
    }

    /** @return list<array{0: int, 1: PdfDict}> each page's number and what it says, with what it inherits */
    public function pages(): array
    {
        return $this->pages;
    }

    public function catalogue(): PdfDict
    {
        $root = $this->resolve($this->trailer?->of['Root'] ?? null);

        return $root instanceof PdfDict ? $root : throw PdfRefused::damaged();
    }

    /** The object with this number, or null where there is none. */
    public function object(int $number): mixed
    {
        if (array_key_exists($number, $this->read)) {
            return $this->read[$number];
        }

        $place = $this->where[$number] ?? null;

        if ($place === null) {
            return null;
        }

        $value = is_array($place) ? ($this->unpack($place[0])[$number] ?? null) : $this->at($place, $number);

        // What carries bytes is read again when it is wanted: keeping each would hold the file twice.
        return $value instanceof PdfStream ? $value : $this->read[$number] = $value;
    }

    /** What a value stands for, once every "the object with this number" in the way has been followed. */
    public function resolve(mixed $value): mixed
    {
        for ($steps = 0; $value instanceof PdfRef; $steps++) {
            $value = $steps > self::DEEPEST ? throw PdfRefused::damaged() : $this->object($value->number);
        }

        return $value;
    }

    /** A name as it is meant. One can be written with a letter spelled out, which hides it from whoever looks for it. */
    public static function name(string $written): string
    {
        return (string) preg_replace_callback('~#([0-9A-Fa-f]{2})~', static fn (array $code): string => chr((int) hexdec($code[1])), $written);
    }

    /** The bytes of a stream packed the usual way, or as they are. Any other way is not needed here and is refused. */
    public function opened(PdfStream $stream): string
    {
        $filter = $this->resolve($stream->dict->of['Filter'] ?? $stream->dict->of['F'] ?? null);
        $filters = is_array($filter) ? array_map($this->resolve(...), $filter) : ($filter === null ? [] : [$filter]);

        if ($filters === []) {
            return $stream->raw;
        }

        if (! in_array($filters, [['/FlateDecode'], ['/Fl']], true)) {
            throw PdfRefused::damaged();
        }

        $how = $this->resolve($stream->dict->of['DecodeParms'] ?? $stream->dict->of['DP'] ?? null);
        $how = is_array($how) ? $this->resolve($how[0] ?? null) : $how;
        $said = fn (string $key, int $else): int => $how instanceof PdfDict && is_numeric($found = $this->resolve($how->of[$key] ?? null)) ? (int) $found : $else;
        $bytes = self::inflated($stream->raw);

        return $said('Predictor', 1) < 10
            ? $bytes
            : self::withoutPrediction($bytes, max(1, $said('Columns', 1)), max(1, intdiv($said('Colors', 1) * $said('BitsPerComponent', 8) + 7, 8)), intdiv($said('Colors', 1) * $said('BitsPerComponent', 8) * $said('Columns', 1) + 7, 8));
    }

    /** Follow the tables from the newest to the oldest. The newest word on an object is the one that counts. */
    private function readTables(): void
    {
        $at = strrpos($this->bytes, 'startxref');

        if ($at === false || preg_match('~\Gstartxref[\x00\s]+(\d+)~A', $this->bytes, $found, 0, $at) !== 1) {
            throw PdfRefused::damaged();
        }

        $next = [(int) $found[1]];
        $seen = [];

        while (($offset = array_shift($next)) !== null) {
            if (isset($seen[$offset])) {
                continue;
            }

            $seen[$offset] = true;
            $says = $this->table($offset);
            $this->trailer ??= $says;

            foreach (['XRefStm', 'Prev'] as $key) {
                if (is_numeric($says->of[$key] ?? null)) {
                    $next[] = (int) $says->of[$key];
                }
            }
        }

        $this->refuseIfLocked();
    }

    private function table(int $offset): PdfDict
    {
        $at = $offset;
        $this->skip($this->bytes, $at);

        if (substr($this->bytes, $at, 4) !== 'xref') {
            $stream = $this->at($offset);

            return $stream instanceof PdfStream ? $this->packedTable($stream) : throw PdfRefused::damaged();
        }

        $at += 4;

        while (preg_match('~\G[\x00\s]*(\d+)[\x00\s]+(\d+)(?=[\x00\s])~A', $this->bytes, $found, 0, $at) === 1) {
            $at += strlen($found[0]);

            for ($i = 0; $i < (int) $found[2]; $i++) {
                if (preg_match('~\G[\x00\s]*(\d+)[\x00\s]+\d+[\x00\s]+([nf])~A', $this->bytes, $row, 0, $at) !== 1) {
                    throw PdfRefused::damaged();
                }

                $at += strlen($row[0]);
                $this->put((int) $found[1] + $i, $row[2] === 'n' ? (int) $row[1] : null);
            }
        }

        $this->skip($this->bytes, $at);

        if (substr($this->bytes, $at, 7) !== 'trailer') {
            throw PdfRefused::damaged();
        }

        $at += 7;
        $says = $this->value($this->bytes, $at);

        return $says instanceof PdfDict ? $says : throw PdfRefused::damaged();
    }

    /** The same table, as newer files write it: packed, in columns of bytes. */
    private function packedTable(PdfStream $stream): PdfDict
    {
        $numbers = fn (string $key): array => array_map('intval', array_filter((array) $this->resolve($stream->dict->of[$key] ?? []), is_numeric(...)));
        $wide = $numbers('W');
        $of = $numbers('Index') ?: [0, (int) ($stream->dict->of['Size'] ?? 0)];
        $row = (int) array_sum($wide);

        if (count($wide) !== 3 || $row < 1 || $row > 32) {
            throw PdfRefused::damaged();
        }

        $rows = $this->opened($stream);
        $at = 0;

        for ($part = 0; $part + 1 < count($of); $part += 2) {
            for ($i = 0; $i < $of[$part + 1] && $at + $row <= strlen($rows); $i++, $at += $row) {
                $kind = $wide[0] === 0 ? 1 : self::number(substr($rows, $at, $wide[0]));
                $second = self::number(substr($rows, $at + $wide[0], $wide[1]));
                $third = self::number(substr($rows, $at + $wide[0] + $wide[1], $wide[2]));
                $this->put($of[$part] + $i, match ($kind) {
                    1 => $second,
                    2 => [$second, $third],
                    default => null,
                });
            }
        }

        return $stream->dict;
    }

    /** @param  int|array{0: int, 1: int}|null  $place */
    private function put(int $number, int|array|null $place): void
    {
        if (! array_key_exists($number, $this->where)) {
            $this->where[$number] = $place;
        }
    }

    /** Find every object where it stands, for a file whose tables say otherwise. The last of a number counts. */
    private function lookThroughIt(): void
    {
        $this->where = $this->read = $this->unpacked = [];
        preg_match_all('~(?<![0-9])(\d{1,9})[\x00\s]+\d{1,5}[\x00\s]+obj(?![a-z])~', $this->bytes, $found, PREG_OFFSET_CAPTURE);

        foreach ($found[1] ?? [] as [$number, $at]) {
            $this->where[(int) $number] = $at;
        }

        $this->trailer = $this->lastTrailer();

        foreach (array_keys($this->where) as $number) {
            try {
                $value = $this->at((int) $this->where[$number], $number);
            } catch (PdfRefused) {
                continue;
            }

            $kind = match (true) {
                $value instanceof PdfStream => $value->dict->of['Type'] ?? null,
                $value instanceof PdfDict => $value->of['Type'] ?? null,
                default => null,
            };

            if ($kind === '/ObjStm') {
                foreach (array_keys($this->unpack($number)) as $place => $inside) {
                    $this->put($inside, [$number, $place]);
                }
            } elseif ($kind === '/XRef' && $value instanceof PdfStream && isset($value->dict->of['Root'])) {
                $this->trailer = $value->dict;
            } elseif ($kind === '/Catalog' && $this->trailer === null) {
                $this->trailer = new PdfDict(['Root' => new PdfRef($number)]);
            }
        }

        $this->refuseIfLocked();
    }

    private function lastTrailer(): ?PdfDict
    {
        $found = null;

        for ($at = 0; ($at = strpos($this->bytes, 'trailer', $at)) !== false;) {
            $at += 7;

            try {
                $from = $at;
                $says = $this->value($this->bytes, $from);
            } catch (PdfRefused) {
                continue;
            }

            if ($says instanceof PdfDict && isset($says->of['Root'])) {
                $found = $says;
            }
        }

        return $found;
    }

    private function refuseIfLocked(): void
    {
        if (isset($this->trailer?->of['Encrypt'])) {
            throw PdfRefused::locked();
        }
    }

    /** @return list<array{0: int, 1: PdfDict}> */
    private function findPages(): array
    {
        $found = [];
        $seen = [];
        $ahead = [[$this->catalogue()->of['Pages'] ?? null, []]];

        while (($step = array_pop($ahead)) !== null) {
            [$at, $given] = $step;
            $number = $at instanceof PdfRef ? $at->number : 0;
            $node = $this->resolve($at);

            if (! $node instanceof PdfDict) {
                continue;
            }

            $given = array_intersect_key($node->of, array_flip(self::INHERITED)) + $given;
            $kids = $this->resolve($node->of['Kids'] ?? null);

            if (! is_array($kids)) {
                $found[] = [$number, new PdfDict($given + $node->of)];

                continue;
            }

            // A branch that holds itself would never end.
            if ($number !== 0 && isset($seen[$number])) {
                continue;
            }

            $seen[$number] = true;

            foreach (array_reverse($kids) as $kid) {
                $ahead[] = [$kid, $given];
            }
        }

        return $found !== [] ? $found : throw PdfRefused::damaged();
    }

    /** @return array<int, mixed> number => value, in the order the stream holds them */
    private function unpack(int $holder): array
    {
        if (isset($this->unpacked[$holder])) {
            return $this->unpacked[$holder];
        }

        // Asked for again while it is being read, it holds itself.
        $this->unpacked[$holder] = [];
        $place = $this->where[$holder] ?? null;
        $stream = is_int($place) ? $this->at($place, $holder) : null;

        if (! $stream instanceof PdfStream) {
            return [];
        }

        $bytes = $this->opened($stream);
        $first = (int) $this->resolve($stream->dict->of['First'] ?? '0');
        preg_match_all('~\d+~', substr($bytes, 0, $first), $head);
        $found = [];

        foreach (array_chunk(array_map('intval', $head[0]), 2) as $pair) {
            if (count($pair) === 2) {
                $at = $first + $pair[1];
                $found[$pair[0]] = $this->value($bytes, $at);
            }
        }

        return $this->unpacked[$holder] = $found;
    }

    /** The object that stands at this place, which has to be the one that was looked for. */
    private function at(int $offset, ?int $number = null): mixed
    {
        if ($offset < 0 || $offset >= strlen($this->bytes)
            || preg_match('~\G[\x00\s]*(\d+)[\x00\s]+\d+[\x00\s]+obj~A', $this->bytes, $found, 0, $offset) !== 1
            || ($number !== null && (int) $found[1] !== $number)) {
            throw PdfRefused::damaged();
        }

        $at = $offset + strlen($found[0]);
        $value = $this->value($this->bytes, $at);

        if (! $value instanceof PdfDict || preg_match('~\G[\x00\s]*stream(?:\r\n|\n|\r)~A', $this->bytes, $found, 0, $at) !== 1) {
            return $value;
        }

        $from = $at + strlen($found[0]);
        $length = $this->resolve($value->of['Length'] ?? null);

        if (is_numeric($length) && preg_match('~\G[\x00\s]*endstream~A', $this->bytes, $found, 0, min(strlen($this->bytes), $from + (int) $length)) === 1) {
            return new PdfStream($value, substr($this->bytes, $from, (int) $length));
        }

        // It says the wrong length. Where it ends is written after it as well.
        $end = strpos($this->bytes, 'endstream', $from);

        return $end === false ? throw PdfRefused::damaged() : new PdfStream($value, (string) preg_replace('~(?:\r\n|\n|\r)$~D', '', substr($this->bytes, $from, $end - $from)));
    }

    /** One value from this place on, and the place moved past it. */
    private function value(string $in, int &$at, int $deep = 0): mixed
    {
        if ($deep > self::DEEPEST) {
            throw PdfRefused::damaged();
        }

        $this->skip($in, $at);

        return match (true) {
            substr($in, $at, 2) === '<<' => $this->dictionary($in, $at, $deep),
            ($in[$at] ?? '') === '[' => $this->listed($in, $at, $deep),
            ($in[$at] ?? '') === '(' => self::literal($in, $at),
            ($in[$at] ?? '') === '<' => self::matched('~\G<[^>]*>~A', $in, $at),
            ($in[$at] ?? '') === '/' => self::matched('~\G/[^\x00\s()<>\[\]{}/%]*~A', $in, $at),
            preg_match('~\G(\d+)[\x00\s]+\d+[\x00\s]+R(?![^\x00\s()<>\[\]{}/%])~A', $in, $found, 0, $at) === 1 => $this->reference($found, $at),
            default => self::matched('~\G[^\x00\s()<>\[\]{}/%]+~A', $in, $at),
        };
    }

    /** @param  array<int, string>  $found */
    private function reference(array $found, int &$at): PdfRef
    {
        $at += strlen($found[0]);

        return new PdfRef((int) $found[1]);
    }

    private function dictionary(string $in, int &$at, int $deep): PdfDict
    {
        $at += 2;
        $of = [];

        while (true) {
            $this->skip($in, $at);

            if (substr($in, $at, 2) === '>>') {
                $at += 2;

                return new PdfDict($of);
            }

            $name = self::name(self::matched('~\G/[^\x00\s()<>\[\]{}/%]*~A', $in, $at));
            $of[substr($name, 1)] = $this->value($in, $at, $deep + 1);
        }
    }

    /** @return list<mixed> */
    private function listed(string $in, int &$at, int $deep): array
    {
        $at++;
        $of = [];

        while (true) {
            $this->skip($in, $at);

            if (($in[$at] ?? '') === ']') {
                $at++;

                return $of;
            }

            $of[] = $this->value($in, $at, $deep + 1);
        }
    }

    private static function literal(string $in, int &$at): string
    {
        $from = $at;
        $deep = 0;

        while ($at < strlen($in)) {
            $at += strcspn($in, '()\\', $at);
            $here = $in[$at] ?? '';
            $at += $here === '\\' ? 2 : 1;
            $deep += ['(' => 1, ')' => -1][$here] ?? 0;

            if ($here === ')' && $deep === 0) {
                return substr($in, $from, $at - $from);
            }
        }

        throw PdfRefused::damaged();
    }

    private static function matched(string $pattern, string $in, int &$at): string
    {
        if (preg_match($pattern, $in, $found, 0, $at) !== 1) {
            throw PdfRefused::damaged();
        }

        $at += strlen($found[0]);

        return $found[0];
    }

    /** Past the blanks and the remarks. */
    private function skip(string $in, int &$at): void
    {
        while (true) {
            $at += strspn($in, " \t\r\n\f\v\0", $at);

            if (($in[$at] ?? '') !== '%') {
                break;
            }

            $at += strcspn($in, "\r\n", $at);
        }

        if ($at >= strlen($in)) {
            throw PdfRefused::damaged();
        }
    }

    private static function number(string $bytes): int
    {
        return array_reduce(str_split($bytes), static fn (int $sum, string $byte): int => ($sum << 8) + ($byte === '' ? 0 : ord($byte)), 0);
    }

    /** In small pieces, so that a stream made to open to gigabytes is stopped on the way. */
    private static function inflated(string $raw): string
    {
        $state = inflate_init(ZLIB_ENCODING_DEFLATE);
        $out = '';

        foreach ($state === false ? [] : str_split($raw, 8192) as $piece) {
            $more = @inflate_add($state, $piece);

            if ($more === false) {
                break;
            }

            $out .= $more;

            if (strlen($out) > self::MOST) {
                throw PdfRefused::damaged();
            }
        }

        return $out;
    }

    /** Undo what PNG calls prediction: each row says how it differs from the one above it. */
    private static function withoutPrediction(string $bytes, int $columns, int $step, int $wide): string
    {
        $before = array_fill(0, max($columns, $wide), 0);
        $out = '';

        foreach (str_split($bytes, $wide + 1) as $line) {
            $row = array_values((array) unpack('C*', substr($line, 1)));

            if (count($row) !== $wide) {
                break;
            }

            $how = ord($line[0]);

            foreach ($row as $i => $value) {
                $left = $i >= $step ? $row[$i - $step] : 0;
                $above = $before[$i];
                $corner = $i >= $step ? $before[$i - $step] : 0;
                $row[$i] = ($value + match ($how) {
                    1 => $left,
                    2 => $above,
                    3 => intdiv($left + $above, 2),
                    4 => self::nearest($left, $above, $corner),
                    default => 0,
                }) & 0xFF;
            }

            $before = $row;
            $out .= pack('C*', ...$row);
        }

        return $out;
    }

    private static function nearest(int $left, int $above, int $corner): int
    {
        $guess = $left + $above - $corner;
        [$a, $b, $c] = [abs($guess - $left), abs($guess - $above), abs($guess - $corner)];

        return $a <= $b && $a <= $c ? $left : ($b <= $c ? $above : $corner);
    }
}
