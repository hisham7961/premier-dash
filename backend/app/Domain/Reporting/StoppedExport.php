<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

/**
 * Why there is no file, in the words of whoever asked for one.
 *
 * The row keeps what was recorded when it stopped, for whoever runs the server. What this platform
 * decided itself is said here in either language. Anything else is a fault that nobody reading the
 * list could act on, and its text may name a table or a machine, so it is not repeated.
 */
final class StoppedExport
{
    private const FAULT = [
        'en' => 'The report stopped before it finished. Run it again.',
        'ar' => 'توقّف التقرير قبل أن يكتمل. شغّله من جديد.',
    ];

    /** Each reason that is recorded, and what is said of it. A number in one is said again. */
    private const REASONS = [
        '/several companies and that permission/' => [
            'en' => 'This report covers several companies, and your role no longer includes that.',
            'ar' => 'يشمل هذا التقرير عدة شركات، ولم تعد صلاحياتك تتيح ذلك.',
        ],
        '/legal entity this report is about is no longer available/' => [
            'en' => 'The legal entity this report is about is no longer open to you.',
            'ar' => 'لم يعد الكيان القانوني الذي يخصه هذا التقرير متاحاً لك.',
        ],
        '/companies this report covers are no longer available/' => [
            'en' => 'The companies this report covers are no longer open to you.',
            'ar' => 'لم تعد الشركات التي يشملها هذا التقرير متاحة لك.',
        ],
        '/^What this file holds is no longer open/' => [
            'en' => 'Your role no longer includes what this file would hold.',
            'ar' => 'لم تعد صلاحياتك تشمل ما كان سيحتويه هذا الملف.',
        ],
        '/^Cancelled after/' => [
            'en' => 'Stopped because you asked.',
            'ar' => 'أُوقف بناءً على طلبك.',
        ],
        '/^The report was still running after/' => [
            'en' => 'The report took longer than one may. Choose a shorter period.',
            'ar' => 'استغرق التقرير وقتاً أطول من المسموح. اختر فترة أقصر.',
        ],
        '/^The report has more than (\d+) rows/' => [
            'en' => 'The report has more than %s rows, which is the most a file may hold. Choose a shorter period.',
            'ar' => 'في التقرير أكثر من %s صف، وهو أقصى ما يحمله الملف. اختر فترة أقصر.',
        ],
        '/^The package was still being written after/' => [
            'en' => 'The package took longer than one may. Whoever runs the platform can raise the limit.',
            'ar' => 'استغرق إعداد الحزمة وقتاً أطول من المسموح. ويمكن لمن يدير المنصة رفع الحد.',
        ],
        '/^The package has more than (\d+) rows/' => [
            'en' => 'The package would hold more than %s rows, and none may. Whoever runs the platform can raise the limit.',
            'ar' => 'في الحزمة أكثر من %s صف، وهو أقصى ما تحمله. ويمكن لمن يدير المنصة رفع الحد.',
        ],
        '/^The file did not match the shape/' => [
            'en' => 'The file did not come out as this report declares it, so it was not kept.',
            'ar' => 'لم يخرج الملف كما يعلنه هذا التقرير، فلم يُحفظ.',
        ],
    ];

    /** @return array{en: ?string, ar: ?string} both empty where nothing stopped it */
    public static function why(?string $recorded): array
    {
        if ($recorded === null || $recorded === '') {
            return ['en' => null, 'ar' => null];
        }

        if ($recorded === MissingPdfBrowser::RECORDED) {
            return MissingPdfBrowser::said();
        }

        foreach (self::REASONS as $pattern => $said) {
            if (preg_match($pattern, $recorded, $found) === 1) {
                $limit = isset($found[1]) ? number_format((int) $found[1]) : '';

                return ['en' => sprintf($said['en'], $limit), 'ar' => sprintf($said['ar'], $limit)];
            }
        }

        return self::FAULT;
    }
}
