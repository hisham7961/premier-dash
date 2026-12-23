<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
use App\Domain\Support\WorkbookClaims;
use App\Models\AiAttachment;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\Common\Helper\CellHelper;
use Throwable;

/**
 * Spreadsheets: `.xlsx` and `.ods`, read as the values they already contain.
 *
 * This is the reader the brief's *"do not execute … formulas"* is really about, and the answer
 * is more structural than it sounds. A spreadsheet file stores, for every formula cell, both
 * the formula and the value the spreadsheet application last computed for it. OpenSpout hands
 * back both and computes neither: a `FormulaCell` carries `getValue()` — the formula text —
 * and `getComputedValue()` — what was cached in the file.
 *
 * This reader takes the cached value and discards the formula, counting how many cells it did
 * that for so the summary can say so. No expression is parsed, no function is looked up, no
 * cell reference is resolved. The owner's `=SUM(B2:B40)` arrives as the number their own Excel
 * wrote next to it, which is the only number anybody can honestly claim the file contains.
 *
 * Macro-enabled containers never reach here: `.xlsm` and friends are refused at the type gate,
 * because the sure way not to run a macro is not to accept the format designed to hold one.
 *
 * One more guard before OpenSpout is handed the file. Both formats are zip archives, and a zip
 * that expands a thousandfold is a denial-of-service dressed as a workbook, so the ratio is
 * measured from the archive's own directory first and an absurd one is refused without being
 * opened. What the sheets themselves claim to hold is asked with it: {@see WorkbookClaims}.
 */
final class WorkbookReader implements Reader
{
    /** What a formula cell says when the spreadsheet stored no value for it. */
    public const NO_STORED_VALUE = '(formula, no stored value)';

    /** Uncompressed-to-compressed ratio past which this is not a spreadsheet. */
    private const MAX_EXPANSION = 200;

    /** And an absolute ceiling, for a file that expands modestly from something enormous. */
    private const MAX_UNCOMPRESSED = 400 * 1024 * 1024;

    public function kind(): string
    {
        return Kinds::WORKBOOK;
    }

    public function version(): string
    {
        // 2: says so where a cell is longer than what is kept of one.
        return '2';
    }

    public function read(string $path, string $extension): Extraction
    {
        if (! $this->expansionIsSane($path) || WorkbookClaims::areAbsurd($path)) {
            return Extraction::unread(AiAttachment::FAILED, 'suspicious_archive');
        }

        $uncached = $this->uncachedFormulas($path, $extension);
        $reader = mb_strtolower($extension) === 'ods' ? new OdsReader : new XlsxReader;

        $sheets = [];
        $lines = [];
        $rowCount = 0;
        $widest = 0;
        $formulas = 0;
        $truncated = false;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($rowCount >= Limits::rows()) {
                    $truncated = true;

                    break;
                }

                $name = trim((string) $sheet->getName()) ?: 'Sheet';
                $sheetRows = 0;
                $lines[] = '## '.mb_strimwidth($name, 0, 60, '…');

                foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                    if ($rowCount >= Limits::rows()) {
                        $truncated = true;

                        break;
                    }

                    [$cells, $cut, $sawFormula] = $this->cells($row, (int) $rowNumber, $uncached);
                    $formulas += $sawFormula;
                    $truncated = $truncated || $cut;
                    $widest = max($widest, count($cells));

                    // A row of nothing is skipped rather than rendered as a line of pipes:
                    // blank rows are how people space a sheet out, and they carry no figures.
                    if (implode('', $cells) !== '') {
                        $lines[] = implode(' | ', $cells);
                        $rowCount++;
                        $sheetRows++;
                    }
                }

                $sheets[] = ['name' => $name, 'rows' => $sheetRows];
            }
        } catch (Throwable $e) {
            return Extraction::unread(AiAttachment::FAILED, 'parse_failed', ['error' => class_basename($e)]);
        } finally {
            $reader->close();
        }

        if ($rowCount === 0) {
            return Extraction::unread(AiAttachment::EMPTY, 'no_content', [
                'format' => $extension,
                'sheets' => $sheets,
            ], sheets: count($sheets));
        }

        [$text, $cappedText] = Text::cap(implode("\n", $lines), Limits::storedCharacters());

        return Extraction::read(
            text: $text,
            summary: [
                'format' => $extension,
                'sheets' => $sheets,
                // The reader is told, in words, on both clients: these cells held formulas,
                // and what was read is the value the spreadsheet itself had stored.
                'formula_cells' => $formulas,
                // And these held a formula with no stored value at all, so there is no figure
                // in the file to read. Counted separately because the two cases are different
                // facts and only one of them has a number in it.
                'uncached_formula_cells' => count($uncached),
            ],
            rows: $rowCount,
            columns: $widest,
            sheets: count($sheets),
            truncated: $truncated || $cappedText,
        );
    }

    /**
     * One row's cells as strings.
     *
     * @param  array<string, true>  $uncached  references of formula cells with no stored value
     * @return array{0: list<string>, 1: bool, 2: int}
     */
    private function cells(Row $row, int $rowNumber, array $uncached): array
    {
        $out = [];
        $formulas = 0;
        $cut = false;

        foreach ($row->getCells() as $cell) {
            if (count($out) >= Limits::columns()) {
                $cut = true;

                break;
            }

            if ($cell instanceof FormulaCell) {
                $formulas++;
                $computed = $cell->getComputedValue();

                // The cached value only. `getValue()` would be the formula text, and putting
                // that in front of a model invites it to work the formula out, which is
                // exactly the arithmetic the brief forbids it.
                //
                // A formula with no cached value is the case worth being careful about. It has
                // no figure in it — the spreadsheet never wrote one — and the reader library
                // reports that as the number zero. Writing a zero there would be a figure this
                // application invented, and *"never mark unavailable data as zero"* covers a
                // spreadsheet cell as squarely as it covers a metric. So those cells are known
                // by reference, from the sheet's own XML, and written out as what they are.
                $reference = CellHelper::getColumnLettersFromColumnIndex(count($out)).$rowNumber;

                $out[] = $computed === null || isset($uncached[$reference])
                    ? self::NO_STORED_VALUE
                    : $this->scalar($computed);

                continue;
            }

            $out[] = $this->scalar($cell->getValue());
        }

        // A long note in a cell is kept as its beginning, which is not all of it.
        $cut = $cut || array_any($out, static fn (string $cell): bool => mb_strwidth($cell) > Text::OF_A_CELL);
        $out = array_map(static fn (string $cell): string => mb_strimwidth($cell, 0, Text::OF_A_CELL, '…'), $out);

        return [$out, $cut, $formulas];
    }

    /** A cell value as text a person would recognise. */
    private function scalar(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i') === $value->format('Y-m-d').' 00:00'
                ? $value->format('Y-m-d')
                : $value->format('Y-m-d H:i'),
            is_float($value) || is_int($value) => rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.'),
            is_scalar($value) => (string) $value,
            default => '',
        };

        return str_replace(['|', "\n", "\r"], [' ', ' ', ' '], trim($text));
    }

    /**
     * Which cells hold a formula and no stored value.
     *
     * Read from the sheet XML directly, because the reader API cannot tell the two cases
     * apart: a formula cell whose `<v>` is missing and one whose `<v>` is `0` both arrive as
     * the number zero. The difference matters — one is a figure the owner's spreadsheet
     * computed and the other is a figure nothing computed — and resolving it by guessing which
     * zeros are real is not an option, so the references are collected here and the renderer
     * writes those cells out as what they are.
     *
     * Found by splitting on the closing cell tag and asking, of each cell, whether it held a
     * formula and no value. Linear, allocation-light, and unbothered by attribute order.
     *
     * Only `.xlsx`: an OpenDocument sheet carries the formula and the value on one element,
     * and OpenSpout's ODS reader hands back null for a formula with no `office:value`, which
     * the renderer already writes out honestly.
     *
     * @return array<string, true> cell references, e.g. `['D3' => true]`
     */
    private function uncachedFormulas(string $path, string $extension): array
    {
        if (mb_strtolower($extension) === 'ods') {
            return [];
        }

        $zip = new \ZipArchive;

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return [];
        }

        $found = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if (! str_starts_with($name, 'xl/worksheets/') || ! str_ends_with($name, '.xml')) {
                    continue;
                }

                $xml = $zip->getFromIndex($i, 48 * 1024 * 1024);

                if (! is_string($xml)) {
                    continue;
                }

                foreach (explode('</c>', $xml) as $cell) {
                    if (! str_contains($cell, '<f') || str_contains($cell, '<v')) {
                        continue;
                    }

                    if (preg_match('/<c\b[^>]*\br="([A-Z]+\d+)"/', $cell, $m) === 1) {
                        $found[$m[1]] = true;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $found;
    }

    /**
     * Is the archive's declared expansion plausible for a spreadsheet?
     *
     * Read from the central directory, which states both sizes without decompressing
     * anything — so a bomb is turned away before a byte of it is inflated.
     */
    private function expansionIsSane(string $path): bool
    {
        $zip = new \ZipArchive;

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            // Not openable as a zip. Let OpenSpout produce the real error; it knows more about
            // which part of the format is wrong than a ratio check does.
            return true;
        }

        $compressed = 0;
        $uncompressed = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);

            if ($stat === false) {
                continue;
            }

            $compressed += (int) $stat['comp_size'];
            $uncompressed += (int) $stat['size'];
        }

        $zip->close();

        if ($uncompressed > self::MAX_UNCOMPRESSED) {
            return false;
        }

        return $compressed === 0 || ($uncompressed / max($compressed, 1)) <= self::MAX_EXPANSION;
    }
}
