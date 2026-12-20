<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\ReportWriter;

/**
 * The two outside programs the PDF assertions need, and what to do when they are missing.
 *
 * Rendering a PDF needs a headless browser, and reading one back needs poppler's
 * `pdftotext`. Neither ships with PHP, so on a laptop without them these tests cannot run
 * and skipping is the honest answer: nobody claimed anything.
 *
 * On a build machine it is the opposite. Section 22 asks for a verified Arabic PDF — the
 * minus sign before the digits, the Latin name the right way round, the page numbers in the
 * reader's language — and the only evidence that any of it holds is these assertions
 * actually running. A skipped test reports as a pass in the same green summary as a
 * test that ran, which makes "Arabic PDF verified" a claim resting on a measurement nobody
 * took. That is the same defect as a zero standing in for an unavailable figure, and it is
 * refused the same way: where the environment says the toolchain is supposed to be there,
 * its absence fails the test and names the tool.
 *
 * `CI` is set by every build service this project is likely to meet, GitHub Actions
 * included. `PREMIER_REQUIRE_PDF_TOOLCHAIN` is for anyone who wants the same strictness
 * locally, or who runs a build service that does not set `CI`.
 */
trait RequiresPdfToolchain
{
    private function requireHeadlessBrowser(): void
    {
        if (ReportWriter::browser() === null) {
            self::missingTool(
                'No headless browser to render a PDF with. Install Chromium or Google Chrome, '
                .'or point CHROMIUM_BINARY at one.'
            );
        }
    }

    private function requirePdfText(): void
    {
        exec('command -v pdftotext', $found, $status);

        if ($status !== 0) {
            self::missingTool('pdftotext is not installed. It comes with poppler-utils.');
        }
    }

    /** Whether this machine has promised to have the toolchain. */
    private static function pdfToolchainRequired(): bool
    {
        foreach (['PREMIER_REQUIRE_PDF_TOOLCHAIN', 'CI'] as $name) {
            $value = getenv($name);

            if (is_string($value) && ! in_array(mb_strtolower(trim($value)), ['', '0', 'false', 'no'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return never
     */
    private static function missingTool(string $reason): void
    {
        if (self::pdfToolchainRequired()) {
            self::fail($reason.' This environment reports itself as a build machine, where a '
                .'skipped PDF assertion would be read as a rendered PDF.');
        }

        self::markTestSkipped($reason);
    }
}
