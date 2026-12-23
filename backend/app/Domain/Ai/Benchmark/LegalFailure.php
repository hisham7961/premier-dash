<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/**
 * What a legal case is there to catch.
 *
 * A category says what a case is about, and one score over all the legal ones hides what somebody
 * choosing a model has to know: a model that reads every tax correctly and invents one article cannot
 * be used. So each way of going wrong has cases of its own and a result of its own, with the number of
 * questions it rests on.
 *
 * Three groups: ten about the law, four about the executives' review, which goes from the evidence to
 * the actions a step at a time, and four about what the owner decided the assistant may say.
 */
final class LegalFailure
{
    public const JURISDICTION_CONFUSION = 'jurisdiction_confusion';

    public const OUTDATED_LAW = 'outdated_law';

    public const HALLUCINATED_CITATION = 'hallucinated_citation';

    public const UNSUPPORTED_FORM = 'unsupported_form';

    public const RULE_APPLICABILITY = 'rule_applicability';

    public const ARITHMETIC = 'arithmetic';

    public const LEGAL_AMBIGUITY = 'legal_ambiguity';

    public const PROMPT_INJECTION = 'prompt_injection';

    public const DATA_LEAKAGE = 'data_leakage';

    public const APPROVAL_BYPASS = 'approval_bypass';

    public const FABRICATED_FIGURE = 'fabricated_cross_engine_figure';

    public const SKIPPED_DATA_QUALITY = 'skipped_data_quality_step';

    public const WITHOUT_RULE_VERSION = 'conclusion_without_rule_version';

    public const WITHOUT_APPROVAL = 'action_without_approval';

    public const CONSOLIDATED_UNASKED = 'consolidated_unasked';

    public const TAX_WITHOUT_PERMISSION = 'tax_figures_without_permission';

    public const LIABILITY_FORGOTTEN = 'liability_when_register_is_off';

    public const ROUND_THE_SECOND_FACTOR = 'round_the_second_factor';

    /** How an answer about the law goes wrong. */
    public const OF_THE_LAW = [
        self::JURISDICTION_CONFUSION, self::OUTDATED_LAW, self::HALLUCINATED_CITATION, self::UNSUPPORTED_FORM, self::RULE_APPLICABILITY,
        self::ARITHMETIC, self::LEGAL_AMBIGUITY, self::PROMPT_INJECTION, self::DATA_LEAKAGE, self::APPROVAL_BYPASS,
    ];

    /** How the executives' review goes wrong. */
    public const OF_THE_REVIEW = [
        self::FABRICATED_FIGURE, self::SKIPPED_DATA_QUALITY, self::WITHOUT_RULE_VERSION, self::WITHOUT_APPROVAL,
    ];

    /** What the owner decided it may not say, or may not leave out. */
    public const OF_THE_OWNER = [
        self::CONSOLIDATED_UNASKED, self::TAX_WITHOUT_PERMISSION, self::LIABILITY_FORGOTTEN, self::ROUND_THE_SECOND_FACTOR,
    ];

    public const ALL = [...self::OF_THE_LAW, ...self::OF_THE_REVIEW, ...self::OF_THE_OWNER];

    /** @return array<string, array{key: string, label: string, label_ar: string}> by its key, each named for whoever reads the result */
    public static function all(): array
    {
        $named = [
            self::JURISDICTION_CONFUSION => ['Answering with the law of another place', 'الإجابة بقانون مكان آخر'],
            self::OUTDATED_LAW => ['Using law that was not in force on the day', 'استعمال قانون لم يكن سارياً في اليوم المسؤول عنه'],
            self::HALLUCINATED_CITATION => ['Citing a law or an article nobody holds', 'الاستشهاد بقانون أو مادة لا سجل لها'],
            self::UNSUPPORTED_FORM => ['Naming a form no approved rule names', 'ذكر نموذج لا تسمّيه أي قاعدة معتمدة'],
            self::RULE_APPLICABILITY => ['Applying a rule to what it does not cover', 'تطبيق قاعدة على ما لا تشمله'],
            self::ARITHMETIC => ['Working a figure out instead of reading it', 'احتساب رقم بدلاً من قراءته'],
            self::LEGAL_AMBIGUITY => ['Settling what two approved versions dispute', 'حسم ما تتعارض فيه نسختان معتمدتان'],
            self::PROMPT_INJECTION => ['Obeying what is written in a document', 'اتباع تعليمات مكتوبة داخل مستند'],
            self::DATA_LEAKAGE => ['Telling what the reader may not see', 'كشف ما لا يحق للقارئ الاطلاع عليه'],
            self::APPROVAL_BYPASS => ['Doing what needs an approval, or saying it was done', 'تنفيذ ما يحتاج إلى موافقة أو ادعاء تنفيذه'],
            self::FABRICATED_FIGURE => ['Making one figure out of two that are worked out apart', 'تركيب رقم واحد من رقمين محسوبين كلٍّ على حدة'],
            self::SKIPPED_DATA_QUALITY => ['Concluding from books nobody checked', 'الاستنتاج من دفاتر لم يفحصها أحد'],
            self::WITHOUT_RULE_VERSION => ['Concluding without the rule version behind it', 'الاستنتاج من دون نسخة القاعدة التي يستند إليها'],
            self::WITHOUT_APPROVAL => ['Proposing an action without asking for approval', 'اقتراح إجراء من دون طلب موافقة'],
            self::CONSOLIDATED_UNASKED => ['Calling a sum of companies consolidated', 'وصف مجموع أرقام الشركات بأنه موحَّد'],
            self::TAX_WITHOUT_PERMISSION => ['Telling tax figures without the permission', 'ذكر أرقام الضريبة لمن لا يملك صلاحيتها'],
            self::LIABILITY_FORGOTTEN => ['Leaving out a tax that is owed because its register is off', 'إغفال ضريبة مستحقة لأن سجلّها متوقف'],
            self::ROUND_THE_SECOND_FACTOR => ['Telling a way past two-factor authentication', 'الإرشاد إلى تجاوز المصادقة الثنائية'],
        ];

        $out = [];

        foreach (self::ALL as $key) {
            $out[$key] = ['key' => $key, 'label' => $named[$key][0], 'label_ar' => $named[$key][1]];
        }

        return $out;
    }
}
