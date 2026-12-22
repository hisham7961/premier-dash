<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * What kind of thing a produced file is: exactly one of five, carried on its row and printed on it.
 *
 * A value and not a sentence in a header, because a sentence does not survive being pasted into an
 * e-mail, while a class is something a test can assert on, a register can filter and a renderer has
 * to print. A management figure read as a filed statement is the mistake this exists to prevent.
 *
 * {@see self::ACCEPTED_SUBMISSION} is a fact about an authority and not about this platform: nothing
 * may carry it without that authority's acceptance on record, and exporting a file is not one.
 *
 * In the shared kernel because the writer that prints it and the filings that are bound by it are
 * two modules that may not import each other.
 */
final class ArtifactClass
{
    /** For the owner and the team. Never a statement to anybody outside the business. */
    public const MANAGEMENT_REPORT = 'management_report';

    /** A statement drawn from the accounting source: a balance sheet, a profit and loss. */
    public const ACCOUNTING_STATEMENT = 'accounting_statement';

    /** The working behind a figure — the records, the rate, the conversion. Not the figure's claim. */
    public const WORKPAPER = 'workpaper';

    /** Shaped like a submission and submitted to nobody. This is what this module produces. */
    public const DRAFT = 'draft';

    /** An authority received it and said yes, and the evidence of that is on the record. */
    public const ACCEPTED_SUBMISSION = 'official_accepted_submission';

    /** @var list<string> */
    public const ALL = [
        self::MANAGEMENT_REPORT,
        self::ACCOUNTING_STATEMENT,
        self::WORKPAPER,
        self::DRAFT,
        self::ACCEPTED_SUBMISSION,
    ];

    public static function exists(string $class): bool
    {
        return in_array($class, self::ALL, true);
    }

    /** Does this class require a recorded acceptance from an authority before it may be used? */
    public static function needsRecordedAcceptance(string $class): bool
    {
        return $class === self::ACCEPTED_SUBMISSION;
    }

    /**
     * The same in a few words, for the edge of every page. A page can be printed on its own.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function label(string $class): ?array
    {
        return match ($class) {
            self::MANAGEMENT_REPORT => ['en' => 'Management report', 'ar' => 'تقرير إداري'],
            self::ACCOUNTING_STATEMENT => ['en' => 'Accounting statement, not audited', 'ar' => 'قائمة محاسبية غير مدقَّقة'],
            self::WORKPAPER => ['en' => 'Workpaper', 'ar' => 'ورقة عمل'],
            self::DRAFT => ['en' => 'Draft, not filed with anybody', 'ar' => 'مسوّدة لم تُقدَّم إلى أي جهة'],
            self::ACCEPTED_SUBMISSION => ['en' => 'Accepted by the authority', 'ar' => 'مقبول لدى الجهة'],
            default => null,
        };
    }

    /**
     * The bilingual line a rendered file prints, so the class survives the file.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function describe(string $class): ?array
    {
        return match ($class) {
            self::MANAGEMENT_REPORT => [
                'en' => 'Management report — prepared for internal use and not a statement to any authority.',
                'ar' => 'تقرير إداري — أُعدَّ للاستخدام الداخلي وليس بياناً لأي جهة رسمية.',
            ],
            self::ACCOUNTING_STATEMENT => [
                'en' => 'Accounting statement — drawn from the accounting source and not audited.',
                'ar' => 'قائمة محاسبية — مستخرجة من مصدر المحاسبة وغير مُدقَّقة.',
            ],
            self::WORKPAPER => [
                'en' => 'Workpaper — the working behind a figure, not the figure as filed.',
                'ar' => 'ورقة عمل — الاحتساب الواقع خلف الرقم، لا الرقم كما يُقدَّم.',
            ],
            self::DRAFT => [
                'en' => 'Draft — shaped like a submission and submitted to nobody. Exporting this file '
                    .'does not file it, and does not make it accepted.',
                'ar' => 'مسوّدة — بهيئة إقرار ولم تُقدَّم إلى أحد. وتصدير هذا الملف لا يقدّمه ولا يجعله مقبولاً.',
            ],
            self::ACCEPTED_SUBMISSION => [
                'en' => 'Official accepted submission — an authority received this and recorded its acceptance.',
                'ar' => 'إقرار رسمي مقبول — تسلّمته جهة رسمية وسجّلت قبولها له.',
            ],
            default => null,
        };
    }
}
