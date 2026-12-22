<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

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
            $this->prefixes[$fact->namespace] ??= 't'.(count($this->prefixes) + 1);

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
        // Two hyphens end a comment, so none is left in one.
        $xml->writeComment(' '.str_replace('-', ' ', implode(' | ', array_map(self::plain(...), $about))).' ');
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
            $xml->writeElement('p', self::plain($line));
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
                $fact = $column === $this->facts->column ? $this->facts->at($count) : null;
                $this->cell(
                    'td',
                    ($types[$column] ?? '') === 'money',
                    preg_match('/^[-+]?\d[\d,.]*%?$/', (string) $value) === 1,
                    fn () => $fact === null ? $xml->text(self::plain((string) $value)) : $this->marked($fact),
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

    /** The printed digits, with what they are called in the taxonomy around them. */
    private function marked(XbrlFact $fact): void
    {
        $xml = $this->xml;

        if (! $fact->isNumeric()) {
            $xml->startElement('ix:nonNumeric');
            $xml->writeAttribute('name', $this->nameOf($fact));
            $xml->writeAttribute('contextRef', $this->contexts[self::contextKey($fact)]);
            $xml->text(self::plain($fact->value));
            $xml->endElement();

            return;
        }

        // The minus a reader sees is outside the mark-up. What the taxonomy is told is in `sign`.
        if (str_starts_with($fact->value, '-')) {
            $xml->text('-');
        }

        $xml->startElement('ix:nonFraction');
        $xml->writeAttribute('name', $this->nameOf($fact));
        $this->attributesOf($fact);

        if ($fact->isNegative()) {
            $xml->writeAttribute('sign', '-');
        }

        $xml->text($fact->digits());
        $xml->endElement();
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
            $xml->endElement();
            $xml->startElement('xbrli:period');

            if ($fact->periodType === 'instant') {
                $xml->writeElement('xbrli:instant', $fact->to);
            } else {
                $xml->writeElement('xbrli:startDate', $fact->from);
                $xml->writeElement('xbrli:endDate', $fact->to);
            }

            $xml->endElement();
            $xml->endElement();
        }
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
        foreach ($standard as $prefix => $namespace) {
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
        return implode(' ', [$fact->scheme, $fact->identifier, $fact->periodType === 'instant' ? '' : $fact->from, $fact->to]);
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

    private const STYLE = 'body { font-family: "Noto Sans Arabic", "DejaVu Sans", sans-serif; font-size: 10pt; color: #1a1d29; margin: 14mm; }'
        .' h1 { font-size: 15pt; margin: 0 0 6px; color: #1e2a5a; }'
        .' p { font-size: 9pt; color: #5b6176; margin: 2px 0; }'
        .' table { width: 100%; border-collapse: collapse; margin-top: 12px; }'
        .' th { background: #1e2a5a; color: #fff; text-align: start; padding: 5px 7px; }'
        .' td { padding: 4px 7px; border-bottom: 1px solid #e6e8ef; vertical-align: top; }'
        .' .num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }';
}
