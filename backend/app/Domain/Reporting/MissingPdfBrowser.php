<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

/**
 * This machine has no headless browser, so it cannot render a PDF.
 *
 * Every other format is unaffected, so this is a missing capability rather than a broken
 * report: the API says so by name and points at the formats that do work, instead of
 * returning a server error for something no retry will fix.
 */
final class MissingPdfBrowser extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('This server has no headless browser installed, so PDF reports cannot be rendered. CSV and XLSX are unaffected.');
    }
}
