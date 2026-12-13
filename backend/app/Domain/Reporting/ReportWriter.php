<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Writes a report to a file in one of three formats.
 *
 * Rows arrive as a generator and are written as they come. Nothing here builds the whole
 * document in memory, because the stock report on a real catalogue is tens of thousands of rows
 * and an export that works in testing and exhausts memory in production is not an export.
 *
 * Numbers are written as text in CSV and XLSX. Spreadsheets parse numerics as IEEE doubles, so a
 * three-decimal dinar figure written as a number can come back with a rounding error — the exact
 * problem the decimal arithmetic elsewhere exists to avoid. Text keeps the digits that were
 * calculated. The person reading it can convert a column if they want to.
 */
final class ReportWriter
{
    /**
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @param  array<string, mixed>  $meta
     * @return array{path: string, bytes: int, rows: int}
     */
    public function write(
        string $format,
        string $absolutePath,
        string $title,
        array $headers,
        Generator $rows,
        array $meta = [],
    ): array {
        return match ($format) {
            'csv' => $this->csv($absolutePath, $headers, $rows),
            'xlsx' => $this->xlsx($absolutePath, $title, $headers, $rows),
            'pdf' => $this->pdf($absolutePath, $title, $headers, $rows, $meta),
            default => throw new \InvalidArgumentException("Unsupported format '{$format}'."),
        };
    }

    /**
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return array{path: string, bytes: int, rows: int}
     */
    private function csv(string $path, array $headers, Generator $rows): array
    {
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Could not open {$path} for writing.");
        }

        // UTF-8 BOM. Excel on Windows assumes the system code page without it, and every Arabic
        // customer name in the file turns into mojibake — which looks like data corruption to
        // the person who opened it.
        fwrite($handle, "\xEF\xBB\xBF");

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
    private function xlsx(string $path, string $title, array $headers, Generator $rows): array
    {
        $options = new XlsxOptions;
        $options->DEFAULT_COLUMN_WIDTH = 18;

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(mb_substr($title, 0, 31));

        $headerStyle = (new Style)
            ->setFontBold()
            ->setShouldWrapText(false)
            ->setCellAlignment(CellAlignment::LEFT);

        $writer->addRow(Row::fromValues($headers, $headerStyle));

        $count = 0;

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($this->stringify($row)));
            $count++;
        }

        $writer->close();

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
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
        $htmlPath = $path.'.html';
        $handle = fopen($htmlPath, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Could not open {$htmlPath} for writing.");
        }

        fwrite($handle, $this->pdfHead($title, $headers, $meta));

        $count = 0;

        foreach ($rows as $row) {
            $cells = '';

            foreach ($this->stringify($row) as $value) {
                $cells .= '<td>'.e((string) $value).'</td>';
            }

            fwrite($handle, '<tr>'.$cells.'</tr>');
            $count++;
        }

        fwrite($handle, $this->pdfFoot($count));
        fclose($handle);

        $binary = self::browser();

        if ($binary === null) {
            @unlink($htmlPath);

            throw new MissingPdfBrowser;
        }

        $process = new Process([
            $binary,
            '--headless',
            '--no-sandbox',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            '--no-pdf-header-footer',
            '--print-to-pdf='.$path,
            'file://'.$htmlPath,
        ], timeout: 120);

        try {
            $process->mustRun();
        } catch (ProcessFailedException $e) {
            @unlink($htmlPath);

            throw new \RuntimeException(
                'PDF rendering failed. '.mb_substr($process->getErrorOutput(), 0, 400),
                previous: $e,
            );
        }

        @unlink($htmlPath);

        if (! is_file($path)) {
            throw new \RuntimeException('Chromium reported success but wrote no PDF.');
        }

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
    }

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

        if (is_string($configured) && $configured !== '') {
            return is_executable($configured) ? $configured : null;
        }

        foreach (['/opt/pw-browsers/chromium', '/usr/bin/chromium', '/usr/bin/chromium-browser'] as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $name) {
            $found = trim((string) shell_exec('command -v '.escapeshellarg($name).' 2>/dev/null'));

            if ($found !== '' && is_executable($found)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $meta
     */
    private function pdfHead(string $title, array $headers, array $meta): string
    {
        $isRtl = ($meta['locale'] ?? 'en') === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';

        $subtitle = collect([
            $meta['period'] ?? null,
            $meta['companies'] ?? null,
            $meta['currency'] ?? null,
        ])->filter()->implode(' · ');

        $headerCells = '';

        foreach ($headers as $header) {
            $headerCells .= '<th>'.e($header).'</th>';
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="{$dir}" dir="{$dir}">
        <head>
        <meta charset="utf-8">
        <title>{$title}</title>
        <style>
          @page { size: A4 landscape; margin: 14mm 10mm 16mm; }
          * { box-sizing: border-box; }
          body {
            font-family: "Noto Sans Arabic", "DejaVu Sans", system-ui, sans-serif;
            font-size: 8.5pt; color: #1a1d29; margin: 0;
          }
          header { border-bottom: 2px solid #1e2a5a; padding-bottom: 8px; margin-bottom: 12px; }
          h1 { font-size: 15pt; margin: 0 0 3px; color: #1e2a5a; letter-spacing: -0.01em; }
          .subtitle { font-size: 8pt; color: #5b6176; }
          table { width: 100%; border-collapse: collapse; }
          thead { display: table-header-group; }
          th {
            background: #1e2a5a; color: #fff; text-align: start; font-weight: 600;
            padding: 5px 7px; font-size: 8pt; white-space: nowrap;
          }
          td { padding: 4px 7px; border-bottom: 1px solid #e6e8ef; vertical-align: top; }
          tr { break-inside: avoid; }
          tbody tr:nth-child(even) { background: #f7f8fb; }
          footer { margin-top: 10px; font-size: 7.5pt; color: #5b6176; }
        </style>
        </head>
        <body>
        <header>
          <h1>{$title}</h1>
          <div class="subtitle">{$subtitle}</div>
        </header>
        <table><thead><tr>{$headerCells}</tr></thead><tbody>
        HTML;
    }

    private function pdfFoot(int $count): string
    {
        $generated = now()->timezone(config('premier.business_timezone', 'Asia/Kuwait'))->format('Y-m-d H:i');
        $rows = number_format($count);

        return <<<HTML
        </tbody></table>
        <footer>{$rows} rows · generated {$generated} · Premier Dashboard</footer>
        </body></html>
        HTML;
    }

    /**
     * @param  list<string|int|null>  $row
     * @return list<string>
     */
    private function stringify(array $row): array
    {
        return array_map(static fn ($value): string => self::safeCell($value === null ? '' : (string) $value), $row);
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
