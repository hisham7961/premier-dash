<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/**
 * What of a PDF is shown: its pages, what stands on them, and of the things a drawing can use those it
 * names.
 *
 * A file holds more than its pages. One that was taken out can still be in it, and a bookmark, a link, a
 * field of a form or the list of pictures that all pages share goes on leading there.
 */
final class WhatPagesShow
{
    /** What the document says of itself that its pages are shown with. Its form and its named places are asked for apart. */
    private const OF_THE_DOCUMENT = ['Extensions', 'Lang', 'OCProperties', 'OutputIntents', 'PageLayout', 'URI', 'Version', 'ViewerPreferences'];

    private const OF_ITS_FORM = ['DA', 'NeedAppearances', 'Q'];

    /** The kinds of things a drawing uses by the names they have on its list. */
    private const NAMED = ['ExtGState', 'Font', 'Pattern', 'Properties', 'Shading', 'XObject'];

    /** A colour is no content, and a picture can have one that its drawing does not name. */
    private const USED_UNNAMED = ['ColorSpace', 'ProcSet'];

    /** Parts of a document that are not shown for being named somewhere: one that is shown has its place already. */
    private const NOT_FOR_BEING_NAMED = ['/Annot', '/Bead', '/Outlines', '/Page', '/Pages', '/StructElem', '/StructTreeRoot', '/Template', '/Thread'];

    private const ENDS_A_NAME = "\0\t\n\f\r ()<>[]{}/%";

    /** Deeper than any form is, and an end for one that holds itself. */
    private const DEEPEST = 50;

    /** @var array<int, true> the numbers of the pages */
    private array $pages = [];

    /** @var array<int, bool> by its number, whether a note, a link or a field stands on a page */
    private array $stands = [];

    /** @var array<int, list<string>> by its number, the names in a drawing */
    private array $names = [];

    /** @var array<int, true> the numbers of pictures, which are read once and not again for every page they are on */
    private array $pictures = [];

    public function __construct(public readonly PdfFile $file)
    {
        foreach ($file->pages() as [$number, $page]) {
            $this->pages[$number] = true;

            foreach ($this->notesOn($page) as $note) {
                if ($note instanceof PdfRef) {
                    $this->stands[$note->number] = true;
                }
            }
        }
    }

    /** @return list<mixed> the notes, links and fields of a page that can be seen there */
    public function notesOn(PdfDict $page): array
    {
        return array_values(array_filter($this->listed($page->of['Annots'] ?? null), function (mixed $note): bool {
            $note = $this->file->resolve($note);
            $flags = $note instanceof PdfDict ? $this->file->whole($note->of['F'] ?? null) : 2;

            // Hidden, or shown neither on a screen nor in print.
            return ($flags & 2) === 0 && ($flags & 36) !== 32;
        }));
    }

    /** @return array<string, mixed> */
    public function ofTheDocument(): array
    {
        $says = $this->file->catalogue()->of;
        $form = $this->file->resolve($says['AcroForm'] ?? null);
        $form = $form instanceof PdfDict ? $form->of : [];
        $letters = $this->file->resolve($form['DR'] ?? null);
        $names = $this->file->resolve($says['Names'] ?? null);
        $older = $this->file->resolve($says['Dests'] ?? null);

        $fields = $this->fields($form['Fields'] ?? null);
        $places = $names instanceof PdfDict ? $this->places($names->of['Dests'] ?? null) : [];
        $older = $older instanceof PdfDict ? array_filter(array_map($this->place(...), $older->of)) : [];

        return array_intersect_key($says, array_flip(self::OF_THE_DOCUMENT)) + array_filter([
            'AcroForm' => $fields === [] ? null : new PdfDict(array_filter([
                'Fields' => $fields,
                // What a field is written in, where a reader writes it anew.
                'DR' => $letters instanceof PdfDict ? new PdfDict(array_intersect_key($letters->of, ['Encoding' => true, 'Font' => true])) : null,
            ]) + array_intersect_key($form, array_flip(self::OF_ITS_FORM))),
            'Names' => $places === [] ? null : new PdfDict(['Dests' => new PdfDict(['Names' => $places])]),
            'Dests' => $older === [] ? null : new PdfDict($older),
        ]);
    }

    /**
     * The parts of a form that stand on a page. One that is nowhere can hold what somebody filled in on a
     * page that is gone.
     *
     * @return list<mixed>
     */
    public function fields(mixed $fields): array
    {
        return array_values(array_filter($this->listed($fields), fn (mixed $field): bool => $this->standsOnAPage($field)));
    }

    /**
     * Where a place is, if its page is there: a list that begins with the page. A place can say that list
     * and more beside it.
     *
     * @return list<mixed>|null
     */
    public function place(mixed $place): ?array
    {
        $place = $this->file->resolve($place);
        $place = $place instanceof PdfDict ? $this->file->resolve($place->of['D'] ?? null) : $place;
        $page = is_array($place) ? ($place[0] ?? null) : null;

        return $page instanceof PdfRef && isset($this->pages[$page->number]) ? $place : null;
    }

    /** Whether something that is named somewhere is to be seen. */
    public function has(int $number): bool
    {
        if (isset($this->pages[$number])) {
            return true;
        }

        $what = $this->file->object($number);

        if (! $what instanceof PdfDict || isset($this->stands[$number])) {
            return $this->stands[$number] ?? true;
        }

        if (isset($what->of['FT']) || isset($what->of['Kids'])) {
            return $this->standsOnAPage(new PdfRef($number));
        }

        $kind = $this->file->resolve($what->of['Type'] ?? null);
        $drawn = $this->file->resolve($what->of['Contents'] ?? null);

        // Not every program says what a thing is. What has a drawing is a page, and what has a place on one is a note.
        return ! (is_string($kind) && in_array(PdfFile::name($kind), self::NOT_FOR_BEING_NAMED, true))
            && ! $drawn instanceof PdfStream
            && ! is_array($drawn)
            && ! isset($what->of['Rect'], $what->of['Subtype']);
    }

    /**
     * The list of things a page can be drawn with, and on it what the page is drawn with. Pages can share
     * one list, and then the picture of a page that was taken out is on the list of every other.
     */
    public function usedOn(PdfDict $page): PdfDict
    {
        $drawn = $page->of['Contents'] ?? null;
        $drawn = is_array($several = $this->file->resolve($drawn)) ? $several : [$drawn];
        $ahead = array_map(static fn (mixed $drawing): array => [$drawing, []], $drawn);

        foreach ($this->notesOn($page) as $note) {
            $note = $this->file->resolve($note);
            $looks = $note instanceof PdfDict ? $this->file->resolve($note->of['AP'] ?? null) : null;

            foreach ($looks instanceof PdfDict ? $looks->of : [] as $look) {
                $each = $this->file->resolve($look);

                foreach ($each instanceof PdfDict ? $each->of : [$look] as $one) {
                    $ahead[] = $this->step($one, []);
                }
            }
        }

        return $this->used($page->of['Resources'] ?? null, $ahead);
    }

    /** The same of a drawing that brings a list of its own. */
    public function usedIn(int $number, PdfStream $drawing): PdfDict
    {
        return $this->used($drawing->dict->of['Resources'] ?? null, [[new PdfRef($number), []]]);
    }

    /** @return list<int> the numbers of the layers of the document that are switched off when it is opened */
    public function layersSwitchedOff(): array
    {
        $layers = $this->file->resolve($this->file->catalogue()->of['OCProperties'] ?? null);
        $opens = $layers instanceof PdfDict ? $this->file->resolve($layers->of['D'] ?? null) : null;

        if (! $opens instanceof PdfDict) {
            return [];
        }

        $numbers = fn (mixed $list): array => array_map(static fn (PdfRef $one): int => $one->number, array_filter($this->listed($list), static fn (mixed $one): bool => $one instanceof PdfRef));

        return array_values(array_unique([
            ...$numbers($opens->of['OFF'] ?? null),
            ...$this->file->resolve($opens->of['BaseState'] ?? null) === '/OFF' ? array_diff($numbers($layers->of['OCGs'] ?? null), $numbers($opens->of['ON'] ?? null)) : [],
        ]));
    }

    private function standsOnAPage(mixed $field, int $deep = 0): bool
    {
        if ($field instanceof PdfRef) {
            if (! isset($this->stands[$field->number])) {
                // Asked for again on the way, it holds itself.
                $this->stands[$field->number] = false;
                $this->stands[$field->number] = $this->standsOnAPage($this->file->resolve($field), $deep);
            }

            return $this->stands[$field->number];
        }

        return $field instanceof PdfDict && $deep < self::DEEPEST
            && array_filter($this->listed($field->of['Kids'] ?? null), fn (mixed $part): bool => $this->standsOnAPage($part, $deep + 1)) !== [];
    }

    /** The places that have a name and are on a page that is there, each after its name. @return list<mixed> */
    private function places(mixed $names): array
    {
        [$found, $seen, $ahead] = [[], [], [$names]];

        while ($ahead !== []) {
            $at = array_pop($ahead);

            if ($at instanceof PdfRef && isset($seen[$at->number])) {
                continue;
            }

            $branch = $this->file->resolve($at);
            $seen[$at instanceof PdfRef ? $at->number : 0] = true;

            if (! $branch instanceof PdfDict) {
                continue;
            }

            foreach (array_chunk($this->listed($branch->of['Names'] ?? null), 2) as $pair) {
                if (($place = $this->place($pair[1] ?? null)) !== null) {
                    array_push($found, $pair[0], $place);
                }
            }

            array_push($ahead, ...array_reverse($this->listed($branch->of['Kids'] ?? null)));
        }

        return $found;
    }

    /** @return list<mixed> */
    private function listed(mixed $value): array
    {
        $value = $this->file->resolve($value);

        return is_array($value) ? $value : [];
    }

    /**
     * Of a list what these drawings name, and what is drawn inside them.
     *
     * A drawing inside a drawing can bring its own list. What it names and does not find there it finds on
     * the lists around it, so that is where it is looked for here as well.
     *
     * @param  list<array{0: mixed, 1: array<int, array<string, PdfDict>>}>  $ahead  each drawing, with the lists between it and this one
     */
    private function used(mixed $list, array $ahead): PdfDict
    {
        $list = $this->file->resolve($list);
        $things = $this->kinds($list);
        $used = $seen = [];

        while (($step = array_pop($ahead)) !== null) {
            [$drawing, $around] = $step;
            $nearest = $around === [] ? 0 : array_key_last($around);
            $which = ($drawing instanceof PdfRef ? $drawing->number : 0).'/'.$nearest;

            if (isset($seen[$which])) {
                continue;
            }

            $seen[$which] = true;

            foreach ($this->namesIn($drawing) as $name) {
                foreach (self::NAMED as $kind) {
                    $its = $around[$nearest][$kind]->of[$name] ?? null;
                    $found = $its !== null ? [$its] : array_filter(array_map(static fn (array $lists): mixed => $lists[$kind]->of[$name] ?? null, [...$around, $things]));

                    if ($its === null && isset($things[$kind]->of[$name])) {
                        $used[$kind][$name] = $things[$kind]->of[$name];
                    }

                    foreach ($found as $thing) {
                        array_push($ahead, ...$this->drawnWith($thing, $around));
                    }
                }
            }
        }

        return new PdfDict(array_map(static fn (array $of): PdfDict => new PdfDict($of), $used)
            + ($list instanceof PdfDict ? array_intersect_key($list->of, array_flip(self::USED_UNNAMED)) : []));
    }

    /** @return array<string, PdfDict> */
    private function kinds(mixed $list): array
    {
        $list = $this->file->resolve($list);
        $kinds = $list instanceof PdfDict ? array_map($this->file->resolve(...), array_intersect_key($list->of, array_flip(self::NAMED))) : [];

        return array_filter($kinds, static fn (mixed $things): bool => $things instanceof PdfDict);
    }

    /**
     * The drawings in something that is drawn with: a drawing itself, the letters of a script that is drawn
     * letter by letter, and what is laid over a drawing as a mask.
     *
     * @param  array<int, array<string, PdfDict>>  $around
     * @return list<array{0: mixed, 1: array<int, array<string, PdfDict>>}>
     */
    private function drawnWith(mixed $thing, array $around): array
    {
        if ($thing instanceof PdfRef && isset($this->pictures[$thing->number])) {
            return [];
        }

        $is = $this->file->resolve($thing);

        if ($is instanceof PdfStream) {
            if (isset($is->dict->of['PatternType']) || $this->file->resolve($is->dict->of['Subtype'] ?? null) === '/Form') {
                return [$this->step($thing, $around)];
            }

            if ($thing instanceof PdfRef) {
                $this->pictures[$thing->number] = true;
            }

            return [];
        }

        if (! $is instanceof PdfDict) {
            return [];
        }

        $letters = $this->file->resolve($is->of['CharProcs'] ?? null);
        $mask = $this->file->resolve($is->of['SMask'] ?? null);

        return match (true) {
            $letters instanceof PdfDict => array_map(fn (mixed $letter): array => $this->step($letter, $around, $thing), array_values($letters->of)),
            $mask instanceof PdfDict => [$this->step($mask->of['G'] ?? null, $around)],
            default => [],
        };
    }

    /**
     * @param  array<int, array<string, PdfDict>>  $around
     * @param  mixed  $holder  what brings the list, where that is not the drawing itself
     * @return array{0: mixed, 1: array<int, array<string, PdfDict>>}
     */
    private function step(mixed $drawing, array $around, mixed $holder = null): array
    {
        $holder ??= $drawing;
        $is = $this->file->resolve($holder);
        $of = $is instanceof PdfStream ? $is->dict->of : ($is instanceof PdfDict ? $is->of : []);

        if (isset($of['Resources']) && $holder instanceof PdfRef) {
            // Last, because it is the nearest.
            unset($around[$holder->number]);
            $around[$holder->number] = $this->kinds($of['Resources']);
        }

        return [$drawing, $around];
    }

    /** @return list<string> */
    private function namesIn(mixed $drawing): array
    {
        if (! $drawing instanceof PdfRef) {
            return [];
        }

        if (isset($this->names[$drawing->number])) {
            return $this->names[$drawing->number];
        }

        $stream = $this->file->resolve($drawing);
        $written = $stream instanceof PdfStream ? $this->file->opened($stream) : '';
        $names = [];

        for ($at = 0; ($at = strpos($written, '/', $at)) !== false; $at += $long) {
            $long = strcspn($written, self::ENDS_A_NAME, ++$at);
            $names[substr($written, $at, $long)] = true;
        }

        return $this->names[$drawing->number] = array_map(static fn (int|string $name): string => PdfFile::name((string) $name), array_keys($names));
    }
}
