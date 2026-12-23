<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * What a taxonomy's own files say: the concepts its schemas declare, the sums its calculation links
 * state and, for whoever asks, how its definition links break the one down.
 *
 * Read from the files as published. Nothing is fetched while reading one, whatever it points at.
 */
final class TaxonomyReader
{
    public const XBRLI = 'http://www.xbrl.org/2003/instance';

    public const LINK = 'http://www.xbrl.org/2003/linkbase';

    public const XLINK = 'http://www.w3.org/1999/xlink';

    private const SCHEMA = 'http://www.w3.org/2001/XMLSchema';

    private const SUMS = 'http://www.xbrl.org/2003/arcrole/summation-item';

    /** The kinds of value, by the item type each one is or is derived from. */
    private const HOLDS = [
        'monetaryItemType' => TaxonomyConcept::MONETARY,
        'decimalItemType' => TaxonomyConcept::NUMERIC,
        'floatItemType' => TaxonomyConcept::NUMERIC,
        'doubleItemType' => TaxonomyConcept::NUMERIC,
        'integerItemType' => TaxonomyConcept::NUMERIC,
        'nonNegativeIntegerItemType' => TaxonomyConcept::NUMERIC,
        'pureItemType' => TaxonomyConcept::NUMERIC,
        'sharesItemType' => TaxonomyConcept::NUMERIC,
        'dateItemType' => TaxonomyConcept::DATE,
        'dateTimeItemType' => TaxonomyConcept::DATE,
    ];

    private ?TaxonomyDimensions $dimensions = null;

    /**
     * @param  array<string, TaxonomyConcept>  $concepts  by namespace and name
     * @param  list<array{role: string, total: string, parts: list<array{concept: string, weight: string}>}>  $sums
     * @param  array<string, DOMDocument>  $documents
     */
    private function __construct(public readonly array $concepts, public readonly array $sums, private readonly array $documents) {}

    public static function of(LegalTaxonomy $taxonomy): self
    {
        $documents = [];

        foreach ($taxonomy->files()->get() as $file) {
            /** @var LegalTaxonomyFile $file */
            $document = self::parse((string) $file->contents);

            if ($document !== null) {
                // By the whole path: a taxonomy has files of one name in several folders.
                $documents[(string) $file->path] = $document;
            }
        }

        $concepts = self::conceptsIn($documents);

        return new self($concepts, self::sumsIn($documents, self::byId($concepts)), $documents);
    }

    /** Read when it is first asked for. Most of what is asked of a taxonomy needs none of it. */
    public function dimensions(): TaxonomyDimensions
    {
        return $this->dimensions ??= TaxonomyDimensions::in($this->documents, self::byId($this->concepts));
    }

    public function concept(string $namespace, string $name): ?TaxonomyConcept
    {
        return $this->concepts[TaxonomyConcept::key($namespace, $name)] ?? null;
    }

    /**
     * A document, or null where it is not one that can be read safely.
     *
     * A file that declares its own document type is refused whole. That is how a file is made to
     * read another one off the disk, and no taxonomy needs it.
     */
    public static function parse(string $contents): ?DOMDocument
    {
        if (trim($contents) === '' || stripos($contents, '<!DOCTYPE') !== false || ! mb_check_encoding($contents, 'UTF-8')) {
            return null;
        }

        $quiet = libxml_use_internal_errors(true);
        $document = new DOMDocument;

        try {
            return $document->loadXML($contents, LIBXML_NONET) && $document->doctype === null ? $document : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($quiet);
        }
    }

    /** What part a file plays, or null where it plays none. */
    public static function roleOf(DOMDocument $document): ?string
    {
        $root = $document->documentElement;

        if ($root?->namespaceURI === self::SCHEMA && $root->localName === 'schema') {
            return LegalTaxonomyFile::SCHEMA;
        }

        if ($root?->namespaceURI !== self::LINK || $root->localName !== 'linkbase') {
            return null;
        }

        foreach (LegalTaxonomyFile::ROLES as $role) {
            if ($document->getElementsByTagNameNS(self::LINK, $role.'Link')->length > 0) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @param  array<string, DOMDocument>  $documents
     * @return array<string, TaxonomyConcept>
     */
    private static function conceptsIn(array $documents): array
    {
        $schemas = array_filter($documents, static fn (DOMDocument $document): bool => self::roleOf($document) === LegalTaxonomyFile::SCHEMA);
        $bases = [];

        foreach ($schemas as $schema) {
            $target = $schema->documentElement->getAttribute('targetNamespace');

            foreach ((new DOMXPath($schema))->query('/*/*[local-name()="complexType"][@name]//*[local-name()="restriction" or local-name()="extension"][@base]') ?: [] as $derived) {
                /** @var DOMElement $derived */
                $type = $derived;

                while ($type->localName !== 'complexType' && $type->parentNode instanceof DOMElement) {
                    $type = $type->parentNode;
                }

                $bases[$target.'#'.$type->getAttribute('name')] ??= self::qualified($derived, $derived->getAttribute('base'));
            }
        }

        $concepts = [];

        foreach ($schemas as $schema) {
            $target = $schema->documentElement->getAttribute('targetNamespace');

            foreach ((new DOMXPath($schema))->query('/*/*[local-name()="element"][@name]') ?: [] as $element) {
                /** @var DOMElement $element */
                $period = $element->getAttributeNS(self::XBRLI, 'periodType');

                if (! in_array($period, ['instant', 'duration'], true)) {
                    // Everything reportable says which. The rest are parts of the taxonomy's own workings.
                    continue;
                }

                $name = $element->getAttribute('name');
                $concepts[TaxonomyConcept::key($target, $name)] = new TaxonomyConcept(
                    namespace: $target,
                    name: $name,
                    id: $element->getAttribute('id'),
                    holds: self::holds(self::qualified($element, $element->getAttribute('type')), $bases),
                    periodType: $period,
                    abstract: in_array($element->getAttribute('abstract'), ['true', '1'], true),
                );
            }
        }

        return $concepts;
    }

    /** @param  array<string, string>  $bases */
    private static function holds(string $type, array $bases): string
    {
        // A type can be derived from one that is itself derived. Nothing real goes ten deep.
        for ($step = 0; $step < 10; $step++) {
            [$namespace, $name] = explode('#', $type, 2) + [1 => ''];

            if ($namespace === self::XBRLI) {
                return self::HOLDS[$name] ?? TaxonomyConcept::TEXT;
            }

            if (! isset($bases[$type])) {
                break;
            }

            $type = $bases[$type];
        }

        return TaxonomyConcept::TEXT;
    }

    /** The namespace and the name behind a prefixed name, as it reads where it stands. */
    public static function qualified(DOMElement $at, string $name): string
    {
        [$prefix, $local] = str_contains($name, ':') ? explode(':', $name, 2) : ['', $name];

        return ($at->lookupNamespaceURI($prefix === '' ? null : $prefix) ?? '').'#'.$local;
    }

    /**
     * @param  array<string, TaxonomyConcept>  $concepts
     * @return array<string, string>
     */
    private static function byId(array $concepts): array
    {
        $byId = [];

        foreach ($concepts as $key => $concept) {
            if ($concept->id !== '') {
                $byId[$concept->id] = $key;
            }
        }

        return $byId;
    }

    /**
     * What each label within one link stands for.
     *
     * @param  array<string, string>  $byId
     * @return array<string, string>
     */
    public static function labelsIn(DOMElement $link, array $byId): array
    {
        $labels = [];

        foreach ($link->getElementsByTagNameNS(self::LINK, 'loc') as $locator) {
            // `schema.xsd#id`. The id is the concept's, whichever address the schema is at.
            $concept = $byId[rawurldecode((string) substr(strrchr($locator->getAttributeNS(self::XLINK, 'href'), '#') ?: '#', 1))] ?? null;

            if ($concept !== null) {
                $labels[$locator->getAttributeNS(self::XLINK, 'label')] = $concept;
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, DOMDocument>  $documents
     * @param  array<string, string>  $byId
     * @return list<array{role: string, total: string, parts: list<array{concept: string, weight: string}>}>
     */
    private static function sumsIn(array $documents, array $byId): array
    {
        $sums = [];

        foreach ($documents as $document) {
            foreach ($document->getElementsByTagNameNS(self::LINK, 'calculationLink') as $link) {
                $role = $link->getAttributeNS(self::XLINK, 'role');
                $labels = self::labelsIn($link, $byId);

                foreach ($link->getElementsByTagNameNS(self::LINK, 'calculationArc') as $arc) {
                    $total = $labels[$arc->getAttributeNS(self::XLINK, 'from')] ?? null;
                    $part = $labels[$arc->getAttributeNS(self::XLINK, 'to')] ?? null;

                    if ($arc->getAttributeNS(self::XLINK, 'arcrole') !== self::SUMS || $total === null || $part === null
                        || $arc->getAttribute('use') === 'prohibited') {
                        continue;
                    }

                    $sums[$role.' '.$total] ??= ['role' => $role, 'total' => $total, 'parts' => []];
                    $sums[$role.' '.$total]['parts'][] = [
                        'concept' => $part,
                        'weight' => $arc->getAttribute('weight') === '' ? '1' : $arc->getAttribute('weight'),
                    ];
                }
            }
        }

        return array_values($sums);
    }
}
