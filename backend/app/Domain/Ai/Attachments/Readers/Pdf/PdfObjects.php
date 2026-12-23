<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers\Pdf;

use App\Domain\Ai\Attachments\Limits;

/**
 * The objects of one PDF by their number, wherever the file keeps them.
 *
 * Newer writers put the small ones, the page tree and the fonts among them, into compressed streams of
 * objects. An object that was written again further down, as a program does that saves only what changed,
 * is the later one.
 */
final class PdfObjects
{
    /** A list or a dictionary with everything in it. */
    private const WHOLE = '(?<whole><<(?&held)*+>>|\[(?&held)*+\])'
        .'(?(DEFINE)(?<held>[^<>\[\]()]++|<[0-9A-Fa-f\s]*+>|(?&whole)|(?<said>\((?:[^\\\\()]++|\\\\.|(?&said))*+\))))';

    /** @var array<int, string> what each object says, without its stream */
    private array $says = [];

    /** @var array<int, array{0: int, 1: int}> where the stream of an object begins in the file, and how long it is */
    private array $streams = [];

    /** What lay in streams of objects, which a search of the file itself does not find. */
    private string $unpacked = '';

    public function __construct(private readonly string $raw)
    {
        $at = 0;

        while (preg_match('/(?<![0-9.])(\d{1,10})\s+\d{1,5}\s+obj\b/', $raw, $opened, PREG_OFFSET_CAPTURE, $at) === 1) {
            $number = (int) $opened[1][0];
            $from = $opened[0][1] + strlen($opened[0][0]);

            if (preg_match('/\bendobj\b|>>\s*stream\r?\n/', $raw, $closed, PREG_OFFSET_CAPTURE, $from) !== 1) {
                $this->says[$number] = substr($raw, $from);

                break;
            }

            $end = $closed[0][1];
            $at = $end + strlen($closed[0][0]);
            unset($this->streams[$number]);

            if (! str_starts_with($closed[0][0], '>>')) {
                $this->says[$number] = substr($raw, $from, $end - $from);

                continue;
            }

            $this->says[$number] = substr($raw, $from, $end + 2 - $from);
            $length = $this->lengthOfAStream($this->says[$number], $at);
            $this->streams[$number] = [$at, $length];
            $at += $length;

            if (preg_match('/\/Type\s*\/ObjStm\b/', $this->says[$number]) === 1) {
                $this->unpack($number);
            }
        }
    }

    public function says(int $number): ?string
    {
        return $this->says[$number] ?? null;
    }

    /** @return array<int, string> */
    public function all(): array
    {
        return $this->says;
    }

    /** @return list<int> the objects that have a stream, in the order of the file */
    public function withAStream(): array
    {
        return array_keys($this->streams);
    }

    /** What the objects say that lay in compressed streams of objects. */
    public function unpacked(): string
    {
        return $this->unpacked;
    }

    /**
     * What stands under a key. A reference is followed; a list and a dictionary come as they are written.
     */
    public function under(string $dictionary, string $key): ?string
    {
        if (preg_match('/\/'.$key.'(?![\w.+-])\s*(?:(?<number>\d+)\s+\d+\s+R\b|'.self::WHOLE.')/s', $dictionary, $found) !== 1) {
            return null;
        }

        return $found['number'] !== '' ? $this->says((int) $found['number']) : $found['whole'];
    }

    /** @return list<int> the numbers of the objects a list or an entry points at */
    public static function references(string $list): array
    {
        preg_match_all('/(\d+)\s+\d+\s+R\b/', $list, $found);

        return array_map(intval(...), $found[1]);
    }

    /**
     * The pages in the order they are read, which is not the order they lie in the file: the tree is walked from
     * the catalogue down.
     *
     * @return array{pages: list<array{contents: list<int>, resources: string}>, more: bool}|null null where the
     *                                                                                            tree leads nowhere
     */
    public function pages(): ?array
    {
        $root = null;

        foreach ($this->says as $body) {
            if (preg_match('/\/Type\s*\/Catalog\b/', $body) === 1 && preg_match('/\/Pages\s+(\d+)\s+\d+\s+R\b/', $body, $found) === 1) {
                $root = (int) $found[1];
            }
        }

        if ($root === null) {
            return null;
        }

        $pages = [];
        $seen = [];
        $queue = [[$root, '']];

        while ($queue !== [] && count($pages) < Limits::pages()) {
            [$number, $inherited] = array_shift($queue);
            $body = $this->says($number);

            if ($body === null || isset($seen[$number])) {
                // Out of reach, or a tree that points back at itself. Either way the count of the pages after
                // this one could not be trusted, so none is given.
                return null;
            }

            $seen[$number] = true;
            $resources = $this->under($body, 'Resources') ?? $inherited;
            $below = $this->under($body, 'Kids');

            if ($below !== null) {
                $queue = [...array_map(static fn (int $one): array => [$one, $resources], self::references($below)), ...$queue];

                continue;
            }

            $pages[] = ['contents' => $this->contentsOf($body), 'resources' => $resources];
        }

        return $pages === [] ? null : ['pages' => $pages, 'more' => $queue !== []];
    }

    /**
     * What a stream holds, where its filter is one that is understood here.
     *
     * An image filter is left alone, which is the whole of the scanned page: those streams are pictures, and
     * that they were not read becomes `no_text_layer` and not silence.
     */
    public function stream(int $number): ?string
    {
        if (! isset($this->streams[$number])) {
            return null;
        }

        $stream = substr($this->raw, ...$this->streams[$number]);

        if (preg_match('/\/Filter\s*(\/\w+|\[[^\]]*\])/', $this->says[$number], $found) !== 1) {
            return $stream;
        }

        preg_match_all('/\w+/', $found[1], $filters);

        foreach ($filters[0] as $filter) {
            $stream = match ($filter) {
                'FlateDecode' => self::inflated($stream),
                'ASCII85Decode' => self::fromLetters($stream),
                default => null,
            };

            if ($stream === null) {
                return null;
            }
        }

        return $stream;
    }

    private static function inflated(string $stream): ?string
    {
        // The ceiling is the point. Both of these take a maximum and stop at it, and without one a stream
        // that inflates a thousandfold does not fail: it exhausts the worker's memory and takes every other
        // queued job down with it (DOC-01). A stream that will not fit is treated like a filter that is not
        // understood, so the page is not read and the answer says it was not.
        $ceiling = Limits::inflatedStreamBytes();
        $inflated = @gzuncompress($stream, $ceiling);

        if ($inflated === false) {
            // Some writers omit the zlib header, and some leave a stray byte before it.
            $inflated = @gzinflate($stream, $ceiling) ?: @gzinflate(substr($stream, 1), $ceiling);
        }

        return $inflated === false ? null : $inflated;
    }

    /** Bytes that were written as printable letters, five for every four. */
    private static function fromLetters(string $stream): string
    {
        $letters = str_replace('z', '!!!!!', (string) preg_replace('/\s+/', '', explode('~>', $stream, 2)[0]));
        $bytes = '';

        foreach (str_split($letters, 5) as $five) {
            $sum = 0;

            foreach (str_split(str_pad($five, 5, 'u')) as $letter) {
                $sum = $sum * 85 + ord($letter) - 33;
            }

            $bytes .= substr(pack('N', $sum & 0xFFFFFFFF), 0, strlen($five) - 1);
        }

        return $bytes;
    }

    /** @return list<int> */
    private function contentsOf(string $page): array
    {
        if (preg_match('/\/Contents\s*(?:(\d+)\s+\d+\s+R\b|\[([^\]]*)\])/', $page, $found) !== 1) {
            return [];
        }

        if ($found[1] === '') {
            return self::references($found[2]);
        }

        $number = (int) $found[1];

        // The entry may point at a list of streams instead of at one.
        return isset($this->streams[$number]) ? [$number] : self::references((string) $this->says($number));
    }

    /** What it says of itself is believed only where the stream does end there. */
    private function lengthOfAStream(string $dictionary, int $at): int
    {
        if (preg_match('/\/Length\s+(\d++)(?!\s+\d+\s+R\b)/', $dictionary, $found) === 1
            && preg_match('/\G\s*endstream/', $this->raw, $ends, 0, min($at + (int) $found[1], strlen($this->raw))) === 1) {
            return (int) $found[1];
        }

        $end = strpos($this->raw, 'endstream', $at);

        return ($end === false ? strlen($this->raw) : $end) - $at;
    }

    private function unpack(int $number): void
    {
        $held = $this->stream($number);

        if ($held === null || strlen($this->unpacked) + strlen($held) > Limits::inflatedStreamBytes()
            || preg_match('/\/First\s+(\d+)/', $this->says[$number], $first) !== 1) {
            return;
        }

        $places = preg_split('/\s+/', trim(substr($held, 0, (int) $first[1]))) ?: [];
        $body = substr($held, (int) $first[1]);
        $this->unpacked .= "\n".$body;

        for ($i = 0; $i + 1 < count($places); $i += 2) {
            $from = (int) $places[$i + 1];
            $this->says[(int) $places[$i]] = substr($body, $from, max(0, (int) ($places[$i + 3] ?? strlen($body)) - $from));
            unset($this->streams[(int) $places[$i]]);
        }
    }
}
