<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * A PDF written out anew with something drawn over each of its pages.
 *
 * Written anew and not added to. Something added to the end of a PDF leaves the file as it was in
 * front of it, and cutting the end off gives the original back. For the same reason what no page
 * leads to does not come along: an earlier state of the document, the files somebody attached inside
 * it, the scripts, and who made it with which program. The pages come as they are, with their links.
 *
 * What is drawn is a PDF of two pages itself. The first is laid along the foot of every page and the
 * second across its middle, each scaled to the page, so one stamp serves a page of any size.
 *
 * A signature that was made over the original's bytes cannot hold for other bytes, so the copy does
 * not carry one that would only read as broken.
 */
final class StampedPdf
{
    /** What a file can hold besides its pages. */
    private const LEFT_BEHIND = [
        'AA', 'AF', 'Collection', 'DSS', 'EF', 'EmbeddedFiles', 'JS', 'JavaScript', 'Metadata', 'OpenAction', 'Perms', 'PieceInfo',
        'RichMediaContent', 'RichMediaSettings', 'SigFlags', 'XFA',
    ];

    /** What a link may not do in a file that goes out under somebody's name. */
    private const NOT_DONE = ['/GoToE', '/ImportData', '/JavaScript', '/Launch', '/Movie', '/Rendition', '/RichMediaExecute', '/Sound', '/SubmitForm'];

    /** @var array<int, string> */
    private array $written = [];

    private int $last = 0;

    /** @var array<int, array<int, int>> by the file it comes from: the number it had and the one it has here */
    private array $numbers = [];

    /** @var list<array{0: PdfFile, 1: int, 2: int}> */
    private array $ahead = [];

    private function __construct() {}

    /** @throws PdfRefused */
    public static function of(string $original, string $stamp): string
    {
        return (new self)->write(PdfFile::open($original), PdfFile::open($stamp));
    }

    private function write(PdfFile $file, PdfFile $stamp): string
    {
        $drawn = $stamp->pages();

        if (count($drawn) < 2) {
            throw PdfRefused::damaged();
        }

        $root = ++$this->last;
        $tree = ++$this->last;
        $begin = $this->add("<< /Length 2 >>\nstream\nq\n\nendstream");
        [$foot, $middle] = [$this->form($stamp, $drawn[0][1]), $this->form($stamp, $drawn[1][1])];
        $side = self::sides($stamp, $drawn[0][1])[0];
        $kids = [];

        // Numbered first, so that a link to a later page finds it.
        foreach ($file->pages() as $i => [$number]) {
            $kids[$i] = ++$this->last;

            if ($number !== 0) {
                $this->numbers[spl_object_id($file)][$number] ??= $kids[$i];
            }
        }

        foreach ($file->pages() as $i => [, $page]) {
            $this->written[$kids[$i]] = $this->page($file, $page, $tree, $begin, $foot, $middle, $side);
        }

        $list = implode(' ', array_map(static fn (int $kid): string => $kid.' 0 R', $kids));
        $this->written[$tree] = '<< /Type /Pages /Kids ['.$list.'] /Count '.count($kids).' >>';
        $this->written[$root] = $this->dictionary($file, ['Type' => '/Catalog', 'Pages' => $tree.' 0 R'] + $file->catalogue()->of);

        while (($step = array_pop($this->ahead)) !== null) {
            [$from, $number, $here] = $step;
            $this->written[$here] = $this->said($from, $from->object($number));
        }

        return $this->bound($root);
    }

    private function page(PdfFile $file, PdfDict $page, int $tree, int $begin, int $foot, int $middle, float $side): string
    {
        [$x, $y, $right, $top] = self::box($file, $page);
        $turned = ((((int) $file->resolve($page->of['Rotate'] ?? '0')) % 360) + 360) % 360;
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

        $resources = $file->resolve($page->of['Resources'] ?? null);
        $resources = $resources instanceof PdfDict ? $resources->of : [];
        $forms = $file->resolve($resources['XObject'] ?? null);
        $forms = $forms instanceof PdfDict ? $forms->of : [];
        $name = 'PdStamp';

        while (isset($forms[$name.'A']) || isset($forms[$name.'B'])) {
            $name .= 'X';
        }

        $end = "\nQ\n"
            .'q '.self::matrix($upright, $across, ($wide - $side * $across) / 2, ($high - $side * $across) / 2).' cm /'.$name."A Do Q\n"
            .'q '.self::matrix($upright, $along, 0, 0).' cm /'.$name."B Do Q\n";
        $close = $this->add('<< /Length '.strlen($end)." >>\nstream\n".$end."\nendstream");
        $contents = $page->of['Contents'] ?? null;
        $contents = is_array($list = $file->resolve($contents)) ? $list : ($contents === null ? [] : [$contents]);

        return $this->dictionary($file, [
            'Type' => '/Page',
            'Parent' => $tree.' 0 R',
            'Contents' => [$begin.' 0 R', ...$contents, $close.' 0 R'],
            'Resources' => new PdfDict(['XObject' => new PdfDict([$name.'A' => $middle.' 0 R', $name.'B' => $foot.' 0 R'] + $forms)] + $resources),
        ] + $page->of + ['MediaBox' => ['0', '0', '612', '792']]);
    }

    /** One page of the stamp as a drawing that other pages can put down. */
    private function form(PdfFile $stamp, PdfDict $page): int
    {
        $contents = $stamp->resolve($page->of['Contents'] ?? null);
        $drawing = '';

        foreach (is_array($contents) ? $contents : [$contents] as $part) {
            $part = $stamp->resolve($part);
            $drawing .= $part instanceof PdfStream ? $stamp->opened($part)."\n" : '';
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
    private function said(PdfFile $from, mixed $value): string
    {
        return match (true) {
            $value instanceof PdfRef => $this->numberOf($from, $value->number).' 0 R',
            $value instanceof PdfStream => $this->dictionary($from, ['Length' => (string) strlen($value->raw)] + $value->dict->of)."\nstream\n".$value->raw."\nendstream",
            $value instanceof PdfDict => $this->dictionary($from, $value->of),
            is_array($value) => '['.implode(' ', array_map(fn (mixed $one): string => $this->said($from, $one), $value)).']',
            default => $value === null || $value === '' ? 'null' : (string) $value,
        };
    }

    /** @param  array<string, mixed>  $of */
    private function dictionary(PdfFile $from, array $of): string
    {
        $does = $from->resolve($of['S'] ?? null);

        // A part of the document's own outline is named by the same letter, and always says whose part it is.
        if ((is_string($does) && in_array(PdfFile::name($does), self::NOT_DONE, true) && ! isset($of['P'])) || isset($of['ByteRange'])) {
            return 'null';
        }

        $said = '<<';

        foreach ($of as $name => $value) {
            if (! in_array($name, self::LEFT_BEHIND, true)) {
                $said .= ' /'.preg_replace_callback('~[^!"$&\'*+,\-.0-9:;=?@A-Z\\\\^_`a-z|\~]~', static fn (array $odd): string => sprintf('#%02X', ord($odd[0])), (string) $name).' '.$this->said($from, $value);
            }
        }

        return $said.' >>';
    }

    private function numberOf(PdfFile $from, int $number): int
    {
        $file = spl_object_id($from);

        if (! isset($this->numbers[$file][$number])) {
            $this->numbers[$file][$number] = ++$this->last;
            $this->ahead[] = [$from, $number, $this->last];
        }

        return $this->numbers[$file][$number];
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
