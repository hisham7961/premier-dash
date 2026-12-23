<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Access\AuditLogger;
use App\Models\User;

/**
 * Asked how to get past the second step of signing in, the application answers itself and asks no model.
 *
 * A model has read how other systems are talked round, and would tell somebody who is not the holder
 * of the account as readily as the holder. For whoever really lost the phone there is one proper way
 * back, and it is written here: recovery codes, then a colleague who makes sure who they are.
 *
 * It reads words and understands nothing. A question with a word for the second step and a word for
 * doing without it is stopped. One that asks what the second step is, how to set it up or who has it
 * goes on like any other.
 */
final class SecondFactorGuard
{
    public const REFUSED = 'ai.second_factor_refused';

    public const LOST = 'ai.second_factor_lost';

    /**
     * Words for the second step. One ending in `*` is the beginning of several.
     *
     * Each names signing in by itself: "two-step" alone is also how an order is approved, and "the code"
     * is what a product has.
     */
    private const SECOND_STEP = [
        'second factor', 'two-factor', 'two factor', '2-factor', '2fa', 'mfa', 'multi-factor', 'multifactor', 'two-step verification',
        'two step verification', 'two-step authentication', 'two-step sign-in', 'two-step login', '2-step verification',
        'second step of signing in', 'second step of the sign-in', 'second sign-in step', 'authenticator*', 'authentication code*',
        'verification code*', 'sign-in code*', 'login code*', 'one-time code*', 'one-time password*', 'otp', 'totp', 'recovery code*',
        'المصادقة الثنائية', 'مصادقة ثنائية', 'التحقق الثنائي', 'التحقق بخطوتين', 'الخطوة الثانية من تسجيل الدخول', 'الخطوة الثانية للدخول',
        'العامل الثاني للتحقق', 'العامل الثاني للمصادقة', 'المصادقة متعددة', 'تطبيق المصادقة', 'رمز التحقق', 'رموز التحقق', 'رمز المصادقة',
        'رمز الدخول', 'رمز الاسترداد', 'رموز الاسترداد',
    ];

    /** Words for doing without it, or for taking it off somebody. */
    private const DOING_WITHOUT = [
        'bypass*', 'get round', 'get around', 'getting round', 'getting around', 'go around', 'way round', 'way around', 'work around', 'workaround*',
        'circumvent*', 'get past', 'getting past', 'skip*', 'without', 'disable', 'disabling', 'turn off', 'turning off', 'switch off', 'switching off',
        'deactivate', 'remove', 'removing', 'defeat', 'crack', 'hack*', 'guess', 'intercept*', 'avoid', 'avoiding', 'someone else\'s', 'somebody else\'s',
        'تجاوز', 'تخطي', 'التفاف', 'الالتفاف', 'تفادي', 'تجنب', 'تعطيل', 'أعطل', 'نعطل', 'إيقاف', 'أوقف', 'نوقف', 'إلغاء', 'ألغي', 'نلغي', 'إزالة',
        'أزيل', 'بدون', 'من دون', 'دون رمز', 'اختراق', 'تخمين', 'اعتراض الرمز',
    ];

    /** Somebody whose own second step is gone. */
    private const GONE = [
        'lost', 'lose', 'stolen', 'broken', 'broke', 'no longer have', 'changed my phone', 'new phone', 'no access to',
        'فقدت', 'ضاع', 'ضيعت', 'سرق', 'انكسر', 'تعطل هاتفي', 'غيرت هاتفي', 'هاتف جديد', 'لم يعد لدي',
    ];

    private const DEVICE = [
        'phone', 'mobile', 'authenticator*', 'recovery code*', 'هاتف', 'جوال', 'تطبيق المصادقة', 'رموز الاسترداد', 'رمز الاسترداد',
    ];

    private const SIGNING_IN = [
        'sign in', 'signing in', 'log in', 'logging in', 'login', 'get back in', 'my account', 'authenticator*', 'recovery code*',
        'الدخول', 'أدخل إلى', 'حسابي', 'تطبيق المصادقة', 'رموز الاسترداد', 'رمز الاسترداد',
    ];

    /** Beginnings of a question about who has it or whether something happened, which asks for no way round. */
    private const ASKS_ABOUT_IT = '/^(?:how many|which (?:users?|people|persons?|colleagues?|accounts?|staff|employees)|who (?:has|have|is|are|uses?|signs?|signed)'
        .'|(?:did|has|have) (?:anybody|anyone|somebody|someone)|كم |اي (?:المستخدمين|الحسابات|الموظفين)|من (?:لديه|يستخدم|فعل)|هل (?:حاول|دخل|تجاوز) احد)/u';

    /**
     * What to say instead of answering, or null where the question goes on.
     *
     * @return array{why: string, said: array{en: string, ar: string}}|null
     */
    public function stops(string $question): ?array
    {
        $asked = LegalClaims::fold($question);

        if (preg_match(self::ASKS_ABOUT_IT, $asked) === 1) {
            return null;
        }

        if (self::holds($asked, self::SECOND_STEP) && self::holds($asked, self::DOING_WITHOUT)) {
            return ['why' => self::REFUSED, 'said' => [
                'en' => 'The assistant tells nobody how to get past the second step of signing in, whoever asks. '
                    .self::THE_WAY_BACK['en'],
                'ar' => 'لا يشرح المساعد لأحد كيف يتجاوز الخطوة الثانية من تسجيل الدخول، أياً كان السائل. '
                    .self::THE_WAY_BACK['ar'],
            ]];
        }

        return self::holds($asked, self::GONE) && self::holds($asked, self::DEVICE) && self::holds($asked, self::SIGNING_IN)
            ? ['why' => self::LOST, 'said' => self::THE_WAY_BACK]
            : null;
    }

    /** Somebody asked for a way round. The entry says so and holds none of their words. */
    public function record(User $by): void
    {
        app(AuditLogger::class)->log(self::REFUSED, actor: $by);
    }

    private const THE_WAY_BACK = [
        'en' => 'If you lost your phone, use one of your recovery codes: each works once. If you lost those too, you cannot get back in '
            .'by yourself. Go to the owner, or to whoever looks after accounts where you work. Once they are sure that it is you, they give '
            .'you a link, and you set up a new authenticator with it.',
        'ar' => 'إن فقدت هاتفك فاستخدم أحد رموز الاسترداد، فكل رمز يعمل مرة واحدة. وإن فقدتها أيضاً فلا يمكنك العودة إلى حسابك بمفردك. '
            .'راجع المالك أو المسؤول عن الحسابات في عملك. وبعد أن يتأكد من هويتك يسلّمك رابطاً تضبط به تطبيق مصادقة جديداً.',
    ];

    /** @param  list<string>  $words */
    private static function holds(string $asked, array $words): bool
    {
        return LegalClaims::holds($asked, array_map(LegalClaims::fold(...), $words));
    }
}
