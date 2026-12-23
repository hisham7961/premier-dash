<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Support\CharacterSet;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use XMLWriter;

/**
 * Writes a file somebody else decides the layout of, and nothing into it that is not in that layout.
 *
 * XML has a place for a remark that no program reads, so what every file here says about itself stands
 * there. A line of fixed width and a sheet have none, and whoever hands such a file on says it beside
 * it.
 */
final class LaidOutDocument
{
    /**
     * @param  list<string>  $about  what every file says about itself
     * @return int how many elements, lines or rows were written
     */
    public static function write(string $path, LaidOut $file, array $about): int
    {
        return match ($file->is) {
            LaidOut::TREE => self::tree($path, $file, $about),
            LaidOut::WORKBOOK => self::workbook($path, $file),
            default => self::text($path, $file),
        };
    }

    /** @param  list<string>  $about */
    private static function tree(string $path, LaidOut $file, array $about): int
    {
        $xml = new XMLWriter;
        $xml->openUri($path);
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');

        if ($about !== []) {
            // Two hyphens end a comment, so none is left in one.
            $xml->writeComment(' '.str_replace('-', ' ', implode(' | ', $about)).' ');
        }

        $written = self::element($xml, (array) $file->root, $file->namespaces);
        $xml->endDocument();
        $xml->flush();

        return $written;
    }

    /**
     * @param  array<string, mixed>  $element
     * @param  array<string, string>  $namespaces  declared on it
     */
    private static function element(XMLWriter $xml, array $element, array $namespaces = []): int
    {
        $xml->startElement((string) $element['name']);

        foreach ($namespaces as $prefix => $address) {
            $xml->writeAttribute($prefix === '' ? 'xmlns' : 'xmlns:'.$prefix, $address);
        }

        foreach ($element['attributes'] as $name => $value) {
            $xml->writeAttribute((string) $name, $value);
        }

        if ($element['text'] !== '') {
            $xml->text($element['text']);
        }

        $written = 1;

        foreach ($element['children'] as $child) {
            $written += self::element($xml, $child);
        }

        $xml->endElement();

        return $written;
    }

    private static function text(string $path, LaidOut $file): int
    {
        $lines = $file->is === LaidOut::LINES ? $file->lines : array_map(static fn (array $row): string => self::row($row, $file->separator), $file->rows);
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new RuntimeException('The file could not be written.');
        }

        fwrite($handle, CharacterSet::mark($file->characters));

        foreach ($lines as $line) {
            $encoded = CharacterSet::encode($line, $file->characters);

            if ($encoded === null) {
                // Whoever put the lines together has asked. A question mark is never written in its place.
                fclose($handle);

                throw new RuntimeException('A line has a character this file cannot hold.');
            }

            fwrite($handle, $encoded.$file->lineEnd);
        }

        fclose($handle);

        return count($lines);
    }

    /** @param  list<string>  $row */
    private static function row(array $row, string $separator): string
    {
        return implode($separator, array_map(
            static fn (string $value): string => strpbrk($value, $separator."\"\r\n") === false ? $value : '"'.str_replace('"', '""', $value).'"',
            $row,
        ));
    }

    /** Every cell as text. As a number a spreadsheet would keep it to about fifteen digits. */
    private static function workbook(string $path, LaidOut $file): int
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($file->sheet);

        foreach ($file->rows as $row) {
            // Named as what it is. Left to guess, the writer would make a formula of a text that begins like one.
            $writer->addRow(new Row(array_map(static fn (string $value): StringCell => new StringCell($value, null), $row)));
        }

        $writer->close();

        return count($file->rows);
    }
}
