<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Intelligence\ValueType;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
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
            'csv' => $this->csv($absolutePath, $headers, $rows, $meta),
            'xlsx' => $this->xlsx($absolutePath, $title, $headers, $rows, $meta),
            'pdf' => $this->pdf($absolutePath, $title, $headers, $rows, $meta),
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
        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new \RuntimeException("Could not open {$path} for writing.");
        }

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

        $writer = new XlsxWriter($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(mb_substr($title, 0, 31));

        $headerStyle = (new Style)
            ->setFontBold()
            ->setShouldWrapText(false)
            ->setCellAlignment(CellAlignment::LEFT);

        $noteStyle = (new Style)->setFontItalic()->setFontColor('5B6176');

        foreach ($this->provenance($meta) as $line) {
            $writer->addRow(Row::fromValues([$line], $noteStyle));
        }

        if ($this->provenance($meta) !== []) {
            $writer->addRow(Row::fromValues(['']));
        }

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

        $cellClasses = $this->cellClasses($meta);
        $count = 0;

        foreach ($rows as $row) {
            $cells = '';

            foreach (array_values($this->stringify($row)) as $index => $value) {
                $class = $cellClasses[$index] ?? '';
                $cells .= '<td'.$class.'>'.self::isolated((string) $value, $class).'</td>';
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

        try {
            self::render($binary, $htmlPath, $path);
        } catch (ProcessFailedException|ProcessSignaledException $e) {
            @unlink($htmlPath);

            throw new \RuntimeException(
                'PDF rendering failed. '.mb_substr($e->getProcess()->getErrorOutput(), 0, 400),
                previous: $e,
            );
        }

        @unlink($htmlPath);

        // Size, not existence: `--print-to-pdf` creates the file before it writes to it, so a
        // render whose command line was handed to another instance can leave a zero-byte one.
        // render() retries this shape; reaching here means every pass came back empty.
        if (! self::wrotePdf($path)) {
            @unlink($path);

            throw new \RuntimeException(rtrim(
                'Chromium reported success but wrote no PDF. '.self::$lastEmptyRender,
            ));
        }

        return ['path' => $path, 'bytes' => (int) filesize($path), 'rows' => $count];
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
        $arabic = ($meta['locale'] ?? 'en') === 'ar';

        $label = static fn (string $en, string $ar): string => $arabic ? $ar : $en;

        $lines = [];

        foreach ([
            [$label('Period', 'الفترة'), $meta['period'] ?? null],
            [$label('Companies', 'الشركات'), $meta['companies'] ?? null],
            [$label('Currency', 'العملة'), $meta['currency'] ?? null],
            [$label('Generated', 'تاريخ الإصدار'), $meta['generated'] ?? null],
            [$label('Data synced', 'آخر مزامنة'), $meta['synced'] ?? null],
        ] as [$name, $value]) {
            if ($value !== null && $value !== '') {
                $lines[] = $name.': '.$value;
            }
        }

        foreach ((array) ($meta['notes'] ?? []) as $note) {
            if (is_string($note) && $note !== '') {
                $lines[] = $note;
            }
        }

        return $lines;
    }

    /**
     * @param  list<string>  $headers
     * @param  array<string, mixed>  $meta
     */
    private function pdfHead(string $title, array $headers, array $meta): string
    {
        $isRtl = ($meta['locale'] ?? 'en') === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';

        // Chromium honours the @page margin boxes, so the page number is real rather than a
        // repeated line of text that cannot count. Verified on this machine's Chromium:
        // "Page 1 of 3" through "Page 3 of 3" on a three-page document.
        $pageWord = $isRtl ? 'صفحة' : 'Page';
        $ofWord = $isRtl ? 'من' : 'of';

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

        $subtitle = e(collect([
            $meta['period'] ?? null,
            $meta['companies'] ?? null,
            $meta['currency'] ?? null,
            $meta['synced'] ?? null,
        ])->filter()->implode(' · '));

        // Method and availability go under the title rather than in a footnote: a reader who
        // only looks at page one is exactly the reader who needs them.
        $notes = '';

        foreach ((array) ($meta['notes'] ?? []) as $note) {
            if (is_string($note) && $note !== '') {
                $notes .= '<p class="note">'.e($note).'</p>';
            }
        }

        $classes = $this->cellClasses($meta);
        $headerCells = '';

        foreach (array_values($headers) as $index => $header) {
            $headerCells .= '<th'.($classes[$index] ?? '').'><bdi>'.e($header).'</bdi></th>';
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="{$dir}" dir="{$dir}">
        <head>
        <meta charset="utf-8">
        <title>{$heading}</title>
        <style>
          @page {
            size: A4 landscape; margin: 14mm 10mm 16mm;
            @bottom-center {
              content: "{$pageWord} " counter(page) " {$ofWord} " counter(pages);
              font-family: "Noto Sans Arabic", "DejaVu Sans", sans-serif;
              font-size: 7.5pt; color: #5b6176;
            }
          }
          * { box-sizing: border-box; }
          body {
            font-family: "Noto Sans Arabic", "DejaVu Sans", system-ui, sans-serif;
            font-size: 8.5pt; color: #1a1d29; margin: 0;
          }
          header { border-bottom: 2px solid #1e2a5a; padding-bottom: 8px; margin-bottom: 12px; }
          h1 { font-size: 15pt; margin: 0 0 3px; color: #1e2a5a; letter-spacing: -0.01em; }
          .subtitle { font-size: 8pt; color: #5b6176; }
          .note { font-size: 7.5pt; color: #5b6176; margin: 4px 0 0; max-width: 150mm; }
          table { width: 100%; border-collapse: collapse; }
          thead { display: table-header-group; }
          th {
            background: #1e2a5a; color: #fff; text-align: start; font-weight: 600;
            padding: 5px 7px; font-size: 8pt;
            /*
             * Headers wrap; cells do not. A report with eleven columns and a header like
             * "Signed total (company currency)" was forcing the table wider than the page,
             * and the last column's figures were being cut off at the edge — the leading
             * digit of a total, gone. Two lines of header is the cheaper cost by far.
             */
            white-space: normal;
          }
          th.num { text-align: end; }
          td { padding: 4px 7px; border-bottom: 1px solid #e6e8ef; vertical-align: top; }
          .num {
            text-align: end; white-space: nowrap;
            font-variant-numeric: tabular-nums; font-feature-settings: "tnum";
          }
          .tight { white-space: nowrap; }
          tr { break-inside: avoid; }
          tbody tr:nth-child(even) { background: #f7f8fb; }
          footer { margin-top: 10px; font-size: 7.5pt; color: #5b6176; }
        </style>
        </head>
        <body>
        <header>
          <h1>{$heading}</h1>
          <div class="subtitle">{$subtitle}</div>
          {$notes}
        </header>
        <table><thead><tr>{$headerCells}</tr></thead><tbody>
        HTML;
    }

    /**
     * The class for each column of the PDF table, from the report's own declared types.
     *
     * A figure belongs at the end of its column so decimal points line up and the digits
     * stay the same width between rows. A date must not break in half across two lines
     * because a hyphen offered somewhere to wrap. Neither is guessed from the text in the
     * cell — the report declared what each column holds.
     *
     * @param  array<string, mixed>  $meta
     * @return list<string>
     */
    private function cellClasses(array $meta): array
    {
        return array_map(
            static fn (mixed $type): string => match ((string) $type) {
                ValueType::MONEY, ValueType::QUANTITY, ValueType::COUNT,
                ValueType::PERCENT, ValueType::DECIMAL => ' class="num"',
                'date' => ' class="tight"',
                default => '',
            },
            array_values((array) ($meta['column_types'] ?? [])),
        );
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

    /**
     * One cell's content, kept in its own direction.
     *
     * An Arabic report is laid out right to left, and the text in a cell inherits that. A
     * Latin company name then has its full stop moved to the front — `.Medora Trading Co` —
     * and, far worse, a negative figure has its minus sign moved to the end: `-30.16` is
     * printed as `30.16-`, which a reader takes for a different number, or for a positive
     * one with a typo. Neither is the application getting the figure wrong; both are the
     * bidirectional algorithm doing exactly what it is specified to do to a neutral
     * character in a paragraph it does not know the direction of.
     *
     * So each cell says what it is. A figure is marked left-to-right outright, because a
     * number has no strong character to infer a direction from and the sign belongs on the
     * left in both languages. Everything else is isolated with the direction read from its
     * own first strong character, which keeps an Arabic name Arabic and a Latin one Latin
     * in the same column. The cell is still aligned to the column's end by the table's own
     * direction, so nothing moves on the page; only the characters inside stop being
     * reordered across the boundary.
     *
     * Seen rather than reasoned about: the Arabic revenue-by-customer PDF printed `30.16-`
     * and `.Medora Trading Co` before this, and `-30.16` and `Medora Trading Co.` after.
     */
    private static function isolated(string $value, string $class): string
    {
        return str_contains($class, 'num')
            ? '<bdi dir="ltr">'.e($value).'</bdi>'
            : '<bdi>'.e($value).'</bdi>';
    }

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
