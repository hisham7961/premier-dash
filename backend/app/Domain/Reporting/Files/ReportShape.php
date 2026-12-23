<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Intelligence\ValueType;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Support\ArtifactClass;
use DOMDocument;
use XMLReader;

/**
 * What a report's XML and JSON files look like, declared before one is written, and the check a
 * written file has to pass before anybody is given it.
 *
 * Both are derived from the columns the report already declares, so a file cannot promise a field the
 * screen does not have. A column behind a permission of its own is optional in the shape: a reader
 * who may not see it gets a file without it, and that file is still the declared one.
 *
 * Figures are written with the digits that were calculated. A JSON number would be read as a double
 * and `10.500` would come back as `10.5`, so in JSON a figure is a string that reads as a decimal.
 */
final class ReportShape
{
    /** Changes when the layout does, so a program reading these files can tell. */
    public const VERSION = 1;

    private const DECIMAL = '^-?\d+(\.\d+)?$';

    private const DATE = '^\d{4}-\d{2}-\d{2}$';

    private const XSD = 'http://www.w3.org/2001/XMLSchema';

    /** @param list<array{id: string, type: string, optional: bool, one_of?: list<string>, name?: ?string}> $columns */
    private function __construct(public readonly string $id, private readonly array $columns) {}

    public static function of(ReportDefinition $report): self
    {
        return new self($report->id, array_map(static fn (ReportColumn $column): array => [
            'id' => $column->id,
            'type' => $column->type,
            'optional' => $column->permission !== null,
        ], $report->columns));
    }

    /**
     * For a table no report declares.
     *
     * @param  array<string, string|list<string>>  $columns  column id to its type, or to the words it is one of
     * @param  array<string, string>  $names  what a column is called, for whoever reads the shape
     */
    public static function declared(string $id, array $columns, array $names = []): self
    {
        return new self($id, array_map(
            static fn (string $column, string|array $type): array => [
                'id' => $column,
                'type' => is_array($type) ? 'text' : $type,
                'optional' => false,
                'one_of' => is_array($type) ? $type : [],
                'name' => $names[$column] ?? null,
            ],
            array_keys($columns),
            array_values($columns),
        ));
    }

    public function namespace(): string
    {
        return 'urn:premier:report:'.$this->id.':'.self::VERSION;
    }

    /** @return array<string, mixed> */
    public function jsonSchema(): array
    {
        $text = ['type' => 'string'];

        return [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => $this->namespace(),
            'type' => 'object',
            'required' => ['report', 'title', 'class', 'language', 'about', 'rows', 'row_count'],
            'additionalProperties' => false,
            'properties' => [
                'report' => ['const' => $this->namespace()],
                'title' => $text,
                'class' => ['enum' => ArtifactClass::ALL],
                'language' => ['enum' => ['en', 'ar']],
                'about' => ['type' => 'array', 'items' => $text],
                'rows' => ['type' => 'array', 'items' => $this->rowSchema()],
                'row_count' => ['type' => 'integer'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function rowSchema(): array
    {
        $properties = [];
        $required = [];

        foreach ($this->columns as $column) {
            $name = $column['name'] ?? null;
            $words = $column['one_of'] ?? [];
            $properties[$column['id']] = ($name === null ? [] : ['title' => $name]) + ($words !== [] ? ['enum' => $words] : ['type' => ['string', 'null']] + match (self::kind($column['type'])) {
                'decimal' => ['pattern' => self::DECIMAL],
                'integer' => ['pattern' => '^-?\d+$'],
                'date' => ['pattern' => self::DATE],
                default => [],
            });

            if (! $column['optional']) {
                $required[] = $column['id'];
            }
        }

        return ['type' => 'object', 'required' => $required, 'additionalProperties' => false, 'properties' => $properties];
    }

    public function xmlSchema(): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        $element = static function (\DOMNode $parent, string $name, array $attributes = []) use ($document): \DOMElement {
            $node = $document->createElementNS(self::XSD, 'xs:'.$name);

            foreach ($attributes as $attribute => $value) {
                $node->setAttribute($attribute, $value);
            }

            $parent->appendChild($node);

            return $node;
        };

        $oneOf = static function (\DOMNode $parent, array $words) use ($element): void {
            $restriction = $element($element($parent, 'simpleType'), 'restriction', ['base' => 'xs:string']);

            foreach ($words as $word) {
                $element($restriction, 'enumeration', ['value' => $word]);
            }
        };

        $schema = $element($document, 'schema', [
            'targetNamespace' => $this->namespace(),
            'elementFormDefault' => 'qualified',
        ]);

        $report = $element($element($schema, 'element', ['name' => 'report']), 'complexType');
        $body = $element($report, 'sequence');
        $element($body, 'element', ['name' => 'title', 'type' => 'xs:string']);
        $about = $element($element($element($body, 'element', ['name' => 'about']), 'complexType'), 'sequence');
        $element($about, 'element', ['name' => 'line', 'type' => 'xs:string', 'minOccurs' => '0', 'maxOccurs' => 'unbounded']);
        $rows = $element($element($element($body, 'element', ['name' => 'rows']), 'complexType'), 'sequence');
        $row = $element($element($element($rows, 'element', ['name' => 'row', 'minOccurs' => '0', 'maxOccurs' => 'unbounded']), 'complexType'), 'sequence');

        foreach ($this->columns as $column) {
            $words = $column['one_of'] ?? [];
            $field = $element($row, 'element', [
                'name' => $column['id'],
                ...($words === [] ? ['type' => 'xs:'.self::kind($column['type']), 'nillable' => 'true'] : []),
                'minOccurs' => $column['optional'] ? '0' : '1',
            ]);

            if (($column['name'] ?? null) !== null) {
                $element($element($field, 'annotation'), 'documentation')->textContent = $column['name'];
            }

            if ($words !== []) {
                $oneOf($field, $words);
            }
        }

        $element($body, 'element', ['name' => 'row_count', 'type' => 'xs:nonNegativeInteger']);

        foreach (['class' => ArtifactClass::ALL, 'language' => ['en', 'ar']] as $name => $values) {
            $oneOf($element($report, 'attribute', ['name' => $name, 'use' => 'required']), $values);
        }

        return (string) $document->saveXML();
    }

    /**
     * Read a written file back and say where it departs from this shape.
     *
     * @return array{result: string, checked_by: string, against: string}
     *
     * @throws FileShapeMismatch
     */
    public function check(string $format, string $path): array
    {
        $problems = $format === 'xml' ? $this->problemsInXml($path) : $this->problemsInJson($path);

        if ($problems !== []) {
            throw new FileShapeMismatch($problems);
        }

        return [
            'result' => 'matches',
            'checked_by' => $format === 'xml' ? 'libxml '.LIBXML_DOTTED_VERSION : 'Premier JSON shape '.self::VERSION,
            'against' => $this->namespace(),
        ];
    }

    /** @return list<string> */
    private function problemsInXml(string $path): array
    {
        $schema = tempnam(sys_get_temp_dir(), 'shape');
        file_put_contents((string) $schema, $this->xmlSchema());

        $before = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            // Read as a stream: a ledger is a hundred thousand rows, and a tree of them is not.
            $reader = new XMLReader;

            if (! $reader->open($path, null, LIBXML_NONET) || ! $reader->setSchema((string) $schema)) {
                return ['the file could not be read back'];
            }

            while ($reader->read()) {
                // Validation happens as it goes; there is nothing to do with the nodes.
            }

            $reader->close();

            return array_values(array_unique(array_map(
                // The line only. libxml's own message quotes the value.
                static fn (\LibXMLError $error): string => 'line '.$error->line,
                libxml_get_errors(),
            )));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
            @unlink((string) $schema);
        }
    }

    /**
     * The writer puts one row on a line, so the rows are checked one at a time and the rest of the
     * document as a whole, with the rows taken out.
     *
     * @return list<string>
     */
    private function problemsInJson(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return ['the file could not be read back'];
        }

        $schema = $this->jsonSchema();
        $rowSchema = $schema['properties']['rows']['items'];
        $envelope = '';
        $problems = [];
        $rows = 0;
        $within = false;

        while (($line = fgets($handle)) !== false && count($problems) < 20) {
            $trimmed = rtrim($line, "\n");

            if (! $within) {
                $envelope .= $trimmed;
                $within = str_ends_with($trimmed, '"rows": [');

                continue;
            }

            if (str_starts_with($trimmed, ']')) {
                $envelope .= $trimmed;
                $within = false;

                continue;
            }

            $rows++;
            $decoded = json_decode(rtrim($trimmed, ','), true);
            array_push($problems, ...($decoded === null
                ? ['row '.$rows.': not JSON']
                : JsonShape::problems($rowSchema, $decoded, 'row '.$rows)));
        }

        fclose($handle);

        $decoded = json_decode($envelope, true);

        if (! is_array($decoded)) {
            return [...$problems, 'the file is not JSON'];
        }

        if (($decoded['row_count'] ?? null) !== $rows && $problems === []) {
            $problems[] = '$.row_count: does not count the rows';
        }

        return [...$problems, ...JsonShape::problems($schema, $decoded)];
    }

    /** @return 'decimal'|'integer'|'date'|'string' */
    private static function kind(string $type): string
    {
        return match ($type) {
            ValueType::MONEY, ValueType::QUANTITY, ValueType::DECIMAL, ValueType::PERCENT => 'decimal',
            ValueType::COUNT => 'integer',
            'date' => 'date',
            default => 'string',
        };
    }
}
