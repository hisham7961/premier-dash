<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Controls;

use App\Domain\Legal\Risk\RiskVocabulary;

/**
 * The words an internal control, its test and its exceptions are described in — V4 §24.
 *
 * ## Severity is the risk register's, imported rather than restated
 *
 * Unlike {@see RiskVocabulary}, which had to restate the Data Quality Center's severities because
 * `ARCHITECTURE.md` §2 gives Legal no dependency on Analytics, this class is *inside* Legal and
 * can simply use the register's list. An exception's severity and a risk's severity are the same
 * judgement about the same kind of thing, and two lists would be two screens disagreeing about
 * whether the same failure is critical.
 *
 * ## Frequency restates the report scheduler's cadences and extends them
 *
 * The matrix asks that a control's test frequency reuse the scheduler's cadence vocabulary rather
 * than inventing a second one. It cannot be imported — §2 gives Legal no dependency on Reporting —
 * so {@see self::FREQUENCIES} restates `ReportSchedule::CADENCES` and adds the two an annual
 * control framework needs and the scheduler does not yet offer. `ControlVocabularyTest` compares
 * the two from outside both modules and fails if the scheduler's three ever stop being a subset,
 * which is the same guarantee `RiskVocabularyTest` gives for severity and in the same place a
 * reader looks for it.
 *
 * The extension direction matters: the scheduler may grow into quarterly and annual, and that
 * would still pass. What fails is the scheduler renaming or dropping one of its three, which is
 * when a control's declared frequency would stop meaning what a schedule means by the same word.
 */
final class ControlVocabulary
{
    /*
     * ── How often a control is tested ─────────────────────────────────────────────────────────
     */
    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public const QUARTERLY = 'quarterly';

    public const ANNUAL = 'annual';

    /** @var list<string> Most frequent first. A superset of `ReportSchedule::CADENCES`. */
    public const FREQUENCIES = [self::DAILY, self::WEEKLY, self::MONTHLY, self::QUARTERLY, self::ANNUAL];

    /*
     * ── Whether the definition is in use ──────────────────────────────────────────────────────
     */
    public const ACTIVE = 'active';

    /** Superseded or withdrawn. Kept, because its past tests are still evidence of past control. */
    public const RETIRED = 'retired';

    /** @var list<string> */
    public const STATUSES = [self::ACTIVE, self::RETIRED];

    /*
     * ── What a test found ─────────────────────────────────────────────────────────────────────
     */
    public const EFFECTIVE = 'effective';

    public const INEFFECTIVE = 'ineffective';

    /**
     * The tester could not evaluate it.
     *
     * §35: unknown is not compliant. A control nobody could test is not a control that passed, and
     * this is the word that keeps the two apart — the same distinction `BooksAudit` draws with
     * `NOT_CHECKED` rather than reporting a clean scope.
     */
    public const NOT_EVALUATED = 'not_evaluated';

    /** @var list<string> */
    public const RESULTS = [self::EFFECTIVE, self::INEFFECTIVE, self::NOT_EVALUATED];

    /*
     * ── An exception's life ───────────────────────────────────────────────────────────────────
     */
    public const EXCEPTION_OPEN = 'open';

    public const EXCEPTION_CLOSED = 'closed';

    /** @var list<string> */
    public const EXCEPTION_STATES = [self::EXCEPTION_OPEN, self::EXCEPTION_CLOSED];

    /**
     * The severities an exception may carry — the risk register's own five.
     *
     * @return list<string>
     */
    public static function severities(): array
    {
        return RiskVocabulary::SEVERITIES;
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function resultLabels(): array
    {
        return [
            self::EFFECTIVE => ['en' => 'It worked', 'ar' => 'فعّال'],
            self::INEFFECTIVE => ['en' => 'It did not work', 'ar' => 'غير فعّال'],
            self::NOT_EVALUATED => ['en' => 'Could not be tested', 'ar' => 'تعذّر اختباره'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function frequencyLabels(): array
    {
        $words = [
            'daily' => ['en' => 'Every day', 'ar' => 'يومياً'],
            'weekly' => ['en' => 'Every week', 'ar' => 'أسبوعياً'],
            'monthly' => ['en' => 'Every month', 'ar' => 'شهرياً'],
            'quarterly' => ['en' => 'Every quarter', 'ar' => 'كل ربع سنة'],
            'annual' => ['en' => 'Every year', 'ar' => 'سنوياً'],
        ];

        return array_intersect_key($words, array_flip(self::FREQUENCIES));
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function severityLabels(): array
    {
        return [
            RiskVocabulary::CRITICAL => ['en' => 'Critical', 'ar' => 'حرجة'],
            RiskVocabulary::HIGH => ['en' => 'High', 'ar' => 'عالية'],
            RiskVocabulary::MEDIUM => ['en' => 'Medium', 'ar' => 'متوسطة'],
            RiskVocabulary::LOW => ['en' => 'Low', 'ar' => 'منخفضة'],
            RiskVocabulary::NONE => ['en' => 'No effect', 'ar' => 'بلا أثر'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function exceptionLabels(): array
    {
        return [
            self::EXCEPTION_OPEN => ['en' => 'Not put right yet', 'ar' => 'لم يُعالَج بعد'],
            self::EXCEPTION_CLOSED => ['en' => 'Put right', 'ar' => 'عولج'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> What a control has to state before it counts. */
    public static function partLabels(): array
    {
        return [
            'objective' => ['en' => 'What it is for', 'ar' => 'الغرض منه'],
            'addresses_a_risk_or_obligation' => ['en' => 'The risk or duty it answers', 'ar' => 'الخطر أو الواجب الذي يعالجه'],
            'owner' => ['en' => 'Who is responsible for it', 'ar' => 'المسؤول عنه'],
            'required_evidence' => ['en' => 'What a test has to look at', 'ar' => 'ما يفحصه الاختبار'],
            'test_frequency' => ['en' => 'How often it is tested', 'ar' => 'عدد مرات اختباره'],
        ];
    }

    /**
     * The five parts R24.26 requires of a control definition.
     *
     * Named here rather than only in the model, because the list is what both the completeness
     * check and the API's "what is missing" answer are built from, and two spellings of five
     * things is how one of them eventually becomes four.
     *
     * @var list<string>
     */
    public const REQUIRED_PARTS = [
        'objective',
        'addresses_a_risk_or_obligation',
        'owner',
        'required_evidence',
        'test_frequency',
    ];
}
