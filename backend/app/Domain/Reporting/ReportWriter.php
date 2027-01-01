<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\Files\LaidOut;
use App\Domain\Reporting\Files\LaidOutDocument;
use App\Domain\Reporting\Files\PageWidth;
use App\Domain\Reporting\Files\PaperTable;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\Files\XbrlDocument;
use App\Domain\Reporting\Files\XbrlFacts;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\Figures;
use App\Domain\Support\TemporaryFolder;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;
use XMLWriter;
use ZipArchive;

/**
 * Writes a report to a file, one method to a format.
 *
 * Rows arrive as a generator and are written as they come. Nothing here builds the whole
 * document in memory, because the stock report on a real catalogue is tens of thousands of rows
 * and an export that works in testing and exhausts memory in production is not an export.
 *
 * Numbers are written as text in CSV and XLSX. Spreadsheets parse numerics as IEEE doubles, so a
 * three-decimal dinar figure written as a number can come back with a rounding error — the exact
 * problem the decimal arithmetic elsewhere exists to avoid. Text keeps the digits that were
 * calculated. The person reading it can convert a column if they want to.
 *
 * XML and JSON are for a program, so they are written to a shape the report declares and read back
 * against it before the file counts as made. A zip is a package: its rows are whole tables. A PDF and
 * a workbook are given tables where `is_of_tables` says so, and have each under its own heading or on
 * a sheet of its own. XBRL is written from named facts, and a document without them cannot be asked
 * for. A file somebody else decides the layout of comes put together, and is written as it is whatever
 * its format is called.
 */
final class ReportWriter
{
    /** Rows of one table shown in the copy of a package made for reading. The file has all of them. */
    private const READABLE_ROWS = 1000;

    /** Letters of what is said of a file that stand on its first sheet, and as many again before any of it moves behind the rows. */
    private const AHEAD = 1600;

    /**
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>|Generator<int, BundledTable>  $rows  tables for a zip, a PDF or a workbook
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int, validation?: array<string, string>}
     */
    public function write(
        string $format,
        string $absolutePath,
        string $title,
        array $headers,
        Generator $rows,
        array $meta = [],
    ): array {
        if (($meta['layout'] ?? null) instanceof LaidOut) {
            return $this->laidOut($absolutePath, $title, $meta['layout'], $meta);
        }

        return match ($format) {
            'csv' => $this->csv($absolutePath, $headers, $rows, $meta),
            'xlsx' => $this->xlsx($absolutePath, $title, $headers, $rows, $meta),
            'pdf' => $this->pdf($absolutePath, $title, $headers, $rows, $meta),
            'xml' => $this->xml($absolutePath, $title, $rows, $meta),
            'json' => $this->json($absolutePath, $title, $rows, $meta),
            'zip' => $this->package($absolutePath, $title, $rows, $meta),
            'xbrl', 'ixbrl' => $this->taxonomyDocument($format, $absolutePath, $title, $headers, $rows, $meta),
            default => throw new \InvalidArgumentException("Unsupported format '{$format}'."),
        };
    }

    /**
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return array{path: string, bytes: int, rows: int}
     */
    private function csv(string $path, array $headers, Generator $rows, array $meta = []): array
    {
        $handle = self::open($path);

        // UTF-8 BOM. Excel on Windows assumes the system code page without it, and every Arabic
        // customer name in the file turns into mojibake — which looks like data corruption to
        // the person who opened it.
        fwrite($handle, "\xEF\xBB\xBF");

        // What the figures are, before the figures. A spreadsheet of amounts with no period,
        // currency or tax basis on it is the file somebody quotes from a year later.
        foreach ($this->provenance($meta) as $line) {
            fputcsv($handle, ['# '.$line], escape: '');
        }

        if ($this->provenance($meta) !== []) {
            fputcsv($handle, [''], escape: '');
        }

        fputcsv($handle, $headers, escape: '');
        $count = 0;

        foreach ($rows as $row) {
            fputcsv($handle, $this->stringify($row), escape: '');
            $count++;
        }

        fclose($handle);

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

    /**
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return array{path: string, bytes: int, rows: int}
     */
    private function xlsx(string $path, string $title, array $headers, Generator $rows, array $meta = []): array
    {
        $options = new XlsxOptions;
        $options->DEFAULT_COLUMN_WIDTH = 18;
        // Whoever prints it gets every column of a row on one sheet, however many sheets the rows take.
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToHeight: 0, fitToWidth: 1));

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $about = $this->provenance($meta);
        $count = 0;

        if ($meta['is_of_tables'] ?? false) {
            $names = [];

            foreach ($rows as $table) {
                $names === [] || $writer->addNewSheetAndMakeItCurrent();
                $names[] = $name = self::sheetName($table->title, $names);
                $writer->getCurrentSheet()->setName($name);
                $count += $this->sheet($writer, $table->title, [...$about, ...$table->notes], $table->headings(), $table->types(), $table->lines(), self::languageOf($meta) === 'ar');
                // What is said of the whole workbook stands on its first sheet.
                $about = [];
            }
        } else {
            $writer->getCurrentSheet()->setName(self::sheetName($title));
            $count = $this->sheet($writer, $title, $about, $headers, (array) ($meta['column_types'] ?? []), $rows, self::languageOf($meta) === 'ar');
        }

        $writer->close();

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

    /**
     * One sheet: what it is, what holds for all of it, and the rows, with a filter on their headings. It is as
     * wide as what is in it, its headings stay while it is gone through, and an Arabic one begins at the right.
     *
     * @param  list<string>  $about  what stands above the headings
     * @param  list<string>  $headers
     * @param  array<int|string, mixed>  $types
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return int how many rows there were
     */
    private function sheet(XlsxWriter $writer, string $title, array $about, array $headers, array $types, Generator $rows, bool $isArabic): int
    {
        $sheet = $writer->getCurrentSheet();
        $quiet = (new Style)->setFontColor('43454F')->setShouldWrapText(false);
        $figures = array_map(static fn (string $class): bool => $class === 'num', PaperTable::classes($types));
        $atItsEnd = array_map(static fn (): Style => (new Style)->setCellAlignment(CellAlignment::RIGHT), array_filter($figures));
        // Names of both languages begin at the same edge of their column. A heading longer than its figures takes a second line.
        $words = (new Style)->setCellAlignment($isArabic ? CellAlignment::RIGHT : CellAlignment::LEFT);
        $heading = (new Style)->setCellAlignment($isArabic ? CellAlignment::RIGHT : CellAlignment::LEFT)->setFontBold()->setShouldWrapText()->setCellVerticalAlignment(CellVerticalAlignment::BOTTOM)
            ->setBorder(new Border(new BorderPart(Border::BOTTOM, '0A0A0C', Border::WIDTH_THIN)));

        // A sheet of which nothing more is to be said begins with its headings: its name is what it is.
        foreach ($about === [] ? [] : [$title, ...$about, ''] as $at => $line) {
            $writer->addRow(Row::fromValues([$isArabic ? Figures::inSentence($line) : $line], $at === 0 ? (new Style)->setFontBold()->setFontSize(18)->setShouldWrapText(false) : $quiet));
        }

        $isTable = $headers !== [] && $headers !== [''];
        ! $isTable || $writer->addRow(Row::fromValuesWithStyles($headers, $heading, $atItsEnd));

        $top = $about === [] ? 1 : count($about) + 3;
        $long = array_map(static fn (string $header): int => (int) ceil(mb_strlen($header) / 2) + 2, array_values($headers));
        $count = 0;

        foreach ($rows as $row) {
            $cells = $this->stringify($row);
            $writer->addRow(Row::fromValuesWithStyles($cells, $words, $isTable ? $atItsEnd : []));
            $count++;

            foreach ($cells as $at => $cell) {
                $long[$at] = max($long[$at] ?? 0, mb_strlen($cell));
            }
        }

        if ($count === 0 && $isTable) {
            $writer->addRow(Row::fromValues([$isArabic ? 'لا صفوف هنا.' : 'No rows here.'], $quiet));
        }

        $view = (new SheetView)->setRightToLeft($isArabic);

        if ($isTable) {
            foreach ($long as $at => $signs) {
                $sheet->setColumnWidth(min(48, max(9, $signs + 2)), $at + 1);
            }

            // Not where what stands over the headings would leave no room for the rows.
            $top > 14 || $view->setFreezeRow($top + 1);
            $count === 0 || $sheet->setAutoFilter(new AutoFilter(0, $top, count($headers) - 1, $top + $count));
        }

        $sheet->setSheetView($view);

        return $count;
    }

    /**
     * The title without what a spreadsheet does not allow in the name of a sheet, and with a number
     * where another sheet has the name.
     *
     * @param  list<string>  $taken
     */
    private static function sheetName(string $title, array $taken = []): string
    {
        $name = trim((string) preg_replace('~[\\\\/?*:\[\]\s]+~u', ' ', $title), " '");
        $name = $name === '' ? 'Report' : rtrim(mb_substr($name, 0, 31), " '");
        $taken = array_map(mb_strtolower(...), $taken);

        for ($free = $name, $number = 2; in_array(mb_strtolower($free), $taken, true); $number++) {
            $free = rtrim(mb_substr($name, 0, 30 - strlen((string) $number)), " '").' '.$number;
        }

        return $free;
    }

    /**
     * PDF via headless Chromium.
     *
     * Chromium is already installed for the browser tooling, and it is the same engine the web
     * dashboard renders in — so a PDF looks like the screen it came from. The alternative was a
     * PHP PDF library with its own layout engine, its own font handling and its own opinion
     * about right-to-left text, which for an Arabic-first platform is the whole problem.
     *
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int}
     */
    private function pdf(string $path, string $title, array $headers, Generator $rows, array $meta): array
    {
        // Names that come as one line are parted by the comma of the language they are read in. One within a name stays.
        if (self::languageOf($meta) === 'ar' && is_string($meta['companies'] ?? null)) {
            $meta['companies'] = preg_replace('/, (?!(?:Inc|Ltd|Limited|LLC|L\.L\.C|LLP|PLC|Co|Corp|GmbH|S\.A|W\.?L\.?L|K\.?S\.?C)\b)/iu', '، ', $meta['companies']) ?? $meta['companies'];
        }

        $htmlPath = $path.'.html';
        $rowsPath = $path.'.rows';
        $width = new PageWidth;
        // The first sheet leads with a figure that is known when the last row is, so the rows are written first.
        $handle = self::open($rowsPath);

        if ($meta['is_of_tables'] ?? false) {
            $count = 0;
            $leads = [];

            foreach ($rows as $table) {
                fwrite($handle, self::sectionHead($table, $meta));
                $count += $this->sectionRows($handle, $table, $table->lines(), $meta, $width, $leads);
                fwrite($handle, '</section>');
            }

        } else {
            $table = new PaperTable($width, $meta);
            $isSaid = ($meta['columns'] ?? []) === ['note'];
            $count = $isSaid ? $this->nothing($handle, $rows, $meta) : $table->write($handle, $headers, $rows);
            $count > 0 || fwrite($handle, '<p class="nothing">'.e(self::said($meta, 'There are no rows in this file.', 'لا صفوف في هذا الملف.')).'</p>');
            fwrite($handle, $table->style());
            $leads = $isSaid || $count === 0 || ($table->isPaper() && $table->leads() === []) ? [] : ($table->leads() ?: [['figure' => PaperTable::figure((string) $count), 'says' => e(match ($meta['columns'][0] ?? '') {
                'scenario' => self::said($meta, 'Scenarios', 'السيناريوهات'),
                'check' => self::said($meta, 'Findings', 'عدد النتائج'),
                default => self::said($meta, 'Rows', 'عدد الصفوف'),
            })]]);
            // What is no figure of the report's own does not stand there a second time.
            $meta['rows'] = $isSaid || $count === 0 || ($table->leads() === [] && ! $table->isPaper()) ? null : PaperTable::figure((string) $count);
        }

        [$meta['notes'], $after] = self::ahead($meta);
        $after === [] || fwrite($handle, '<section class="after"><h2>'.e(self::said($meta, 'More about this file', 'المزيد عن هذا الملف')).'</h2><div class="notes in-two">'.self::noteLines($after, $meta).'</div></section>');
        fwrite($handle, self::pageSize($width, $meta).'</body></html>');
        fclose($handle);

        $handle = self::open($htmlPath);
        fwrite($handle, $this->documentHead($title, $meta, $leads));
        $written = fopen($rowsPath, 'rb');
        $written === false || stream_copy_to_stream($written, $handle);
        $written === false || fclose($written);
        fclose($handle);
        @unlink($rowsPath);

        self::printToPdf($htmlPath, $path);

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

    /**
     * What is said on the first sheet, and what would push the first row off it and stands behind the last one
     * instead. The first sheet then says so.
     *
     * @param  array<string, mixed>  $meta
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function ahead(array $meta): array
    {
        $notes = array_values(array_filter((array) ($meta['notes'] ?? []), static fn (mixed $note): bool => is_string($note) && $note !== ''));
        $long = 0;

        foreach ($notes as $at => $note) {
            $long += mb_strlen($note);

            if ($at > 0 && $long > self::AHEAD && mb_strlen(implode('', array_slice($notes, $at))) > self::AHEAD) {
                return [[...array_slice($notes, 0, $at), self::said($meta, 'More is said of this file behind its last row.', 'بقية ما يُقال عن هذا الملف بعد آخر صف فيه.')], array_slice($notes, $at)];
            }
        }

        return [$notes, []];
    }

    /** @param  array<string, mixed>  $meta */
    private static function sectionHead(BundledTable $table, array $meta): string
    {
        return '<section><h2>'.e($table->title).'</h2>'.self::noteLines($table->notes, $meta);
    }

    /**
     * What stands under the heading of one table of several. Sentences stand as they are, without a table
     * around them.
     *
     * @param  resource  $handle
     * @param  Generator<int, list<string|int|null>>  $lines
     * @param  array<string, mixed>  $meta
     * @param  list<array{figure: string, says: string, about?: string}>  $leads  the figure the paper of a view leads with
     * @return int how many there were
     */
    private function sectionRows($handle, BundledTable $table, Generator $lines, array $meta, PageWidth $width, array &$leads = []): int
    {
        if ($table->isProse()) {
            $count = 0;

            foreach ($lines as [$said]) {
                fwrite($handle, '<p class="said">'.self::prose((string) $said, $meta).'</p>');
                $count++;
            }

            return $count;
        }

        $onPaper = new PaperTable($width, ['column_types' => $table->types(), 'columns' => array_keys($table->columns), 'locale' => self::languageOf($meta), 'currency' => $meta['currency'] ?? null, 'words' => $table->words], isDrawn: false, leads: $table->leads);
        $count = $onPaper->write($handle, $table->headings(), $lines);
        $leads = $leads ?: array_filter([$onPaper->atAGlance()]);

        return $count;
    }

    /**
     * A report that has no rows to give says why, and the sentence stands where they would.
     *
     * @param  resource  $handle
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta  whose notes say it no second time
     */
    private function nothing($handle, Generator $rows, array &$meta): int
    {
        $count = 0;

        foreach ($rows as $row) {
            $said = (string) (array_values($row)[0] ?? '');
            $meta['notes'] = array_diff((array) ($meta['notes'] ?? []), [$said]);
            fwrite($handle, '<p class="nothing">'.self::prose($said, $meta).'</p>');
            $count++;
        }

        return $count;
    }

    /**
     * What the pages are told once every row is written: a wider sheet where the table needs one, and one that
     * stands upright where that holds it.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function pageSize(PageWidth $width, array $meta): string
    {
        return $width->isUpright() ? '<style>@page { size: A4; }</style>' : $width->style(self::languageOf($meta));
    }

    /**
     * A page somebody else composed, printed by the same browser. The bytes are returned and nothing
     * is left on the disk.
     *
     * @throws MissingPdfBrowser
     */
    public static function printed(string $html): string
    {
        return TemporaryFolder::during(static function (string $folder) use ($html): string {
            file_put_contents($folder.'/page.html', $html);
            self::printToPdf($folder.'/page.html', $folder.'/page.pdf');

            return (string) file_get_contents($folder.'/page.pdf');
        });
    }

    /** Turn the HTML into the PDF, and leave neither behind when that did not work. */
    private static function printToPdf(string $htmlPath, string $path): void
    {
        $binary = self::browser();

        if ($binary === null) {
            @unlink($htmlPath);

            throw new MissingPdfBrowser;
        }

        try {
            self::render($binary, $htmlPath, $path);
        } catch (ProcessFailedException|ProcessSignaledException $e) {
            throw new \RuntimeException(
                'PDF rendering failed. '.mb_substr($e->getProcess()->getErrorOutput(), 0, 400),
                previous: $e,
            );
        } finally {
            @unlink($htmlPath);
        }

        // Size, not existence: `--print-to-pdf` creates the file before it writes to it, so a
        // render whose command line was handed to another instance can leave a zero-byte one.
        // render() retries this shape; reaching here means every pass came back empty.
        if (! self::wrotePdf($path)) {
            @unlink($path);

            throw new \RuntimeException(rtrim(
                'Chromium reported success but wrote no PDF. '.self::$lastEmptyRender,
            ));
        }
    }

    /**
     * An XBRL instance, or the page a person can read with the same facts marked up in it.
     *
     * Whoever asks supplies the facts. This says nothing about whether they are the right ones.
     *
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int}
     */
    private function taxonomyDocument(string $format, string $path, string $title, array $headers, Generator $rows, array $meta): array
    {
        $facts = $meta['facts'] ?? null;

        if (! $facts instanceof XbrlFacts || $facts->facts === []) {
            throw new \InvalidArgumentException('XBRL is written from facts with a name in a taxonomy, and this document has none.');
        }

        $about = $this->provenance($meta);
        $count = $format === 'xbrl'
            ? XbrlDocument::instance($path, $facts, [$title, ...$about])
            : XbrlDocument::inline($path, $facts, $title, $headers, array_values((array) ($meta['column_types'] ?? [])), $rows, $about, self::languageOf($meta) === 'ar');

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

    /**
     * A file in a layout that is not ours.
     *
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int}
     */
    private function laidOut(string $path, string $title, LaidOut $file, array $meta): array
    {
        $count = LaidOutDocument::write($path, $file, array_map(self::xmlText(...), [$title, ...$this->provenance($meta)]));

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

    /**
     * XML in the shape the report declares.
     *
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int, validation: array<string, string>}
     */
    private function xml(string $path, string $title, Generator $rows, array $meta): array
    {
        [$shape, $columns] = self::declaredShape($meta);

        $xml = new XMLWriter;
        $xml->openUri($path);
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'report', $shape->namespace());
        $xml->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xml->writeAttribute('class', self::classOf($meta));
        $xml->writeAttribute('language', self::languageOf($meta));
        $xml->writeElement('title', self::xmlText($title));
        $xml->startElement('about');

        foreach ($this->provenance($meta) as $line) {
            $xml->writeElement('line', self::xmlText($line));
        }

        $xml->endElement();
        $xml->startElement('rows');
        $count = 0;

        foreach ($rows as $row) {
            $xml->startElement('row');

            foreach (array_values($row) as $index => $value) {
                $xml->startElement($columns[$index]);

                if ($value === null || $value === '') {
                    // Said to be empty, so nobody has to guess whether it was left out.
                    $xml->writeAttribute('xsi:nil', 'true');
                } else {
                    $xml->text(self::xmlText((string) $value));
                }

                $xml->endElement();
            }

            $xml->endElement();

            if (++$count % 500 === 0) {
                $xml->flush();
            }
        }

        $xml->endElement();
        $xml->writeElement('row_count', (string) $count);
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
        unset($xml);

        $validation = $shape->check('xml', $path);

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count, 'validation' => $validation];
    }

    /**
     * JSON in the shape the report declares, one row to a line.
     *
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int, validation: array<string, string>}
     */
    private function json(string $path, string $title, Generator $rows, array $meta): array
    {
        [$shape, $columns] = self::declaredShape($meta);
        $handle = self::open($path);

        fwrite($handle, "{\n");

        foreach ([
            'report' => $shape->namespace(),
            'title' => $title,
            'class' => self::classOf($meta),
            'language' => self::languageOf($meta),
            'about' => $this->provenance($meta),
        ] as $key => $value) {
            fwrite($handle, '"'.$key.'": '.self::encoded($value).",\n");
        }

        fwrite($handle, "\"rows\": [\n");
        $count = 0;

        foreach ($rows as $row) {
            $cells = [];

            foreach (array_values($row) as $index => $value) {
                $cells[$columns[$index]] = $value === null || $value === '' ? null : Figures::plain((string) $value);
            }

            fwrite($handle, ($count === 0 ? '' : ",\n").self::encoded($cells));
            $count++;
        }

        fwrite($handle, ($count === 0 ? '' : "\n")."],\n\"row_count\": ".$count."\n}\n");
        fclose($handle);

        $validation = $shape->check('json', $path);

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count, 'validation' => $validation];
    }

    /**
     * A package: every table as a file of its own, a copy of them made for reading, and an index
     * that says what each one is and carries its digest.
     *
     * `content_digest` is taken over the tables and nothing else, so two packages made from the same
     * figures carry the same one whenever they were made. The readable copy is left out of it: the
     * browser that prints it writes the time into the file.
     *
     * @param  Generator<int, BundledTable>  $tables
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int, validation: array<string, string>}
     */
    private function package(string $path, string $title, Generator $tables, array $meta): array
    {
        $workspace = $path.'.parts';

        if (! is_dir($workspace) && ! mkdir($workspace, 0o700, true)) {
            throw new \RuntimeException("Could not make {$workspace}.");
        }

        try {
            $files = [];
            $htmlPath = $workspace.'/reading-copy.html';
            $handle = self::open($htmlPath);
            $width = new PageWidth;
            fwrite($handle, $this->documentHead($title, $meta));

            foreach ($tables as $table) {
                $name = self::memberName(count($files) + 1, $table);
                $about = [
                    ...array_diff_key($meta, ['generated' => null, 'synced' => null]),
                    // What is said about the whole package is said in each of its files, because a
                    // file taken out of it and sent on has to say it too.
                    'notes' => [...(array) ($meta['notes'] ?? []), ...$table->notes],
                    'artifact_class' => $table->class,
                ];
                // A table may arrive as a stream and is written twice. All of it goes to its file, and
                // what the reading copy shows of it is kept on the way, so that a list of half a
                // million records is never in memory as a whole.
                $shown = [];
                $lines = (static function () use ($table, &$shown): Generator {
                    foreach ($table->lines() as $line) {
                        if (! $table->appendix && count($shown) < self::READABLE_ROWS) {
                            $shown[] = $line;
                        }

                        yield $line;
                    }
                })();

                $length = $this->csv($workspace.'/'.$name, $table->headings(), $lines, $about)['rows'];

                $files[] = [
                    'name' => $name,
                    'title' => $table->title,
                    'class' => $table->class,
                    'rows' => $length,
                    'sha256' => (string) hash_file('sha256', $workspace.'/'.$name),
                ];

                fwrite($handle, self::sectionHead($table, $meta));

                if ($table->appendix) {
                    fwrite($handle, self::noteLines([self::said($meta, 'See the file '.$name.'.', 'انظر الملف '.$name.'.')], $meta));
                } else {
                    $this->sectionRows($handle, $table, self::stream($shown), $meta, $width);

                    if ($length > self::READABLE_ROWS) {
                        fwrite($handle, self::noteLines([self::said(
                            $meta,
                            'The first '.self::READABLE_ROWS.' rows. All '.$length.' are in '.$name.'.',
                            'أول '.self::READABLE_ROWS.' صف. وكلها، وعددها '.$length.'، في الملف '.$name.'.',
                        )], $meta));
                    }
                }

                fwrite($handle, '</section>');
            }

            fwrite($handle, self::pageSize($width, $meta).'</body></html>');
            fclose($handle);

            $copy = null;

            if (self::browser() === null) {
                @unlink($htmlPath);
            } else {
                $copy = 'reading-copy.pdf';
                self::printToPdf($htmlPath, $workspace.'/'.$copy);
            }

            $manifest = [
                'title' => $title,
                'class' => self::classOf($meta),
                'what_this_is' => ArtifactClass::describe(self::classOf($meta)),
                ...(array) ($meta['manifest'] ?? []),
                'files' => $files,
                'content_digest' => self::contentDigest($files),
                'reading_copy' => $copy,
                'generated' => $meta['generated'] ?? null,
            ];
            file_put_contents(
                $workspace.'/manifest.json',
                json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n",
            );

            self::pack($path, $workspace, ['manifest.json', ...($copy === null ? [] : [$copy]), ...array_column($files, 'name')]);

            return [
                'path' => $path,
                'bytes' => (int) filesize($path),
                // The rows of all its tables, as with every other file: it is what the limit is about.
                'rows' => array_sum(array_column($files, 'rows')),
                'validation' => ['result' => 'indexed', 'content_digest' => $manifest['content_digest']],
            ];
        } finally {
            foreach (glob($workspace.'/*') ?: [] as $leftover) {
                @unlink($leftover);
            }

            @rmdir($workspace);
        }
    }

    /** What a table is called inside a package, by its place in it. */
    public static function memberName(int $position, BundledTable $table): string
    {
        return sprintf('%02d-%s.csv', $position, $table->name);
    }

    /** @param list<array{name: string, sha256: string}> $files */
    public static function contentDigest(array $files): string
    {
        return hash('sha256', implode("\n", array_map(
            static fn (array $file): string => $file['name'].' '.$file['sha256'],
            $files,
        )));
    }

    /** @param list<string> $names */
    private static function pack(string $path, string $workspace, array $names): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Could not open {$path} for writing.");
        }

        foreach ($names as $name) {
            $zip->addFile($workspace.'/'.$name, $name);
        }

        if (! $zip->close()) {
            throw new \RuntimeException('The package could not be put together.');
        }
    }

    /**
     * @template TRow
     *
     * @param  list<TRow>  $rows
     * @return Generator<int, TRow>
     */
    private static function stream(array $rows): Generator
    {
        yield from $rows;
    }

    /** @return resource */
    private static function open(string $path)
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Could not open {$path} for writing.");
        }

        return $handle;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{0: ReportShape, 1: list<string>} the shape, and the columns this file has
     */
    private static function declaredShape(array $meta): array
    {
        $shape = $meta['shape'] ?? null;

        if (! $shape instanceof ReportShape) {
            throw new \InvalidArgumentException('XML and JSON are written to a declared shape, and this report declares none.');
        }

        return [$shape, array_values((array) ($meta['columns'] ?? []))];
    }

    /** @param array<string, mixed> $meta */
    private static function classOf(array $meta): string
    {
        return (string) ($meta['artifact_class'] ?? ArtifactClass::MANAGEMENT_REPORT);
    }

    /** @param array<string, mixed> $meta */
    private static function languageOf(array $meta): string
    {
        return ($meta['locale'] ?? 'en') === 'ar' ? 'ar' : 'en';
    }

    /** @param array<string, mixed> $meta */
    private static function said(array $meta, string $en, string $ar): string
    {
        return self::languageOf($meta) === 'ar' ? $ar : $en;
    }

    private static function encoded(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** XML has no way to write most control characters, escaped or not. */
    private static function xmlText(string $value): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub(Figures::plain($value), 'UTF-8'));
    }

    /**
     * Run the browser over the HTML, with as little of the browser switched on as will still
     * draw the page.
     *
     * A report's HTML is assembled from mirrored Odoo text and from names an administrator
     * typed, and every one of those is escaped before it gets here — but the escaping is one
     * line of one method, and this process is the thing that would act on it if that line
     * were ever lost again. So the renderer is given nothing to act with:
     *
     * - `--host-resolver-rules=MAP * ~NOTFOUND` resolves no hostname at all. The document
     *   needs no network — its fonts are the machine's own and its CSS is inline — so this
     *   costs nothing, and it means a reference to somewhere else cannot carry a figure out
     *   of this server or pull anything in.
     * - `--block-new-web-contents` keeps the render to the one page it was given.
     * - extensions, sync, default apps, the first-run flow and background networking are all
     *   off: each is a component that would otherwise be initialised for a program whose
     *   whole job is to print one local file and exit.
     *
     * The sandbox is the one that cannot simply be asked for. Chromium needs user
     * namespaces, and a machine that withholds them refuses to launch sandboxed — which is
     * why `--no-sandbox` was here in the first place. Rather than keep the weaker setting
     * for every deployment because some deployments need it, the sandbox is tried first and
     * the answer remembered for the life of the worker; only a machine that genuinely cannot
     * sandbox pays the one extra launch, and only that machine renders unsandboxed.
     *
     * That refusal arrives in two different shapes, and the first version of this method
     * only recognised one of them. Running as root, Chromium declines before it forks and
     * exits 1. Running as an ordinary user under a kernel that forbids unprivileged user
     * namespaces — Ubuntu 24.04's default, and so every current GitHub Actions runner — the
     * zygote gets further, aborts, and the kernel signals the process; Symfony turns that
     * into a ProcessSignaledException thrown out of `run()` instead of an unsuccessful
     * process returned from it. Catching only the second shape meant the fallback never
     * ran, the answer was never remembered, and the export returned 500 on exactly the
     * machines the fallback exists for. Both shapes are now one failed attempt.
     *
     * ## And so is "it exited 0 and wrote nothing"
     *
     * There is a third shape, and it is the one this loop used to let past. Chromium keeps a
     * singleton lock on its user data directory; a second instance started against the same
     * profile hands its command line to the first and **exits 0, having printed nothing**.
     * No exit code, no signal, no stderr — a successful process and an absent file. In a
     * container that is not a theoretical arrangement: the `exports` supervisor runs more
     * than one worker on one host, every render shares Chromium's default profile, and the
     * pre-V4 review recorded a 500 from `POST /api/v1/exports` on three different reports
     * under concurrency (`docs/pre-v4-review/evidence/PHASE_D_FINDINGS.md` D3).
     *
     * A throwaway `--user-data-dir` per render was tried during that review and reverted: it
     * did not reliably clear the condition and it took the PDF loop from about a second to
     * about seventeen. So the fix is here instead, in the loop that already exists. A
     * process that succeeded and produced no readable file is a **failed attempt**, not a
     * finished render, and it re-enters the loop — the forwarding instance exits as soon as
     * it has printed, so the next pass finds the lock free. Only an attempt-exhausted render
     * leaves without a file, and `pdf()` turns that into the error it always did.
     *
     * The sandbox verdict is deliberately not touched by that shape: the process launched and
     * exited cleanly, so the sandbox is exactly as usable as it looked. Dropping to
     * `--no-sandbox` because a profile was locked would weaken every later render of the
     * worker for a reason that has nothing to do with sandboxing.
     *
     * @throws ProcessFailedException|ProcessSignaledException
     */
    private static function render(string $binary, string $htmlPath, string $pdfPath): void
    {
        // Only the first render of a worker tries both. Once the answer is known, a failure
        // is a failure: a machine that has already sandboxed successfully must not quietly
        // drop to --no-sandbox because one report's HTML made the renderer unhappy.
        $attempts = match (self::$sandboxUsable) {
            true => [true],
            false => [false],
            null => [true, false],
        };

        for ($pass = 1; $pass <= self::RENDER_PASSES; $pass++) {
            if ($pass > 1) {
                // The instance that swallowed the command line is on its way out; give it the
                // moment it needs to release the lock. Short, and only ever paid on a render
                // that would otherwise have answered 500.
                usleep(self::RENDER_RETRY_MICROSECONDS);
            }

            if (self::renderPass($binary, $htmlPath, $pdfPath, $attempts)) {
                return;
            }
        }
    }

    /**
     * One pass of the sandbox ladder.
     *
     * Returns true when the browser wrote a readable PDF, false when it exited cleanly and
     * wrote nothing — the shape the caller retries. A process that genuinely failed throws,
     * as it always did, because retrying it would only produce the same failure three times.
     *
     * @param  list<bool>  $attempts
     *
     * @throws ProcessFailedException|ProcessSignaledException
     */
    private static function renderPass(string $binary, string $htmlPath, string $pdfPath, array $attempts): bool
    {
        $profile = self::profileDirectory();

        foreach ($attempts as $index => $sandboxed) {
            self::clearProfileLock($profile);

            $process = new Process([
                $binary,
                '--headless',
                ...($sandboxed ? [] : ['--no-sandbox']),
                '--disable-gpu',
                '--disable-dev-shm-usage',
                '--disable-extensions',
                '--disable-background-networking',
                '--disable-sync',
                '--disable-default-apps',
                '--no-first-run',
                '--user-data-dir='.$profile,
                '--block-new-web-contents',
                '--host-resolver-rules=MAP * ~NOTFOUND',
                '--no-pdf-header-footer',
                '--print-to-pdf='.$pdfPath,
                'file://'.$htmlPath,
            ], timeout: 120);

            // A browser that cannot open a user namespace does not always get as far as an
            // exit code. Under the kernel hardening Ubuntu 24.04 ships, and that GitHub's
            // runners therefore have, the zygote aborts and the kernel signals the process —
            // which Symfony reports by throwing out of run() rather than by returning an
            // unsuccessful process. That is still this attempt failing, and on the machine
            // where the sandbox is the reason it has to fall through to the unsandboxed
            // attempt exactly as a non-zero exit does.
            $signaled = null;

            try {
                $process->run();
            } catch (ProcessSignaledException $e) {
                $signaled = $e;
            }

            if ($signaled === null && $process->isSuccessful()) {
                // The process launched and exited cleanly, so the sandbox question is
                // answered whatever the file looks like.
                if ($sandboxed) {
                    self::$sandboxUsable = true;
                }

                if (self::wrotePdf($pdfPath)) {
                    return true;
                }

                // Exit 0 and no readable file: another instance holds the profile and printed
                // nothing. A zero-byte leftover would satisfy `is_file()` on the next pass, so
                // it goes now.
                @unlink($pdfPath);

                // Kept for the message the caller finally throws. A browser that exits 0
                // having written nothing says why on stderr, and discarding it is what made
                // this condition take a review round to explain.
                self::$lastEmptyRender = mb_substr($process->getErrorOutput(), 0, 400);

                return false;
            }

            // The last attempt's failure is the one the caller hears about. An earlier one is
            // only evidence that this machine cannot sandbox, which is recorded rather than
            // rediscovered on the next export.
            if ($index === array_key_last($attempts)) {
                throw $signaled ?? new ProcessFailedException($process);
            }

            self::$sandboxUsable = false;
        }

        return false;
    }

    /**
     * Where the browser keeps its profile.
     *
     * Named rather than left to Chromium, for two reasons that have nothing to do with each
     * other. The first is that it has to be writable: the production image runs as `www-data`,
     * whose `$HOME` is not guaranteed to exist in `php:8.3-fpm-alpine`, and a Chromium that
     * cannot write a profile exits before it draws anything — which would have made the
     * browser this release installs useless on the machine it was installed for.
     *
     * The second is that it is *fixed*, not per render. A throwaway profile per render was
     * tried during the pre-V4 review and reverted: it took the PDF loop from about a second to
     * about seventeen, because every render then paid Chromium's first-run initialisation. A
     * directory in the container's own temp space is initialised once, is private to that
     * container, and costs nothing after the first PDF.
     *
     * It does not remove the singleton lock between two renders inside one container — two
     * php-fpm workers, or two Horizon processes, still share it. That is what the retry in
     * render() is for.
     */
    private static function profileDirectory(): string
    {
        // Per process, not per machine. Two export workers on one host is the ordinary state
        // of the `exports` supervisor, and two instances against one profile is the whole of
        // the defect below.
        $path = sys_get_temp_dir().'/premier-chromium-'.getmypid();

        if (! is_dir($path)) {
            @mkdir($path, 0o700, true);
        }

        return $path;
    }

    /**
     * Break the profile's singleton lock before launching into it.
     *
     * This is the mechanism behind the intermittent 500 the pre-V4 review recorded as D3, and
     * it is not intermittent at all once it starts. Chromium claims a profile with a symlink
     * called `SingletonLock` naming `<host>-<pid>`, and it removes it on a clean exit. An
     * instance that is killed — a worker restarted, a request that timed out, a container
     * stopped mid-render — leaves it behind, and from that moment **every** render against
     * that profile fails with
     *
     *     Failed to create .../SingletonLock: File exists (17)
     *
     * Measured here: forty sequential renders through this class, sixteen of which failed, and
     * every failure after the first was this. Retrying does not help, because the lock does
     * not expire; the profile is poisoned until something deletes the file.
     *
     * Chromium is supposed to break a lock whose pid is dead. It does not always manage it —
     * the pid it reads can belong to a live, unrelated process in a container that recycles
     * pids, and the hostname check is unreliable in one. So the lock is cleared here, before
     * each attempt, which is safe for one reason: the profile belongs to this process alone
     * (see profileDirectory()), `render()` is synchronous, and therefore no instance of ours
     * can be holding it when this runs.
     */
    private static function clearProfileLock(string $profile): void
    {
        foreach (['SingletonLock', 'SingletonSocket', 'SingletonCookie'] as $name) {
            $path = $profile.'/'.$name;

            // is_link() rather than file_exists(): the lock is a dangling symlink whose target
            // is a host and a pid, and file_exists() follows it and answers false.
            if (is_link($path) || file_exists($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Whether the browser left a PDF worth returning.
     *
     * Size, not existence. `--print-to-pdf` creates the file before it writes to it, so a
     * render that was interrupted — or one whose command line was handed to another instance
     * at the wrong moment — can leave a zero-byte file that every `is_file()` check in this
     * class would call a finished report.
     */
    private static function wrotePdf(string $pdfPath): bool
    {
        clearstatcache(true, $pdfPath);

        return is_file($pdfPath) && filesize($pdfPath) > 0;
    }

    /**
     * Whether this machine could launch a sandboxed browser, once it has been tried.
     *
     * Null until the first render of the worker. False is remembered so a container without
     * user namespaces does not start a doomed process before every PDF it writes.
     */
    private static ?bool $sandboxUsable = null;

    /** What the browser last said on stderr while exiting 0 and writing nothing. */
    private static string $lastEmptyRender = '';

    /**
     * How many times a render may be attempted before the export is refused.
     *
     * Three, because the condition it exists for is a lock held by a sibling worker that is
     * already exiting. A render that is still empty on the third pass is not waiting on a
     * lock, and a fourth would only delay the error the caller has to be told about.
     */
    private const RENDER_PASSES = 3;

    /** Between passes. Long enough for an exiting instance to drop the profile lock. */
    private const RENDER_RETRY_MICROSECONDS = 250_000;

    /**
     * The headless browser that turns the HTML into a PDF, or null if this machine has none.
     *
     * A hard-coded path is a dev box's path. The configured value wins when it is set, and
     * otherwise the usual names are tried in turn — a build machine has Chrome, a container
     * has chromium, and a laptop has whichever came with the operating system. Returning
     * null rather than guessing lets the caller say "this machine cannot make PDFs", which
     * is a true sentence and a fixable one; a 500 from a missing file is neither.
     */
    public static function browser(): ?string
    {
        $configured = config('premier.exports.chromium_binary');
        $key = is_string($configured) ? $configured : '';

        return self::$resolvedBrowser[$key] ??= self::findBrowser($key);
    }

    private static function findBrowser(string $configured): ?string
    {
        if ($configured !== '') {
            return self::runnable($configured) ? $configured : null;
        }

        foreach (['/usr/bin/chromium', '/usr/bin/chromium-browser', '/opt/pw-browsers/chromium'] as $path) {
            if (self::runnable($path)) {
                return $path;
            }
        }

        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $name) {
            $found = trim((string) shell_exec('command -v '.escapeshellarg($name).' 2>/dev/null'));

            if ($found !== '' && self::runnable($found)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Whether this path is a browser that will actually start.
     *
     * `is_executable()` alone is a claim about permission bits, and it was not enough. CI
     * ran the binary this container keeps at /opt/pw-browsers/chromium and got
     * `sh: exec: not found` from a path that had passed the check — a symlink into a
     * browser bundle that is on this machine and not on a build runner. The export then
     * returned 500 instead of the 503 the controller has for exactly this case, so a
     * missing capability was reported as a broken server.
     *
     * So the candidate is asked for its version. It costs one short process on the first
     * call of a worker and the answer is remembered for the rest of it.
     */
    private static function runnable(string $path): bool
    {
        if (! is_file($path) || ! is_executable($path)) {
            return false;
        }

        $probe = new Process([$path, '--version']);
        $probe->setTimeout(10);

        try {
            $probe->run();
        } catch (\Throwable) {
            return false;
        }

        return $probe->isSuccessful();
    }

    /**
     * The sentences that have to travel with every file, in the order a reader needs them.
     *
     * Period first — the single thing most likely to be misquoted — then whose figures they
     * are, the currency, the tax basis, when the file was made, and how fresh the mirrored
     * data behind it was. Then whatever the report says about its own method and about any
     * part of its source data that was never imported.
     *
     * @param  array<string, mixed>  $meta
     * @return list<string>
     */
    private function provenance(array $meta): array
    {
        $lines = self::standing($meta);

        foreach (self::facts($meta) as [$name, $value]) {
            $lines[] = $name.': '.$value;
        }

        foreach ((array) ($meta['notes'] ?? []) as $note) {
            if (is_string($note) && $note !== '') {
                $lines[] = $note;
            }
        }

        return $lines;
    }

    /**
     * What a file is about: which days, whose books, in what money, from which rules.
     *
     * @param  array<string, mixed>  $meta
     * @return list<array{0: string, 1: string}> a name and what it says
     */
    private static function facts(array $meta): array
    {
        $facts = [];

        foreach ([
            [self::said($meta, 'Period', 'الفترة'), $meta['period'] ?? null],
            [self::said($meta, 'Companies', 'الشركات'), $meta['companies'] ?? null],
            [self::said($meta, 'Legal entity', 'الكيان القانوني'), $meta['entity'] ?? null],
            [self::said($meta, 'Currency', 'العملة'), $meta['currency'] ?? null],
            [self::said($meta, 'Rules used', 'القواعد المستخدمة'), $meta['rules'] ?? null],
            [self::said($meta, 'Taxonomy', 'التصنيف'), $meta['taxonomy'] ?? null],
            [self::said($meta, 'Made on a schedule', 'أُعد وفق جدولة'), $meta['scheduled'] ?? null],
            [self::said($meta, 'Generated', 'تاريخ الإصدار'), $meta['generated'] ?? null],
            [self::said($meta, 'Data synced', 'آخر مزامنة'), $meta['synced'] ?? null],
        ] as [$name, $value]) {
            if ($value !== null && $value !== '') {
                $facts[] = [$name, (string) $value];
            }
        }

        return $facts;
    }

    /**
     * What kind of document this is, first of everything. A management figure is one glance away
     * from being read as a filed statement, and a file outlives the page it was downloaded from.
     *
     * @param  array<string, mixed>  $meta
     * @return list<string>
     */
    private static function standing(array $meta): array
    {
        $said = isset($meta['artifact_class']) ? ArtifactClass::describe((string) $meta['artifact_class']) : null;

        return $said === null ? [] : [$said[self::languageOf($meta)]];
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $meta
     */
    private function pdfHead(string $title, array $headers, array $meta): string
    {
        return $this->documentHead($title, $meta).$this->tableHead($headers, $meta);
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $meta
     */
    private function tableHead(array $headers, array $meta): string
    {
        return PaperTable::head($headers, PaperTable::classes((array) ($meta['column_types'] ?? [])));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array{figure: string, says: string, about?: string}>  $leads  what the report comes down to, already markup
     */
    private function documentHead(string $title, array $meta, array $leads = []): string
    {
        $isRtl = ($meta['locale'] ?? 'en') === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';

        /*
         * Escaped here, like every other piece of text in this document.
         *
         * The title and the line under it are the only two strings in the PDF that come from
         * a person rather than from the application: a report's title can be one the reader
         * typed for an ad-hoc view, and the companies line is built from display names an
         * administrator sets. Both were being interpolated into the HTML raw while the notes
         * beside them, the column headers and every cell went through `e()`. Chromium then
         * parsed whatever was in those fields as part of the document — and at the time it was
         * started with --no-sandbox unconditionally, so a field in a settings form was
         * reaching a rendering engine's parser with nothing between the two. What the renderer
         * is given now is in `render()`: the sandbox is tried first and --no-sandbox is kept
         * only as the fallback for a machine that cannot launch sandboxed at all.
         */
        $heading = e($title);

        // A name with a company and its days in it is set lower, and no day of it is taken apart.
        $isLong = mb_strlen($title) > 36 ? ' is-long' : '';
        $named = $isRtl ? self::prose($title, $meta) : preg_replace('/\d{4}-\d\d-\d\d/', '<bdi>$0</bdi>', $heading);

        // Each fact under its own name and fenced off from the next: a line of Latin names and dates
        // run together is laid out from the wrong end on a page that reads from the right.
        $days = (string) ($meta['period'] ?? '');
        $subtitle = implode('', array_map(
            static fn (array $fact): string => '<span><b>'.e($fact[0]).'</b> <bdi>'.self::prose($fact[1], $meta).'</bdi></span>',
            // An instant that came as a program writes it is read as a day and an hour.
            self::facts(['period' => null, 'synced' => preg_replace('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d):\d\d.*$/', '$1 $2', (string) ($meta['synced'] ?? ''))] + $meta),
        )).(($meta['rows'] ?? null) === null ? '' : '<span><b>'.e(self::said($meta, 'Rows', 'عدد الصفوف')).'</b> <bdi>'.$meta['rows'].'</bdi></span>');

        // Method and availability stand on the first sheet rather than in a footnote: a reader who
        // only looks at page one is exactly the reader who needs them.
        $notes = self::noteLines([...self::standing($meta), ...(array) ($meta['notes'] ?? [])], $meta);
        $notes = $notes === '' ? '' : '<div class="notes'.(substr_count($notes, '<p') > 2 ? ' in-two' : '').'">'.$notes.'</div>';

        // And on every page, because a page is printed and handed over on its own: what kind of paper it is,
        // when it was made, and from the second on what, over which days, whose and in what money.
        $language = self::languageOf($meta);
        [$start, $end] = $isRtl ? ['right', 'left'] : ['left', 'right'];
        $css = view('paper.report', [
            'direction' => $dir,
            'page' => $isRtl ? 'صفحة' : 'Page',
            'of' => $isRtl ? 'من' : 'of',
            'running' => array_map(self::marginText(...), [
                'top-'.$start => $isRtl ? Figures::inSentence($title) : $title,
                'top-center' => $isRtl ? Figures::inSentence($days) : $days,
                'top-'.$end => implode($isRtl ? '، ' : ', ', array_filter([self::inTheTitle($meta, $title) ? '' : mb_strimwidth((string) ($meta['companies'] ?? $meta['entity'] ?? ''), 0, 140, '…'), (string) ($meta['currency'] ?? '')])),
                'bottom-'.$start => isset($meta['artifact_class']) ? (ArtifactClass::label((string) $meta['artifact_class'])[$language] ?? '') : '',
                'bottom-'.$end => ($meta['generated'] ?? '') === '' ? '' : self::said($meta, 'Generated', 'تاريخ الإصدار').": \u{2066}".$meta['generated']."\u{2069}",
            ]),
        ])->render();
        $house = view('house.mark')->render().($isRtl ? 'لوحة بريمير' : 'Premier Dashboard');
        $says = $days === '' ? '' : '<p class="days"><b>'.e(self::said($meta, 'Period', 'الفترة')).'</b> '.($isRtl ? self::prose($days, $meta) : preg_replace('/\d{4}-\d\d-\d\d/', '<bdi>$0</bdi>', self::prose($days, $meta))).'</p>';
        $figures = $leads === [] ? '' : '<div class="figures'.match (count($leads)) {
            1 => '', 4 => ' of-many of-four', default => ' of-many'
        }.'">'.implode('', array_map(
            static fn (array $one): string => '<p class="figure"><b>'.(isset($one['about']) ? '<i>'.$one['about'].'</i> ' : '').'<bdi dir="ltr">'.$one['figure'].'</bdi></b><span>'.$one['says'].'</span></p>',
            $leads,
        )).'</div>';

        return <<<HTML
        <!DOCTYPE html>
        <html lang="{$language}" dir="{$dir}">
        <head>
        <meta charset="utf-8">
        <title>{$heading}</title>
        <style>{$css}</style>
        </head>
        <body>
        <header>
          <div class="house">{$house}</div>
          <div class="named{$isLong}"><h1>{$named}</h1>{$says}</div>
          {$figures}
          <div class="subtitle">{$subtitle}</div>
          {$notes}
        </header>
        HTML;
    }

    /**
     * Words as a string of the stylesheet, which is where the margins of a sheet take theirs from. Whatever is
     * no letter, figure or space is written as its number, so nothing in a name can end the string or the sheet.
     */
    private static function marginText(string $words): string
    {
        return $words === '' ? '' : (string) preg_replace_callback('/[^\p{L}\p{M}\p{N} ]/u', static fn (array $sign): string => sprintf('\\%X ', mb_ord($sign[0])), $words);
    }

    /**
     * Whether the title names whose report it is: the head of a sheet says a company once.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function inTheTitle(array $meta, string $title): bool
    {
        $whose = (string) ($meta['companies'] ?? $meta['entity'] ?? '');

        return $whose !== '' && str_contains($title, $whose);
    }

    /** A sentence as it goes onto the page, with its figures the right way round. @param array<string, mixed> $meta */
    private static function prose(string $text, array $meta): string
    {
        return self::fenced(self::languageOf($meta) === 'ar' ? Figures::inSentence($text) : $text);
    }

    /**
     * Words with what is fenced off in them fenced by the page. The signs that do it in plain text have no letter
     * to stand for them, and whoever looks for a day in the finished file would not find it beside one.
     */
    public static function fenced(string $text): string
    {
        return (string) preg_replace(["/\u{2066}([^\u{2069}]*)\u{2069}/u", "/\u{2068}([^\u{2069}]*)\u{2069}/u"], ['<bdi dir="ltr">$1</bdi>', '<bdi>$1</bdi>'], e($text));
    }

    /**
     * A sentence with no letter of the language of the file runs its own way, or its last point stands before its first word.
     *
     * @param  array<string, mixed>  $meta
     */
    private static function runs(string $said, array $meta): string
    {
        $isArabic = self::languageOf($meta) === 'ar';

        return match (true) {
            $isArabic && preg_match('/\p{Arabic}/u', $said) !== 1 && preg_match('/\p{Latin}/u', $said) === 1 => ' dir="ltr"',
            ! $isArabic && preg_match('/\p{Latin}/u', $said) !== 1 && preg_match('/\p{Arabic}/u', $said) === 1 => ' dir="rtl"',
            default => '',
        };
    }

    /**
     * @param  array<int, mixed>  $notes
     * @param  array<string, mixed>  $meta
     */
    private static function noteLines(array $notes, array $meta): string
    {
        $lines = '';

        foreach ($notes as $note) {
            if (is_string($note) && $note !== '') {
                $lines .= '<p class="note"'.self::runs($note, $meta).'>'.self::prose($note, $meta).'</p>';
            }
        }

        return $lines;
    }

    /**
     * @param  list<string|int|null>  $row
     * @return list<string>
     */
    private function stringify(array $row): array
    {
        return array_map(static fn ($value): string => self::safeCell(Figures::plain((string) $value)), $row);
    }

    /**
     * Stop a spreadsheet treating a cell as a formula.
     *
     * Excel, Numbers and LibreOffice all read a cell beginning with =, +, -, @, a tab or a
     * carriage return as a formula rather than as text. The values in these reports come from
     * Odoo — a partner name, an order reference, a product label — so a name beginning with
     * one of those characters becomes executable content in a file the owner opens on a
     * different machine from the one that made it.
     *
     * A leading apostrophe is the mitigation every one of those applications understands: it
     * means "what follows is text". It is added only where it is needed.
     *
     * Negative money is the false positive to avoid. `-1,234.500` must stay a number, so a
     * value that is only digits, separators and a leading sign is left alone.
     */
    /**
     * The browser this machine has, once it has been looked for, keyed by the configured
     * path that was in force when the search ran — `''` when nothing is configured.
     *
     * Keyed rather than a single value because the configured path is the question, not a
     * detail of it: a test that points the configuration at a binary that is not there is
     * asking a different question from the one already answered, and a plain memo would
     * have handed it yesterday's answer.
     *
     * @var array<string, ?string>
     */
    private static array $resolvedBrowser = [];

    public static function safeCell(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        if (! str_contains("=+-@\t\r", $value[0])) {
            return $value;
        }

        // A number, not a formula.
        if (preg_match('/^[-+]?[\d][\d,.\s]*%?$/u', $value) === 1) {
            return $value;
        }

        return "'".$value;
    }
}
