<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use XMLReader;

/**
 * An answer in XML as the things and lists it means, so that a manifest reads it like any other: a value is text, an
 * element without anything in it is not told, and one that holds only things of one name is the list of them where that
 * name is `item`, `member` or `entry`, stands more than once, or is the singular of its own. Attributes are left out.
 * Nothing is fetched, no definition is read and no replacement is made.
 */
final class Xml
{
    private const DEEPEST = 40;

    private const OF_A_LIST = ['item', 'member', 'entry'];

    /** @return array<string, mixed>|false what stands inside the root, or false where it cannot be read to its end */
    public static function read(string $text): array|false
    {
        $before = libxml_use_internal_errors(true);
        $reader = new XMLReader;

        try {
            if ($text === '' || ! $reader->XML($text, null, LIBXML_NONET | LIBXML_COMPACT)) {
                return false;
            }

            while (@$reader->read()) {
                if (in_array($reader->nodeType, [XMLReader::DOC_TYPE, XMLReader::ENTITY_REF], true)) {
                    return false;
                }

                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $told = self::inside($reader);

                    // Whatever stands behind the end of the root is no answer either.
                    while (@$reader->read()) {
                        continue;
                    }

                    return $told === false || libxml_get_errors() !== [] ? false : (is_array($told) ? $told : []);
                }
            }

            return false;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    private static function inside(XMLReader $reader): mixed
    {
        if ($reader->isEmptyElement) {
            return null;
        }

        if ($reader->depth > self::DEEPEST) {
            return false;
        }

        [$name, $depth, $text, $things] = [$reader->localName, $reader->depth, '', []];

        while (@$reader->read()) {
            switch ($reader->nodeType) {
                case XMLReader::ENTITY_REF:
                    return false;
                case XMLReader::TEXT:
                case XMLReader::CDATA:
                    $text .= $reader->value;
                    break;
                case XMLReader::ELEMENT:
                    $of = $reader->localName;
                    $one = self::inside($reader);

                    if ($one === false) {
                        return false;
                    }

                    $things[$of][] = $one;
                    break;
                case XMLReader::END_ELEMENT:
                    if ($reader->depth === $depth) {
                        return self::meant($name, trim($text), $things);
                    }
            }
        }

        // It ended before this did.
        return false;
    }

    /** @param  array<string, list<mixed>>  $things */
    private static function meant(string $name, string $text, array $things): mixed
    {
        if ($things === []) {
            return $text === '' ? null : $text;
        }

        $only = (string) array_key_first($things);

        if (count($things) === 1 && (count($things[$only]) > 1 || in_array($only, self::OF_A_LIST, true) || $name === $only.'s' || $name === $only.'List')) {
            return $things[$only];
        }

        return array_map(static fn (array $ones): mixed => count($ones) === 1 ? $ones[0] : $ones, $things);
    }
}
