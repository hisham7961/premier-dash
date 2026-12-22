<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

/**
 * What kind of thing a produced artefact is — V4 §13 R13.26.
 *
 * R13.26: "Classify every artifact this centre produces as exactly one of management report,
 * accounting statement, workpaper, draft, or official accepted submission; carry that class on the
 * stored row and print it on the rendered file, so a management figure can never be read as a filed
 * statement."
 *
 * ## Why a vocabulary and not a sentence in a header
 *
 * The existing tax reports already draw the line in prose — `tax_as_recorded`'s methodology says
 * "This is evidence, not interpretation" — and prose does not survive being pasted into an e-mail.
 * A class is a value a test can assert on, a column a register can filter, and a line a renderer
 * must print.
 *
 * ## `ACCEPTED_SUBMISSION` is unreachable from this codebase, by construction
 *
 * {@see self::needsRecordedAcceptance()} is true only of that one class, and nothing in this module
 * can satisfy it: an acceptance comes from an authority, is recorded as the authority's own
 * evidence, and §13 defaults external submission to disabled. R13.26's acceptance criterion says an
 * artifact "cannot be classed 'official accepted submission' without a recorded acceptance", and
 * the honest state of this repository is that no acceptance can be recorded here yet — so the class
 * exists to be refused rather than to be reached. §35: "a draft is never submitted or accepted
 * merely because it was exported."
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
