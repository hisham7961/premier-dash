<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Support\Figures;
use Generator;
use XMLWriter;

/**
 * Figures written for a program that reads a taxonomy: as an instance, or inside a page a person can
 * read as well.
 *
 * The page prints the table a PDF of the same document prints, digit for digit, and marks up the
 * cells that have a concept. Contexts and units are written from the facts and from nothing else.
 */
final class XbrlDocument
{
    private const XBRLI = 'http://www.xbrl.org/2003/instance';

    private const LINK = 'http://www.xbrl.org/2003/linkbase';

    private const XLINK = 'http://www.w3.org/1999/xlink';

    private const ISO4217 = 'http://www.xbrl.org/2003/iso4217';

    private const INLINE = 'http://www.xbrl.org/2013/inlineXBRL';

    private const XBRLDI = 'http://xbrl.org/2006/xbrldi';

    /** @var array<string, string> what each context says, to its id */
    private array $contexts = [];

    /** @var array<string, string> the measure of each unit, to its id */
    private array $units = [];

    /** @var array<string, string> the taxonomy's namespaces, to the prefix each is given */
    private array $prefixes = [];

    private function __construct(private readonly XbrlFacts $facts, private readonly XMLWriter $xml)
    {
        foreach ($facts->facts as $fact) {
            $this->contexts[self::contextKey($fact)] ??= 'c'.(count($this->contexts) + 1);

            foreach ([$fact->namespace, ...array_column($fact->members, 'axis_namespace'), ...array_column($fact->members, 'member_namespace')] as $namespace) {
                $this->prefixes[$namespace] ??= 't'.(count($this->prefixes) + 1);
            }

            if ($fact->isNumeric()) {
                $this->units[self::measure($fact)] ??= 'u'.(count($this->units) + 1);
            }
        }
    }

    /** @param  list<string>  $about  what every file says about itself */
    public static function instance(string $path, XbrlFacts $facts, array $about): int
    {
        $document = new self($facts, self::open($path));
        $document->writeInstance($about);

        return count($facts->facts);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $types
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  list<string>  $about
     */
    public static function inline(string $path, XbrlFacts $facts, string $title, array $headers, array $types, Generator $rows, array $about, bool $arabic): int
    {
        $document = new self($facts, self::open($path));

        return $document->writePage($title, $headers, $types, $rows, $about, $arabic);
    }

    /** @param  list<string>  $about */
    private function writeInstance(array $about): void
    {
        $xml = $this->xml;
        // Two hyphens end a comment, so no two are left beside each other in one. A day keeps its own.
        $xml->writeComment(' '.preg_replace('/-{2,}/', '–', implode(' | ', array_map(self::plain(...), $about))).' ');
        $xml->startElementNs('xbrli', 'xbrl', self::XBRLI);
        $this->declareNamespaces(['link' => self::LINK, 'xlink' => self::XLINK, 'iso4217' => self::ISO4217]);
        $this->schemaRef();
        $this->contexts();
        $this->units();

        foreach ($this->facts->facts as $fact) {
            $xml->startElement($this->nameOf($fact));
            $this->attributesOf($fact);
            $xml->text(self::plain($fact->reported()));
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $types
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  list<string>  $about
     */
    private function writePage(string $title, array $headers, array $types, Generator $rows, array $about, bool $arabic): int
    {
        $xml = $this->xml;
        $xml->startElementNs(null, 'html', 'http://www.w3.org/1999/xhtml');
        $this->declareNamespaces(['ix' => self::INLINE, 'xbrli' => self::XBRLI, 'link' => self::LINK, 'xlink' => self::XLINK, 'iso4217' => self::ISO4217]);
        $xml->writeAttribute('xml:lang', $arabic ? 'ar' : 'en');
        $xml->writeAttribute('dir', $arabic ? 'rtl' : 'ltr');

        $xml->startElement('head');
        $xml->startElement('meta');
        $xml->writeAttribute('http-equiv', 'Content-Type');
        $xml->writeAttribute('content', 'text/html; charset=UTF-8');
        $xml->endElement();
        $xml->writeElement('title', self::plain($title));
        $xml->writeElement('style', self::STYLE);
        $xml->endElement();

        $xml->startElement('body');
        $xml->startElement('div');
        $xml->writeAttribute('style', 'display: none');
        $xml->startElement('ix:header');
        $xml->startElement('ix:references');
        $this->schemaRef();
        $xml->endElement();
        $xml->startElement('ix:resources');
        $this->contexts();
        $this->units();
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        $xml->writeElement('h1', self::plain($title));

        foreach ($about as $line) {
            // After an Arabic letter the hyphens of a day no longer hold it together.
            $xml->writeElement('p', $arabic ? Figures::inSentence(self::plain($line)) : self::plain($line));
        }

        $xml->startElement('table');
        $xml->startElement('thead');
        $xml->startElement('tr');

        foreach ($headers as $index => $header) {
            $this->cell('th', ($types[$index] ?? '') === 'money', false, static fn () => $xml->text(self::plain($header)));
        }

        $xml->endElement();
        $xml->endElement();
        $xml->startElement('tbody');
        $count = 0;

        foreach ($rows as $row) {
            $xml->startElement('tr');

            foreach (array_values($row) as $column => $value) {
                $facts = $column === $this->facts->column ? $this->facts->at($count) : [];
                $this->cell(
                    'td',
                    ($types[$column] ?? '') === 'money',
                    preg_match('/^[-+]?\d[\d,.]*%?$/', (string) $value) === 1,
                    fn () => $facts === [] ? $xml->text(self::plain((string) $value)) : $this->marked($facts),
                );
            }

            $xml->endElement();
            $count++;
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();

        return $count;
    }

    /**
     * What is printed, with everything it is called in the taxonomy around it, one name inside the other.
     *
     * @param  non-empty-list<XbrlFact>  $facts  the names of one printed value
     */
    private function marked(array $facts): void
    {
        $xml = $this->xml;
        $printed = $facts[0]->value;
        $numbers = array_filter($facts, static fn (XbrlFact $fact): bool => $fact->isNumeric());

        // Words go around, because a number may hold nothing but another number.
        foreach (array_filter($facts, static fn (XbrlFact $fact): bool => ! $fact->isNumeric()) as $fact) {
            $xml->startElement('ix:nonNumeric');
            $xml->writeAttribute('name', $this->nameOf($fact));
            $xml->writeAttribute('contextRef', $this->contexts[self::contextKey($fact)]);
        }

        // The minus a reader sees is outside the mark-up. What the taxonomy is told is in `sign`.
        if ($numbers !== [] && str_starts_with($printed, '-')) {
            $xml->text('-');
        }

        foreach ($numbers as $fact) {
            $xml->startElement('ix:nonFraction');
            $xml->writeAttribute('name', $this->nameOf($fact));
            $this->attributesOf($fact);

            if ($fact->isNegative()) {
                $xml->writeAttribute('sign', '-');
            }
        }

        $xml->text($numbers === [] ? self::plain($printed) : $facts[0]->digits());

        for ($open = count($facts); $open > 0; $open--) {
            $xml->endElement();
        }
    }

    /** @param  callable(): mixed  $content */
    private function cell(string $element, bool $figures, bool $number, callable $content): void
    {
        $this->xml->startElement($element);

        if ($figures) {
            $this->xml->writeAttribute('class', 'num');
        }

        // Kept in its own direction, so a sign stays on the side it belongs in a right-to-left page.
        $this->xml->startElement('bdi');

        if ($number) {
            $this->xml->writeAttribute('dir', 'ltr');
        }

        $content();
        $this->xml->endElement();
        $this->xml->endElement();
    }

    private function schemaRef(): void
    {
        $this->xml->startElement('link:schemaRef');
        $this->xml->writeAttribute('xlink:type', 'simple');
        $this->xml->writeAttribute('xlink:href', $this->facts->schema);
        $this->xml->endElement();
    }

    private function contexts(): void
    {
        $xml = $this->xml;
        $written = [];

        foreach ($this->facts->facts as $fact) {
            $id = $this->contexts[self::contextKey($fact)];

            if (isset($written[$id])) {
                continue;
            }

            $written[$id] = true;
            $xml->startElement('xbrli:context');
            $xml->writeAttribute('id', $id);
            $xml->startElement('xbrli:entity');
            $xml->startElement('xbrli:identifier');
            $xml->writeAttribute('scheme', $fact->scheme);
            $xml->text(self::plain($fact->identifier));
            $xml->endElement();
            $this->members($fact, 'segment');
            $xml->endElement();
            $xml->startElement('xbrli:period');

            if ($fact->periodType === 'instant') {
                $xml->writeElement('xbrli:instant', $fact->to);
            } else {
                $xml->writeElement('xbrli:startDate', $fact->from);
                $xml->writeElement('xbrli:endDate', $fact->to);
            }

            $xml->endElement();
            $this->members($fact, 'scenario');
            $xml->endElement();
        }
    }

    /** The members of a context that belong in one of its two places. */
    private function members(XbrlFact $fact, string $container): void
    {
        $here = array_filter($fact->members, static fn (array $member): bool => $member['container'] === $container);

        if ($here === []) {
            return;
        }

        $this->xml->startElement('xbrli:'.$container);

        foreach ($here as $member) {
            $this->xml->startElement('xbrldi:explicitMember');
            $this->xml->writeAttribute('dimension', $this->prefixes[$member['axis_namespace']].':'.$member['axis_name']);
            $this->xml->text($this->prefixes[$member['member_namespace']].':'.$member['member_name']);
            $this->xml->endElement();
        }

        $this->xml->endElement();
    }

    private function units(): void
    {
        foreach ($this->units as $measure => $id) {
            $this->xml->startElement('xbrli:unit');
            $this->xml->writeAttribute('id', $id);
            $this->xml->writeElement('xbrli:measure', $measure);
            $this->xml->endElement();
        }
    }

    private function attributesOf(XbrlFact $fact): void
    {
        $this->xml->writeAttribute('contextRef', $this->contexts[self::contextKey($fact)]);

        if ($fact->isNumeric()) {
            $this->xml->writeAttribute('unitRef', $this->units[self::measure($fact)]);
            $this->xml->writeAttribute('decimals', (string) $fact->decimals);
        }
    }

    /** @param  array<string, string>  $standard */
    private function declareNamespaces(array $standard): void
    {
        // Declared where something is broken down and nowhere else.
        $broken = array_filter($this->facts->facts, static fn (XbrlFact $fact): bool => $fact->members !== []) !== [];

        foreach ([...$standard, ...($broken ? ['xbrldi' => self::XBRLDI] : [])] as $prefix => $namespace) {
            $this->xml->writeAttribute('xmlns:'.$prefix, $namespace);
        }

        foreach ($this->prefixes as $namespace => $prefix) {
            $this->xml->writeAttribute('xmlns:'.$prefix, $namespace);
        }
    }

    private function nameOf(XbrlFact $fact): string
    {
        return $this->prefixes[$fact->namespace].':'.$fact->name;
    }

    private static function measure(XbrlFact $fact): string
    {
        return $fact->unit === 'currency' ? 'iso4217:'.$fact->currency : 'xbrli:pure';
    }

    private static function contextKey(XbrlFact $fact): string
    {
        $members = array_map(static fn (array $member): string => implode('#', $member), $fact->members);
        sort($members);

        return implode(' ', [$fact->scheme, $fact->identifier, $fact->periodType === 'instant' ? '' : $fact->from, $fact->to, ...$members]);
    }

    private static function open(string $path): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openUri($path);
        $xml->startDocument('1.0', 'UTF-8');

        return $xml;
    }

    /** Without the control characters XML has no way to write. */
    private static function plain(string $value): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    /** In the inks of the printed papers (`views/paper/report`). It keeps to the letters of the machine: it is handed in as it is. */
    private const STYLE = 'body { max-width: 1180px; margin: 0 auto; padding: 14mm; font: 400 10pt/1.6 "Noto Sans Arabic", system-ui, "DejaVu Sans", sans-serif; color: #0a0a0c; background: #ffffff; }'
        .' h1 { margin: 0 0 4mm; font-size: 25pt; font-weight: 700; line-height: 1.25; }'
        .' p { max-width: 190mm; margin: 0 0 1mm; font-size: 8.5pt; color: #43454f; }'
        .' table { width: 100%; margin-top: 9mm; border-collapse: separate; border-spacing: 0; }'
        .' th { padding: 1.4mm 1.6mm; border-bottom: 0.6pt solid #0a0a0c; font-size: 8.5pt; font-weight: 400; color: #43454f; text-align: start; vertical-align: bottom; }'
        .' td { padding: 1.1mm 1.6mm; vertical-align: top; }'
        .' tbody tr:nth-child(5n) td { padding-bottom: 3mm; }'
        .' td:has(> bdi[dir="ltr"]) { font-variant-numeric: tabular-nums; }'
        .' .num { text-align: right; white-space: nowrap; font-weight: 500; font-variant-numeric: tabular-nums; }'
        .' @media screen and (max-width: 640px) { body { padding: 5mm; } h1 { font-size: 19pt; } table { display: block; overflow-x: auto; } th, td { padding-inline: 0.9mm; font-size: 8.5pt; } }'
        .' @page { size: A4 landscape; margin: 12mm; } @media print { body { padding: 0; } thead { display: table-header-group; } tr { break-inside: avoid; } }';
}
