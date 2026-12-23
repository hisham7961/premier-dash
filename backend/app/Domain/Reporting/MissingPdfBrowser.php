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
    /** What is recorded of it, and what a stopped file is known by afterwards. */
    public const RECORDED = 'This server has no headless browser installed, so PDF reports cannot be rendered. CSV and XLSX are unaffected.';

    public function __construct()
    {
        parent::__construct(self::RECORDED);
    }

    /** @return array{en: string, ar: string} */
    public static function said(): array
    {
        ['message' => $en, 'message_ar' => $ar] = self::answer();

        return ['en' => $en, 'ar' => $ar];
    }

    /** @return array{error: string, message: string, message_ar: string} the same for whoever asked for the file */
    public static function answer(): array
    {
        return [
            'error' => 'pdf_unavailable',
            'message' => 'This server cannot make PDF files yet. The other kinds of file work.',
            'message_ar' => 'لا يستطيع هذا الخادم إصدار ملفات PDF حتى الآن. أما أنواع الملفات الأخرى فتعمل.',
        ];
    }
}
