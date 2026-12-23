<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFormLayout;
use App\Models\LegalFormLayoutFile;
use DOMDocument;
use LibXMLError;

/**
 * An XML file held against the schema an authority published for it, where somebody put that on record.
 *
 * It finds where the file departs from the schema. That is all a file can be told by it: one that
 * departs nowhere has still not been taken by anybody. What stands in the file is not repeated in what
 * is found, only the element, the attribute and the line.
 *
 * Nothing is fetched. A schema that points at another file is read with the file somebody uploaded.
 *
 * @phpstan-import-type Finding from InstanceCheck
 */
final class LayoutSchema
{
    private const XS = 'http://www.w3.org/2001/XMLSchema';

    private const MOST_FINDINGS = 50;

    /** What libxml calls a file that departs from its schema. Every other number is about the schema itself. */
    private const DEPARTS = [1800, 1899];

    /** @var array<string, array{0: string, 1: string, 2: string}> what is said for each of its numbers */
    private const FOUND = [
        '1845' => ['schema_root', 'the schema does not begin with this element.', 'لا يبدأ المخطط بهذا العنصر.'],
        '1866' => ['schema_attribute', 'the schema does not allow this attribute.', 'لا يسمح المخطط بهذه السمة.'],
        '1867' => ['schema_attribute', 'the schema does not allow this attribute.', 'لا يسمح المخطط بهذه السمة.'],
        '1824' => ['schema_kind', 'the value is not of the kind the schema asks for.', 'القيمة ليست من النوع الذي يطلبه المخطط.'],
        '1830' => ['schema_length', 'the value is not as long as the schema asks for.', 'طول القيمة ليس كما يطلبه المخطط.'],
        '1831' => ['schema_length', 'the value is shorter than the schema allows.', 'القيمة أقصر مما يسمح به المخطط.'],
        '1832' => ['schema_length', 'the value is longer than the schema allows.', 'القيمة أطول مما يسمح به المخطط.'],
        '1833' => ['schema_range', 'the value is lower than the schema allows.', 'القيمة أقل مما يسمح به المخطط.'],
        '1834' => ['schema_range', 'the value is higher than the schema allows.', 'القيمة أكبر مما يسمح به المخطط.'],
        '1835' => ['schema_range', 'the value is lower than the schema allows.', 'القيمة أقل مما يسمح به المخطط.'],
        '1836' => ['schema_range', 'the value is higher than the schema allows.', 'القيمة أكبر مما يسمح به المخطط.'],
        '1837' => ['schema_digits', 'the number has more digits than the schema allows.', 'في الرقم خانات أكثر مما يسمح به المخطط.'],
        '1838' => ['schema_digits', 'the number has more decimal places than the schema allows.', 'في الرقم منازل عشرية أكثر مما يسمح به المخطط.'],
        '1839' => ['schema_pattern', 'the value is not written the way the schema asks for.', 'القيمة ليست مكتوبة بالصورة التي يطلبها المخطط.'],
        '1840' => ['schema_list', 'the value is not one of those the schema lists.', 'القيمة ليست من القيم التي يذكرها المخطط.'],
    ];

    private const OTHERWISE = ['schema_departs', 'this is not what the schema asks for.', 'هذا ليس ما يطلبه المخطط.'];

    /** @var array<string, DOMDocument>|null */
    private ?array $read = null;

    /** @param  array<string, string>  $files  what each holds, by its path */
    private function __construct(private readonly array $files) {}

    /** Null where nobody has put a schema on record for it. */
    public static function of(LegalFormLayout $layout): ?self
    {
        $files = $layout->kind === LegalFormLayout::XML
            ? $layout->files()->get()->mapWithKeys(static fn (LegalFormLayoutFile $file): array => [(string) $file->path => (string) $file->contents])->all()
            : [];

        return $files === [] ? null : new self($files);
    }

    /** Whether it is a schema at all. */
    public static function isOne(DOMDocument $document): bool
    {
        return $document->documentElement?->namespaceURI === self::XS && $document->documentElement->localName === 'schema';
    }

    /**
     * What keeps the files from being used for a file that begins with this element.
     *
     * @return list<string>
     */
    public function problems(string $namespace, string $root): array
    {
        $main = $this->beginningWith($namespace, $root);
        $problems = [
            ...($main === null ? ['schema_without_the_root:'.$root] : []),
            ...array_map(static fn (string $location): string => 'schema_file_missing:'.$location, $this->missing()),
        ];

        if ($problems !== [] || $main === null) {
            return $problems;
        }

        // Held against the emptiest of files, only the schema's own faults are left to find.
        $faults = array_filter($this->heldAgainst($main, '<empty/>'), static fn (LibXMLError $error): bool => ! self::departs($error));

        return $faults === [] ? [] : ['schema_not_usable'];
    }

    /**
     * Where this file departs from the schema. Null where the schema cannot be used for it.
     *
     * @return list<Finding>|null
     */
    public function findings(string $xml, string $namespace, string $root): ?array
    {
        $main = $this->beginningWith($namespace, $root);
        $found = $main === null ? null : $this->heldAgainst($main, $xml);

        if ($found === null || array_filter($found, static fn (LibXMLError $error): bool => ! self::departs($error)) !== []) {
            return null;
        }

        return array_map(self::finding(...), array_slice($found, 0, self::MOST_FINDINGS));
    }

    /** The file everything else is read from: the one that declares the element, or the one that takes that one in. */
    private function beginningWith(string $namespace, string $root): ?string
    {
        $main = null;

        foreach ($this->read() as $path => $schema) {
            foreach ($schema->documentElement->childNodes ?? [] as $declared) {
                if ($declared->namespaceURI === self::XS && $declared->localName === 'element'
                    && $declared instanceof \DOMElement && $declared->getAttribute('name') === $root
                    && $schema->documentElement?->getAttribute('targetNamespace') === $namespace) {
                    $main ??= $path;
                }
            }
        }

        for ($passed = []; $main !== null && ! isset($passed[$main]); $main = $this->takingIn($main) ?? $main) {
            $passed[$main] = true;
        }

        return $main;
    }

    /** A file that includes this one and so has what it declares, and more. */
    private function takingIn(string $path): ?string
    {
        foreach ($this->read() as $other => $schema) {
            foreach (self::pointers($schema) as [$how, $location]) {
                if ($how !== 'import' && $other !== $path && $this->fileAt($location, $other) === $path) {
                    return $other;
                }
            }
        }

        return null;
    }

    /** @return list<string> the files one of these points at, and nobody has uploaded */
    private function missing(): array
    {
        $missing = [];

        foreach ($this->read() as $path => $schema) {
            foreach (self::pointers($schema) as [, $location]) {
                if ($this->fileAt($location, $path) === null) {
                    $missing[$location] = true;
                }
            }
        }

        return array_map(strval(...), array_keys($missing));
    }

    /** @return list<LibXMLError> */
    private function heldAgainst(string $main, string $xml): array
    {
        $quiet = libxml_use_internal_errors(true);
        $loader = libxml_get_external_entity_loader();
        libxml_clear_errors();
        // Whatever the schema points at comes from here or from nowhere: not from the disk, and not over the network.
        libxml_set_external_entity_loader(function (?string $public, string $location) use ($main) {
            $path = $this->fileAt($location, $main);

            if ($path === null) {
                return null;
            }

            $handle = fopen('php://memory', 'r+b');
            fwrite($handle, $this->files[$path]);
            rewind($handle);

            return $handle;
        });

        try {
            $document = new DOMDocument;
            $document->loadXML($xml, LIBXML_NONET);
            // It also warns, about what is read from the list below.
            @$document->schemaValidateSource($this->files[$main]);

            return array_values(libxml_get_errors());
        } finally {
            libxml_set_external_entity_loader($loader);
            libxml_clear_errors();
            libxml_use_internal_errors($quiet);
        }
    }

    /** The uploaded file another one means by this: at that very path, beside the other, or the only one of that name. */
    private function fileAt(string $location, string $beside): ?string
    {
        foreach ([self::path($location), self::path(dirname($beside).'/'.$location)] as $path) {
            if (isset($this->files[$path])) {
                return $path;
            }
        }

        $named = array_filter(array_keys($this->files), static fn (string $path): bool => basename($path) === basename($location));

        return count($named) === 1 ? (string) reset($named) : null;
    }

    /** Without the steps up and down that lead to it. */
    private static function path(string $written): string
    {
        $path = [];

        foreach (explode('/', $written) as $step) {
            if ($step === '..') {
                array_pop($path);
            } elseif ($step !== '' && $step !== '.') {
                $path[] = $step;
            }
        }

        return implode('/', $path);
    }

    /** @return array<string, DOMDocument> */
    private function read(): array
    {
        return $this->read ??= array_filter(array_map(TaxonomyReader::parse(...), $this->files));
    }

    /** @return list<array{0: string, 1: string}> how it takes another file in, and where that is */
    private static function pointers(DOMDocument $schema): array
    {
        $pointers = [];

        foreach (['import', 'include', 'redefine'] as $how) {
            foreach ($schema->getElementsByTagNameNS(self::XS, $how) as $one) {
                if ($one->getAttribute('schemaLocation') !== '') {
                    $pointers[] = [$how, $one->getAttribute('schemaLocation')];
                }
            }
        }

        return $pointers;
    }

    private static function departs(LibXMLError $error): bool
    {
        return $error->code >= self::DEPARTS[0] && $error->code <= self::DEPARTS[1];
    }

    /** Its own sentence repeats the value it is about, so it is only looked at for the names in it. @return Finding */
    private static function finding(LibXMLError $error): array
    {
        $message = (string) preg_replace('/\{[^}]*\}/', '', $error->message);
        preg_match("/^Element '([^']+)'(?:, attribute '([^']+)')?/", $message, $at);
        preg_match('/Expected is (?:one of )?\( (.+?) \)/', $message, $wanted);
        preg_match("/The attribute '([^']+)' is required/", $message, $attribute);
        $where = ($at[1] ?? '').(isset($at[2]) ? '/@'.$at[2] : '');
        [$rule, $en, $ar] = self::FOUND[(string) $error->code] ?? self::OTHERWISE;

        if (isset($attribute[1])) {
            [$rule, $en, $ar] = ['schema_attribute', 'the attribute "'.$attribute[1].'" is missing.', 'تنقصه السمة "'.$attribute[1].'".'];
        } elseif (isset($wanted[1])) {
            $lacks = str_contains($message, 'Missing child');
            [$rule, $en, $ar] = ['schema_element', $lacks
                ? 'something is missing in it. The schema expects: '.$wanted[1].'.'
                : 'this does not stand here. The schema expects: '.$wanted[1].'.', $lacks
                ? 'ينقصه شيء. المنتظر في المخطط: '.$wanted[1].'.'
                : 'ليس هذا موضعه. المنتظر في المخطط: '.$wanted[1].'.'];
        } elseif (str_contains($message, 'This element is not expected')) {
            [$rule, $en, $ar] = ['schema_element', 'this does not stand here.', 'ليس هذا موضعه.'];
        }

        return [
            'rule' => $rule.':'.$where,
            'message' => ($where === '' ? 'Line ' : $where.', line ').$error->line.': '.$en,
            'message_ar' => ($where === '' ? '' : $where.'، ').'السطر '.$error->line.': '.$ar,
        ];
    }
}
