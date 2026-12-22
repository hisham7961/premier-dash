<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

/**
 * The closed words a requirement is described in.
 *
 * Two of these lists carry the weight. **Who asks** separates a law from a contract, an app store's
 * rule, the business's own policy and somebody's advice, because a reader who takes one for another
 * makes the wrong decision. **Status** keeps three kinds of "not met" apart from failure: nobody has
 * looked, it does not apply, and it cannot go forward until something outside changes.
 */
final class RequirementVocabulary
{
    /* ── Who asks ────────────────────────────────────────────────────────────────────────── */

    public const STATUTE = 'statute';

    public const CONTRACT = 'contract';

    public const PLATFORM_RULE = 'platform_rule';

    public const INTERNAL_POLICY = 'internal_policy';

    /** Advice. It binds nobody, and the page says so wherever it is shown. */
    public const GUIDANCE = 'guidance';

    /** @var list<string> */
    public const SOURCE_CLASSES = [
        self::STATUTE, self::CONTRACT, self::PLATFORM_RULE, self::INTERNAL_POLICY, self::GUIDANCE,
    ];

    /* ── Status ──────────────────────────────────────────────────────────────────────────── */

    /** Nobody has assessed it. Never read as met and never read as failed. */
    public const UNKNOWN = 'unknown';

    /** It was assessed and something it rested on has changed. */
    public const NEEDS_REVIEW = 'needs_review';

    public const MET = 'met';

    public const NOT_MET = 'not_met';

    public const BLOCKED = 'blocked';

    public const NOT_APPLICABLE = 'not_applicable';

    /** @var list<string> */
    public const STATUSES = [
        self::UNKNOWN, self::NEEDS_REVIEW, self::MET, self::NOT_MET, self::BLOCKED, self::NOT_APPLICABLE,
    ];

    /** What an assessor may conclude. Unknown is not a conclusion. */
    public const OUTCOMES = [self::MET, self::NOT_MET];

    /* ── Whether it applies ──────────────────────────────────────────────────────────────── */

    public const APPLIES = 'applies';

    public const DOES_NOT_APPLY = 'does_not_apply';

    public const UNDECIDED = 'undecided';

    /** @var list<string> */
    public const APPLICABILITY = [self::APPLIES, self::DOES_NOT_APPLY, self::UNDECIDED];

    /* ── How it came to be here ──────────────────────────────────────────────────────────── */

    /** An approved rule was evaluated for this entity and produced it. */
    public const DERIVED = 'derived';

    /** A person recorded it. */
    public const ENTERED = 'entered';

    /** @var list<string> */
    public const ORIGINS = [self::DERIVED, self::ENTERED];

    /* ── The reasons this platform gives, where a person gave none ───────────────────────── */

    public const RULE_APPLIES = 'the_rule_applies';

    public const RULE_DOES_NOT_APPLY = 'the_rule_does_not_apply';

    public const FACTS_MISSING = 'facts_are_missing';

    public const RULE_CHANGED = 'the_rule_changed';

    public const POLICY_CHANGED = 'the_policy_changed';

    public const APPLIES_AGAIN = 'it_applies_again';

    public const RULE_NO_LONGER_GOVERNS = 'the_rule_no_longer_governs';

    public const RULE_IS_CONTESTED = 'two_versions_of_the_rule_claim_the_date';

    public const SUBJECT_ENDED = 'what_it_is_about_is_no_longer_used';

    /** @var list<string> The platforms whose rules are recorded by name. */
    public const PLATFORMS = ['apple', 'google', 'meta', 'other'];

    /**
     * A reason as a sentence. A key of this platform's own is translated; a person's words are
     * theirs and are shown as written in either language.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function reason(?string $reason): ?array
    {
        if ($reason === null || trim($reason) === '') {
            return null;
        }

        return match ($reason) {
            self::RULE_APPLIES => [
                'en' => 'An approved rule applies to this business.',
                'ar' => 'تنطبق قاعدة معتمدة على هذه المنشأة.',
            ],
            self::RULE_DOES_NOT_APPLY => [
                'en' => 'An approved rule was checked and does not cover this business.',
                'ar' => 'فُحصت قاعدة معتمدة ولا تشمل هذه المنشأة.',
            ],
            self::FACTS_MISSING => [
                'en' => 'The rule could not be answered: facts it asks for are missing or not verified.',
                'ar' => 'تعذّر تطبيق القاعدة: الوقائع التي تسأل عنها ناقصة أو غير متحقَّق منها.',
            ],
            self::RULE_CHANGED => [
                'en' => 'The rule changed after this was last assessed.',
                'ar' => 'تغيّرت القاعدة بعد آخر تقييم.',
            ],
            self::POLICY_CHANGED => [
                'en' => 'The policy was replaced by a newer version after this was last assessed.',
                'ar' => 'حلّت نسخة أحدث من السياسة محل النسخة التي جرى التقييم عليها.',
            ],
            self::APPLIES_AGAIN => [
                'en' => 'It applies again and has not been assessed since.',
                'ar' => 'عاد ينطبق ولم يُقيَّم منذ ذلك.',
            ],
            self::RULE_NO_LONGER_GOVERNS => [
                'en' => 'The rule behind it is no longer in force for this business.',
                'ar' => 'لم تعد القاعدة التي يستند إليها سارية على هذه المنشأة.',
            ],
            self::RULE_IS_CONTESTED => [
                'en' => 'Two approved versions of the rule claim the same dates, so which of them counts is not settled.',
                'ar' => 'نسختان معتمدتان من القاعدة تشملان التواريخ نفسها، فلم يُحسم أيُّهما يُعتدّ بها.',
            ],
            self::SUBJECT_ENDED => [
                'en' => 'What it was about is no longer used.',
                'ar' => 'ما كان يتعلق به لم يعد مستخدماً.',
            ],
            default => ['en' => $reason, 'ar' => $reason],
        };
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function sourceLabels(): array
    {
        return [
            self::STATUTE => ['en' => 'Law', 'ar' => 'قانون'],
            self::CONTRACT => ['en' => 'Contract', 'ar' => 'عقد'],
            self::PLATFORM_RULE => ['en' => 'Platform rule', 'ar' => 'قاعدة منصة'],
            self::INTERNAL_POLICY => ['en' => 'Our own policy', 'ar' => 'سياسة داخلية'],
            self::GUIDANCE => ['en' => 'Guidance, not binding', 'ar' => 'إرشاد غير ملزم'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function platformLabels(): array
    {
        return [
            'apple' => ['en' => 'Apple App Store', 'ar' => 'متجر تطبيقات Apple'],
            'google' => ['en' => 'Google Play', 'ar' => 'متجر Google Play'],
            'meta' => ['en' => 'Meta', 'ar' => 'Meta'],
            'other' => ['en' => 'Another platform', 'ar' => 'منصة أخرى'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function statusLabels(): array
    {
        return [
            self::UNKNOWN => ['en' => 'Not assessed', 'ar' => 'لم يُقيَّم'],
            self::NEEDS_REVIEW => ['en' => 'Needs review', 'ar' => 'يحتاج مراجعة'],
            self::MET => ['en' => 'Met', 'ar' => 'مستوفى'],
            self::NOT_MET => ['en' => 'Not met', 'ar' => 'غير مستوفى'],
            self::BLOCKED => ['en' => 'Blocked', 'ar' => 'متوقف'],
            self::NOT_APPLICABLE => ['en' => 'Does not apply', 'ar' => 'لا ينطبق'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function applicabilityLabels(): array
    {
        return [
            self::APPLIES => ['en' => 'Applies', 'ar' => 'ينطبق'],
            self::DOES_NOT_APPLY => ['en' => 'Does not apply', 'ar' => 'لا ينطبق'],
            self::UNDECIDED => ['en' => 'Not known whether it applies', 'ar' => 'لا يُعرف إن كان ينطبق'],
        ];
    }
}
