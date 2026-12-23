<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * A PDF written out anew with something drawn over each of its pages.
 *
 * Written anew and not added to. Something added to the end of a PDF leaves the file as it was in
 * front of it, and cutting the end off gives the original back.
 *
 * It holds the pages and what they are shown with: their drawing, what the drawing names, the notes,
 * links and filled in fields that stand on them. Whatever else a file can hold stays behind: a page
 * that was taken out and is still in the file, small pictures of the pages, bookmarks, the tags for a
 * screen reader, an earlier state of the document, the files somebody attached inside it, the scripts,
 * who made it with which program, and what a telephone wrote into a photograph. What lies under
 * something else in a page's own drawing is part of the drawing, and comes along.
 *
 * What is drawn over them is a PDF of two pages itself. The first is laid along the foot of every page
 * and the second across its middle, each scaled to the page, so one stamp serves a page of any size.
 *
 * A signature that was made over the original's bytes cannot hold for other bytes, so the copy does
 * not carry one that would only read as broken.
 */
final class StampedPdf
{
    /** What of a page is written out as it is said there. Its drawing, its things and its notes are asked for apart. */
    private const PAGE = ['ArtBox', 'BleedBox', 'CropBox', 'Group', 'MediaBox', 'OutputIntents', 'Rotate', 'Tabs', 'TrimBox', 'UserUnit'];

    /** What anything that is shown can hold beside what is seen of it. */
    private const LEFT_BEHIND = [
        '3DD', 'AA', 'AF', 'Alternates', 'EF', 'JS', 'Metadata', 'Movie', 'OPI', 'PieceInfo', 'Ref', 'RichMediaContent', 'RichMediaSettings', 'Sound',
    ];

    /** What a link may do in a file that goes out under somebody's name: go to a place in it, turn a page, open an address. */
    private const DONE = ['/GoTo', '/Named', '/URI'];

    /** What such a link says. Whatever else it holds would be done after it. */
    private const OF_A_LINK = ['D', 'IsMap', 'N', 'S', 'URI'];

    /** The smallest stamp there is, for asking whether a paper can carry one. */
    private const EMPTY_STAMP = "%PDF-1.7\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R 3 0 R] /Count 2 >> endobj\n"
        ."3 0 obj << /Type /Page /MediaBox [0 0 1 1] >> endobj\ntrailer << /Root 1 0 R >>\n";

    /** @var array<int, string> */
    private array $written = [];

    private int $last = 0;

    /** @var array<int, array<int, int>> by the file it comes from: the number it had and the one it has here */
    private array $numbers = [];

    /** @var list<array{0: WhatPagesShow, 1: int, 2: int}> */
    private array $ahead = [];

    private function __construct() {}

    /** @throws PdfRefused */
    public static function of(string $original, string $stamp): string
    {
        return (new self)->write(new WhatPagesShow(PdfFile::open($original)), new WhatPagesShow(PdfFile::open($stamp)));
    }

    /**
     * Whether a copy of this one could carry a stamp, asked by making one with nothing on it.
     *
     * @throws PdfRefused where it could not
     */
    public static function tryOn(string $original): void
    {
        self::of($original, self::EMPTY_STAMP);
    }

    private function write(WhatPagesShow $paper, WhatPagesShow $stamp): string
    {
        $drawn = $stamp->file->pages();

        if (count($drawn) < 2) {
            throw PdfRefused::damaged();
        }

        $root = ++$this->last;
        $tree = ++$this->last;
        $begin = $this->add("<< /Length 2 >>\nstream\nq\n\nendstream");
        [$foot, $middle] = [$this->form($stamp, $drawn[0][1]), $this->form($stamp, $drawn[1][1])];
        $side = self::sides($stamp->file, $drawn[0][1])[0];
        $kids = [];

        // Numbered first, so that a link to a later page finds it.
        foreach ($paper->file->pages() as $i => [$number]) {
            $kids[$i] = ++$this->last;

            if ($number !== 0) {
                $this->numbers[spl_object_id($paper)][$number] ??= $kids[$i];
            }
        }

        foreach ($paper->file->pages() as $i => [, $page]) {
            $this->written[$kids[$i]] = $this->page($paper, $page, $tree, $begin, $foot, $middle, $side);
        }

        $list = implode(' ', array_map(static fn (int $kid): string => $kid.' 0 R', $kids));
        $this->written[$tree] = '<< /Type /Pages /Kids ['.$list.'] /Count '.count($kids).' >>';
        $this->writeWhatIsNamed();

        // Asked once the pages are written: a layer that none of them draws on is not in the copy at all.
        if (array_intersect_key(array_flip($paper->layersSwitchedOff()), $this->numbers[spl_object_id($paper)]) !== []) {
            throw PdfRefused::hidesALayer();
        }

        $this->written[$root] = $this->dictionary($paper, ['Type' => '/Catalog', 'Pages' => $tree.' 0 R'] + $paper->ofTheDocument());
        $this->writeWhatIsNamed();

        return $this->bound($root);
    }

    /** Everything that what is written so far leads to. */
    private function writeWhatIsNamed(): void
    {
        while (($step = array_pop($this->ahead)) !== null) {
            [$from, $number, $here] = $step;
            $value = $from->file->object($number);
            $this->written[$here] = $value instanceof PdfStream ? $this->stream($from, $number, $value) : $this->said($from, $value);
        }
    }

    private function page(WhatPagesShow $paper, PdfDict $page, int $tree, int $begin, int $foot, int $middle, float $side): string
    {
        [$x, $y, $right, $top] = self::box($paper->file, $page);
        $turned = (($paper->file->whole($page->of['Rotate'] ?? null) % 360) + 360) % 360;
        $tall = in_array($turned, [90, 270], true);
        [$wide, $high] = $tall ? [$top - $y, $right - $x] : [$right - $x, $top - $y];

        // From the page as it is seen, upright, to the page as it is stored.
        $upright = match ($turned) {
            90 => [0, 1, -1, 0, $right, $y],
            180 => [-1, 0, 0, -1, $right, $top],
            270 => [0, -1, 1, 0, $x, $top],
            default => [1, 0, 0, 1, $x, $y],
        };
        $along = $wide / $side;
        $across = min($wide, $high) / $side;

        $things = $paper->usedOn($page)->of;
        $forms = ($things['XObject'] ?? new PdfDict([]))->of;
        $name = 'PdStamp';

        while (isset($forms[$name.'A']) || isset($forms[$name.'B'])) {
            $name .= 'X';
        }

        $end = "\nQ\n"
            .'q '.self::matrix($upright, $across, ($wide - $side * $across) / 2, ($high - $side * $across) / 2).' cm /'.$name."A Do Q\n"
            .'q '.self::matrix($upright, $along, 0, 0).' cm /'.$name."B Do Q\n";
        $close = $this->add('<< /Length '.strlen($end)." >>\nstream\n".$end."\nendstream");
        $contents = $page->of['Contents'] ?? null;
        $contents = is_array($list = $paper->file->resolve($contents)) ? $list : ($contents === null ? [] : [$contents]);
        $notes = $paper->notesOn($page);

        return $this->dictionary($paper, [
            'Type' => '/Page',
            'Parent' => $tree.' 0 R',
            'Contents' => [$begin.' 0 R', ...$contents, $close.' 0 R'],
            'Resources' => new PdfDict(['XObject' => new PdfDict([$name.'A' => $middle.' 0 R', $name.'B' => $foot.' 0 R'] + $forms)] + $things),
            ...$notes === [] ? [] : ['Annots' => $notes],
        ] + array_intersect_key($page->of, array_flip(self::PAGE)) + ['MediaBox' => ['0', '0', '612', '792']]);
    }

    /** One page of the stamp as a drawing that other pages can put down. */
    private function form(WhatPagesShow $stamp, PdfDict $page): int
    {
        $contents = $stamp->file->resolve($page->of['Contents'] ?? null);
        $drawing = '';

        foreach (is_array($contents) ? $contents : [$contents] as $part) {
            $part = $stamp->file->resolve($part);
            $drawing .= $part instanceof PdfStream ? $stamp->file->opened($part)."\n" : '';
        }

        $packed = (string) gzcompress($drawing);

        return $this->add($this->dictionary($stamp, array_filter([
            'Type' => '/XObject',
            'Subtype' => '/Form',
            'BBox' => $page->of['MediaBox'] ?? null,
            'Resources' => $page->of['Resources'] ?? null,
            'Group' => $page->of['Group'] ?? null,
            'Filter' => '/FlateDecode',
            'Length' => (string) strlen($packed),
        ], static fn (mixed $value): bool => $value !== null))."\nstream\n".$packed."\nendstream");
    }

    private function add(string $object): int
    {
        $this->written[++$this->last] = $object;

        return $this->last;
    }

    /** A value as it is written, with every number it names turned into the one it has here. */
    private function said(WhatPagesShow $from, mixed $value): string
    {
        return match (true) {
            $value instanceof PdfRef => $this->numbered($from, $value->number),
            $value instanceof PdfDict => $this->dictionary($from, $value->of),
            is_array($value) => '['.implode(' ', array_map(fn (mixed $one): string => $this->said($from, $one), $value)).']',
            default => $value === null || $value === '' ? 'null' : (string) $value,
        };
    }

    private function stream(WhatPagesShow $from, int $number, PdfStream $stream): string
    {
        [$of, $bytes] = [$stream->dict->of, $stream->raw];
        $packing = $from->file->packing($stream);
        $last = count($packing) - 1;
        $picture = $packing[$last] ?? null;

        if (in_array($picture, ['/DCTDecode', '/JPXDecode'], true)) {
            $bytes = $from->file->opened($stream, $picture);
            $bytes = $picture === '/DCTDecode' ? BarePicture::jpeg($bytes) : BarePicture::jpeg2000($bytes);
            $of = array_filter(['Filter' => $picture, 'DecodeParms' => $from->file->packedWith($stream, $last)]) + array_diff_key($of, ['DecodeParms' => true]);
        }

        if (isset($of['Resources'])) {
            $of['Resources'] = $from->usedIn($number, $stream);
        }

        return $this->dictionary($from, ['Length' => (string) strlen($bytes)] + $of)."\nstream\n".$bytes."\nendstream";
    }

    /** @param  array<string, mixed>  $of */
    private function dictionary(WhatPagesShow $from, array $of): string
    {
        // A signature, which cannot hold for other bytes than those it was made over.
        if (isset($of['ByteRange'])) {
            return 'null';
        }

        $isALink = $this->isDone($from, $of);
        $of = array_diff_key($isALink ? array_intersect_key($of, array_flip(self::OF_A_LINK)) : $of, array_flip(self::LEFT_BEHIND));

        $does = $from->file->resolve($of['A'] ?? null);

        if ($does instanceof PdfDict && ! $this->isDone($from, $does->of)) {
            unset($of['A']);
        }

        if (! $this->isReached($from, $of[$to = $isALink ? 'D' : 'Dest'] ?? null)) {
            unset($of[$to]);
        }

        if (isset($of['Kids'])) {
            $of['Kids'] = $from->fields($of['Kids']);
        }

        $said = '<<';

        foreach ($of as $name => $value) {
            $said .= ' /'.preg_replace_callback('~[^!"$&\'*+,\-.0-9:;=?@A-Z\\\\^_`a-z|\~]~', static fn (array $odd): string => sprintf('#%02X', ord($odd[0])), (string) $name).' '.$this->said($from, $value);
        }

        return $said.' >>';
    }

    /** @param  array<string, mixed>  $of */
    private function isDone(WhatPagesShow $from, array $of): bool
    {
        $does = $from->file->resolve($of['S'] ?? null);

        return is_string($does) && in_array(PdfFile::name($does), self::DONE, true);
    }

    /** Whether the place a link leads to is on a page that is there. One it only names is looked for by the reader. */
    private function isReached(WhatPagesShow $from, mixed $place): bool
    {
        $place = $from->file->resolve($place);

        return ! is_array($place) || ! ($place[0] ?? null) instanceof PdfRef || $from->place($place) !== null;
    }

    private function numbered(WhatPagesShow $from, int $number): string
    {
        $file = spl_object_id($from);

        if (! isset($this->numbers[$file][$number])) {
            if (! $from->has($number)) {
                return 'null';
            }

            $this->numbers[$file][$number] = ++$this->last;
            $this->ahead[] = [$from, $number, $this->last];
        }

        return $this->numbers[$file][$number].' 0 R';
    }

    private function bound(int $root): string
    {
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $table = "0000000000 65535 f \n";

        for ($number = 1; $number <= $this->last; $number++) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $number." 0 obj\n".($this->written[$number] ?? 'null')."\nendobj\n";
        }

        $id = bin2hex(random_bytes(16));

        return $pdf."xref\n0 ".($this->last + 1)."\n".$table
            .'trailer << /Size '.($this->last + 1).' /Root '.$root.' 0 R /ID [<'.$id.'> <'.$id.'>] >>'
            ."\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    /** What of a page is shown: the part it is cut to, inside the sheet it is on. */
    private static function box(PdfFile $file, PdfDict $page): array
    {
        $sheet = self::corners($file, $page->of['MediaBox'] ?? null) ?? [0.0, 0.0, 612.0, 792.0];
        $cut = self::corners($file, $page->of['CropBox'] ?? null) ?? $sheet;
        $shown = [max($sheet[0], $cut[0]), max($sheet[1], $cut[1]), min($sheet[2], $cut[2]), min($sheet[3], $cut[3])];

        return $shown[2] > $shown[0] && $shown[3] > $shown[1] ? $shown : $sheet;
    }

    /** @return array{0: float, 1: float}  how wide and how high */
    private static function sides(PdfFile $file, PdfDict $page): array
    {
        [$x, $y, $right, $top] = self::box($file, $page);

        return [$right - $x, $top - $y];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float}|null */
    private static function corners(PdfFile $file, mixed $box): ?array
    {
        $box = array_map($file->resolve(...), (array) $file->resolve($box));

        if (count($box) !== 4 || count(array_filter($box, is_numeric(...))) !== 4) {
            return null;
        }

        [$a, $b, $c, $d] = array_map(floatval(...), $box);

        return $a === $c || $b === $d ? null : [min($a, $c), min($b, $d), max($a, $c), max($b, $d)];
    }

    /** @param  array<int, float|int>  $upright */
    private static function matrix(array $upright, float $scale, float $right, float $up): string
    {
        [$a, $b, $c, $d, $e, $f] = $upright;

        return implode(' ', array_map(static fn (float|int $number): string => rtrim(rtrim(sprintf('%.5F', $number), '0'), '.'), [
            $a * $scale, $b * $scale, $c * $scale, $d * $scale,
            $a * $right + $c * $up + $e, $b * $right + $d * $up + $f,
        ]));
    }
}
